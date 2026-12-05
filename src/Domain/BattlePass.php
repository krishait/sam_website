<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Core\ErrorHandler;
use Sam\Repo\BalanceRepo;
use Sam\Repo\InventoryRepo;

/**
 * Monthly battle pass ("Бонуси"). A season is a calendar month: progress and claims are stored per 'YYYY-MM',
 * so a new month simply starts from zero (no reset job needed).
 *
 * XP comes from site activity: the daily check-in, opening bonus cases and shop purchases (amounts set by the admin).
 * Both tracks use the same XP. The free track is open to everyone; the paid track opens once the player's real
 * top-ups this month (FunPay / PayPal / Monobank) reach the admin's threshold. Rewards are claimed by hand:
 * an item into the site inventory, G-Coins, or premium days.
 *
 * Settings and levels: storage/data/battlepass.json (admin → Бойовий пропуск). Tables: bp_progress, bp_claims (DEPLOY.md).
 */
final class BattlePass
{
    public const TRACKS = ['free', 'paid'];
    public const REWARDS = ['coins', 'premium', 'item'];
    private const TOPUP_ACTIONS = TopUp::ACTIONS;
    private const DEFAULTS = [
        'enabled' => false,
        'xp_checkin' => 20,
        'xp_case' => 10,
        'xp_shop' => 15,
        // From the game (hestia, GameProgress): the first game login of the day, each new character level; at most
        // xp_game_cap a day for both (0 = off).
        'xp_game_login' => 0,
        'xp_level' => 0,
        'xp_game_cap' => 100,
        'paid_threshold' => 300,
        // How the paid track opens: 'topup' = real top-ups this month ≥ paid_threshold (as before), 'buy' = bought for
        // paid_price G-Coins for the month (bp_paid, sql_battlepass_paid.sql).
        'paid_mode' => 'topup',
        'paid_price' => 500,
        // The «how to get XP» text per language; empty = the language file's bp.how.
        'how' => ['uk' => '', 'en' => '', 'ru' => ''],
        'levels' => [],
    ];
    public const MAX_LEVELS = 50;

    public static function season(): string
    {
        return date('Y-m');
    }

    /** Tables exist (the SQL from DEPLOY.md has been run). */
    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('bp_progress', 'bp_claims')"
        ) == 2;
    }

    public static function enabled(): bool
    {
        return (bool) self::settings()['enabled'] && self::settings()['levels'] !== [] && self::ready();
    }

    /** @return array{enabled: bool, xp_checkin: int, xp_case: int, xp_shop: int, paid_threshold: int, levels: list<array>} */
    public static function settings(): array
    {
        static $s = null;
        if ($s === null) {
            $saved = json_decode((string) @file_get_contents(self::file()), true);
            $s = array_intersect_key(array_merge(self::DEFAULTS, is_array($saved) ? $saved : []), self::DEFAULTS);
        }
        return $s;
    }

    /**
     * Everything the cabinet block needs for one player.
     * @return array{season: string, days_left: int, xp: int, checked_in: bool, paid_open: bool, topped_up: int,
     *               threshold: int, levels: list<array>, claimed: array<string, true>}
     */
    public static function state(array $user): array
    {
        $s = self::settings();
        $season = self::season();
        $db = Db::get();
        $row = $db->one('SELECT xp, last_checkin FROM bp_progress WHERE user_id = ? AND season = ?', [(int) $user['id'], $season]);
        $claimed = [];
        foreach ($db->all('SELECT level, track FROM bp_claims WHERE user_id = ? AND season = ?', [(int) $user['id'], $season]) as $c) {
            $claimed[$c['track'] . ':' . $c['level']] = true;
        }
        $toppedUp = self::toppedUp((int) $user['id']);
        $paidOpen = self::paidOpen((int) $user['id']);
        return [
            'season' => $season,
            'days_left' => (int) date('t') - (int) date('j') + 1,
            'xp' => (int) ($row['xp'] ?? 0),
            'checked_in' => ($row['last_checkin'] ?? null) === date('Y-m-d'),
            'paid_open' => $paidOpen,
            'paid_mode' => $s['paid_mode'],
            'paid_price' => (int) $s['paid_price'],
            'topped_up' => $toppedUp,
            'threshold' => (int) $s['paid_threshold'],
            'levels' => $s['levels'],
            'claimed' => $claimed,
        ];
    }

    /** Daily check-in: once per calendar day. @return bool false when already done today */
    public static function checkIn(array $user): bool
    {
        if (!self::enabled()) {
            throw new RuntimeException('off');
        }
        $db = Db::get();
        $done = $db->exec(
            'INSERT INTO bp_progress (user_id, season, xp, last_checkin) VALUES (?, ?, ?, CURDATE())
             ON DUPLICATE KEY UPDATE xp = IF(last_checkin <=> CURDATE(), xp, xp + VALUES(xp)), last_checkin = CURDATE()',
            [(int) $user['id'], self::season(), Events::xp((int) self::settings()['xp_checkin'])]
        );
        return $done !== 0; // MySQL reports 0 rows when nothing changed (already checked in today)
    }

    /** XP for an action ('case' | 'shop'). Never breaks the action itself. */
    public static function addXp(array $user, string $action): void
    {
        try {
            if (!self::enabled()) {
                return;
            }
            $xp = Events::xp((int) (self::settings()['xp_' . $action] ?? 0)); // a running XP event multiplies it
            if ($xp <= 0) {
                return;
            }
            Db::get()->exec(
                'INSERT INTO bp_progress (user_id, season, xp) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE xp = xp + VALUES(xp)',
                [(int) $user['id'], self::season(), $xp]
            );
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
        }
    }

    /** XP from a reward (quests), inside the caller's transaction; nothing when the pass is off. */
    public static function grantXp(Db $db, int $userId, int $xp): void
    {
        if ($xp > 0 && self::enabled()) {
            $db->exec(
                'INSERT INTO bp_progress (user_id, season, xp) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE xp = xp + VALUES(xp)',
                [$userId, self::season(), Events::xp($xp)]
            );
        }
    }

    /**
     * Gives one reward. Throws BattlePassException: off, level, locked, paid_locked, claimed.
     * @return array{type: string, amount: int, item?: int}
     */
    public static function claim(array $user, int $level, string $track): array
    {
        if (!self::enabled()) {
            throw new BattlePassException('off');
        }
        $levels = self::settings()['levels'];
        $def = $levels[$level - 1] ?? null;
        $reward = $def[$track] ?? null;
        if (!in_array($track, self::TRACKS, true) || $def === null || !is_array($reward)) {
            throw new BattlePassException('level');
        }
        $userId = (int) $user['id'];
        $season = self::season();
        $db = Db::get();
        return $db->transaction(static function (Db $db) use ($userId, $season, $level, $track, $def, $reward): array {
            $xp = (int) $db->value('SELECT xp FROM bp_progress WHERE user_id = ? AND season = ? FOR UPDATE', [$userId, $season]);
            if ($xp < (int) $def['xp']) {
                throw new BattlePassException('locked');
            }
            if ($track === 'paid' && !self::paidOpen($userId)) {
                throw new BattlePassException('paid_locked');
            }
            if ($db->value('SELECT 1 FROM bp_claims WHERE user_id = ? AND season = ? AND level = ? AND track = ?', [$userId, $season, $level, $track]) !== null) {
                throw new BattlePassException('claimed');
            }
            $db->exec('INSERT INTO bp_claims (user_id, season, level, track) VALUES (?, ?, ?, ?)', [$userId, $season, $level, $track]);
            // The shared reward code: G-Coins / B-Coins / premium days / an item into the 'free' stack (sendable, not
            // sellable: a gift must not lower the sell price of bought ones).
            VipRewards::grant($db, $userId, [$reward]);
            return $reward;
        });
    }

    /** Is the paid track open this month: by top-ups (paid_mode topup) or bought for G-Coins (paid_mode buy). */
    public static function paidOpen(int $userId): bool
    {
        $s = self::settings();
        if ($s['paid_mode'] === 'buy') {
            return self::paidReady() && Db::get()->value('SELECT 1 FROM bp_paid WHERE user_id = ? AND season = ?', [$userId, self::season()]) !== null;
        }
        return self::toppedUp($userId) >= (int) $s['paid_threshold'];
    }

    public static function paidReady(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bp_paid'") !== null;
    }

    /** Buys the paid track for this month. Throws BattlePassException: off, mode, already, no_funds. */
    public static function buyPaid(array $user): int
    {
        $s = self::settings();
        if (!self::enabled()) {
            throw new BattlePassException('off');
        }
        if ($s['paid_mode'] !== 'buy' || !self::paidReady()) {
            throw new BattlePassException('mode');
        }
        $userId = (int) $user['id'];
        $price = (int) $s['paid_price'];
        try {
            Db::get()->transaction(static function (Db $db) use ($userId, $price): void {
                try {
                    $db->exec('INSERT INTO bp_paid (user_id, season, price) VALUES (?, ?, ?)', [$userId, self::season(), $price]);
                } catch (\mysqli_sql_exception $e) {
                    if ($e->getCode() === 1062) {
                        throw new BattlePassException('already');
                    }
                    throw $e;
                }
                if ($price > 0) {
                    \Sam\Repo\BalanceRepo::change($db, $userId, 'goldcoins', -$price);
                }
            });
        } catch (\Sam\Repo\BalanceException $e) {
            throw new BattlePassException($e->getMessage() === 'not_enough_funds' ? 'no_funds' : 'balance');
        }
        return $price;
    }

    /** The «how to get XP» line in the page language (the admin's, else bp.how with the XP numbers). */
    public static function howText(): string
    {
        $s = self::settings();
        $own = trim((string) ($s['how'][\Sam\Core\Lang::locale()] ?? ''));
        if ($own !== '') {
            return $own;
        }
        $game = match (true) { // XP for playing (GameProgress): told only when it is on
            $s['xp_game_login'] > 0 && $s['xp_level'] > 0 => ' ' . t('bp.how_game', ['l' => $s['xp_game_login'], 'v' => $s['xp_level']]),
            $s['xp_game_login'] > 0 => ' ' . t('bp.how_game_login', ['l' => $s['xp_game_login']]),
            $s['xp_level'] > 0 => ' ' . t('bp.how_game_level', ['v' => $s['xp_level']]),
            default => '',
        };
        $cap = $game !== '' && $s['xp_game_cap'] > 0 ? ' ' . t('bp.how_game_cap', ['n' => $s['xp_game_cap']]) : '';
        return t('bp.how', ['c' => $s['xp_checkin'], 'k' => $s['xp_case'], 's' => $s['xp_shop']]) . $game . $cap;
    }

    /** G-Coins bought this month (real top-ups only), for the paid track. */
    public static function toppedUp(int $userId): int
    {
        $in = implode(',', array_fill(0, count(self::TOPUP_ACTIONS), '?'));
        return (int) Db::get()->value(
            "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE user_id = ? AND action IN ($in) AND created_at >= ?",
            [$userId, ...self::TOPUP_ACTIONS, date('Y-m-01 00:00:00')]
        );
    }

    /** Admin form → settings. @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $out = [
            'enabled' => !empty($in['enabled']),
            'xp_checkin' => max(0, min(100000, (int) ($in['xp_checkin'] ?? 0))),
            'xp_case' => max(0, min(100000, (int) ($in['xp_case'] ?? 0))),
            'xp_shop' => max(0, min(100000, (int) ($in['xp_shop'] ?? 0))),
            'xp_game_login' => max(0, min(100000, (int) ($in['xp_game_login'] ?? 0))),
            'xp_level' => max(0, min(100000, (int) ($in['xp_level'] ?? 0))),
            'xp_game_cap' => max(0, min(1_000_000, (int) ($in['xp_game_cap'] ?? 0))),
            'paid_threshold' => max(0, min(10_000_000, (int) ($in['paid_threshold'] ?? 0))),
            'paid_mode' => ($in['paid_mode'] ?? '') === 'buy' ? 'buy' : 'topup',
            'paid_price' => max(0, min(10_000_000, (int) ($in['paid_price'] ?? 0))),
            'how' => array_map(static fn ($v) => mb_substr(trim(str_replace("\r", '', (string) $v)), 0, 500), array_intersect_key(array_merge(['uk' => '', 'en' => '', 'ru' => ''], (array) ($in['how'] ?? [])), ['uk' => 1, 'en' => 1, 'ru' => 1])),
            'levels' => [],
        ];
        // Forgiving on purpose: fully empty rows are skipped, an empty track means "no reward there", an empty XP
        // continues the previous step, an empty amount gets a sensible default. Errors name the row and the field.
        $prevXp = -1;
        $step = 50;
        foreach (array_values((array) ($in['levels'] ?? [])) as $i => $row) {
            if (!is_array($row)) {
                continue;
            }
            $xpRaw = trim((string) ($row['xp'] ?? ''));
            $hasReward = false;
            foreach (self::TRACKS as $track) {
                $type = (string) ($row[$track]['type'] ?? 'none');
                $hasReward = $hasReward || ($type !== '' && $type !== 'none');
            }
            if ($xpRaw === '' && !$hasReward) {
                continue; // empty row of the form
            }
            $n = count($out['levels']) + 1;
            $label = t('bp.row', ['n' => $i + 1]);
            $xp = $xpRaw === '' ? max(0, $prevXp) + $step : (int) $xpRaw;
            if ($xp <= $prevXp || $xp < 0) {
                $bad[] = $label . ': ' . t('bp.err_xp_order');
            }
            if ($prevXp >= 0 && $xp > $prevXp) {
                $step = $xp - $prevXp;
            }
            $prevXp = $xp;
            $level = ['xp' => $xp];
            foreach (self::TRACKS as $track) {
                $level[$track] = self::reward((array) ($row[$track] ?? []), $bad, $label . ', ' . t('bp.' . $track), $n);
            }
            $out['levels'][] = $level;
        }
        if (count($out['levels']) > self::MAX_LEVELS) {
            $bad[] = 'levels (max ' . self::MAX_LEVELS . ')';
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        return [];
    }

    /** Levels in the saved file (read fresh, after a save in the same request). */
    public static function savedLevels(): int
    {
        $saved = json_decode((string) @file_get_contents(self::file()), true);
        return is_array($saved['levels'] ?? null) ? count($saved['levels']) : 0;
    }

    /** One reward row of an admin form (battle pass, VIP gifts). @return array{type: string, amount: int, item?: int}|null */
    /**
     * Balance column a coin reward credits: 'coins' = G-Coins (goldcoins), 'bcoins<N>' = B-Coins of server N
     * (BalanceRepo::coinColumnForServer: the common B-Coins, or the server's own wallet while it is new), 'bcoins' = B-Coins of the player's bonus server
     * (Servers::bonusOf: the main character's server) at the moment of the reward. null for premium / item / unknown.
     * $userId: whose bonus server ('bcoins'); null = the signed-in player (labels on their pages).
     */
    public static function rewardCurrency(string $type, ?int $userId = null): ?string
    {
        if ($type === 'coins') {
            return 'goldcoins';
        }
        if ($type === 'bcoins') {
            // Crediting ($userId given): read now. Labels for the signed-in player: once per page.
            return BalanceRepo::coinColumnForServer($userId !== null ? self::bonusServer($userId, false) : self::bonusServer(\Sam\Auth\Auth::id(), true));
        }
        return preg_match('/^bcoins([1-9]\d{0,5})$/', $type, $m) && Servers::exists((int) $m[1]) ? BalanceRepo::coinColumnForServer((int) $m[1]) : null;
    }

    /** The player's bonus server (Servers::bonusOf: the main character's server); none / no player = the first server of the config. */
    private static function bonusServer(?int $userId, bool $cached): int
    {
        static $cache = [];
        $first = (int) (array_key_first((array) (\Sam\Core\Config::get('servers') ?? [])) ?? 1);
        $first = Servers::exists($first) ? $first : 1;
        if ($userId === null || $userId < 1) {
            return $first;
        }
        $svr = $cached && isset($cache[$userId]) ? $cache[$userId]
            : ($cache[$userId] = Servers::bonusOf(['id' => $userId, 'bonus_svr' => (int) Db::get()->value('SELECT bonus_svr FROM user WHERE id = ?', [$userId])]));
        return $svr > 0 ? $svr : $first;
    }

    /** G-Coins or B-Coins of any server. */
    public static function isCoins(string $type): bool
    {
        return self::rewardCurrency($type) !== null;
    }

    /** B-Coins reward types of the servers in config 'servers' (the ones an admin may pick). */
    public static function bcoinTypes(): array
    {
        $out = [];
        foreach (array_keys((array) (\Sam\Core\Config::get('servers') ?? [])) as $n) {
            if ((int) $n >= 1) {
                $out[] = 'bcoins' . (int) $n;
            }
        }
        return $out;
    }

    /** The reward type select of every admin form: none, G-Coins, B-Coins per server, premium, item. */
    public static function rewardOptions(): array
    {
        $out = ['none' => t('bp.r_none'), 'coins' => 'GC', 'bcoins' => t('bp.r_bcoins_bonus')];
        foreach (self::bcoinTypes() as $type) {
            $out[$type] = 'BC · ' . (\Sam\Core\Config::get('servers.' . substr($type, 6)) ?? substr($type, 6)); // into the common B-Coins, or that server's wallet while it is new
        }
        return $out + ['premium' => t('bp.r_premium'), 'item' => t('bp.r_item')];
    }

    public static function reward(array $r, array &$bad, string $label, int $level): ?array
    {
        $type = (string) ($r['type'] ?? '');
        if ($type === '' || $type === 'none') {
            return null;
        }
        if (!in_array($type, self::REWARDS, true) && $type !== 'bcoins' && !in_array($type, self::bcoinTypes(), true)) {
            $bad[] = $label;
            return null;
        }
        // Empty amount: 1 item / 1 day of premium / 50 G-Coins (or B-Coins) per level.
        $raw = trim((string) ($r['amount'] ?? ''));
        $amount = $raw === '' ? (self::isCoins($type) ? 50 * $level : 1) : (int) $raw;
        if ($amount < 1 || $amount > 1_000_000) {
            $bad[] = $label . ': ' . t('bp.err_amount');
            return null;
        }
        $out = ['type' => $type, 'amount' => $amount];
        if ($type === 'item') {
            // The admin field holds "123 · Name / …" (or just the ID): the leading number is the shop item id.
            $item = preg_match('/^\s*(\d{1,10})/', (string) ($r['item'] ?? ''), $m) ? (int) $m[1] : 0;
            if ($item < 1 || Db::get()->value('SELECT 1 FROM shop_items WHERE id = ?', [$item]) === null) {
                $bad[] = $label . ': ' . t('bp.err_item');
                return null;
            }
            $out['item'] = $item;
        }
        return $out;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/battlepass.json';
    }
}
