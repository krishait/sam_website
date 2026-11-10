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
        'paid_threshold' => 300,
        'levels' => [],
    ];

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
        return [
            'season' => $season,
            'days_left' => (int) date('t') - (int) date('j') + 1,
            'xp' => (int) ($row['xp'] ?? 0),
            'checked_in' => ($row['last_checkin'] ?? null) === date('Y-m-d'),
            'paid_open' => $toppedUp >= (int) $s['paid_threshold'],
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
            if ($track === 'paid' && self::toppedUp($userId) < (int) self::settings()['paid_threshold']) {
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
            'paid_threshold' => max(0, min(10_000_000, (int) ($in['paid_threshold'] ?? 0))),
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
        if (count($out['levels']) > 100) {
            $bad[] = 'levels (max 100)';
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
     * (BalanceRepo::coinColumnForServer: 1 = coins, 2-5 = coinsN). null for premium / item / unknown.
     */
    public static function rewardCurrency(string $type): ?string
    {
        if ($type === 'coins') {
            return 'goldcoins';
        }
        return preg_match('/^bcoins([1-5])$/', $type, $m) ? BalanceRepo::coinColumnForServer((int) $m[1]) : null;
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
            if ((int) $n >= 1 && (int) $n <= 5) {
                $out[] = 'bcoins' . (int) $n;
            }
        }
        return $out;
    }

    /** The reward type select of every admin form: none, G-Coins, B-Coins per server, premium, item. */
    public static function rewardOptions(): array
    {
        $out = ['none' => t('bp.r_none'), 'coins' => 'G-Coins'];
        foreach (self::bcoinTypes() as $type) {
            $out[$type] = currency_label((string) self::rewardCurrency($type));
        }
        return $out + ['premium' => t('bp.r_premium'), 'item' => t('bp.r_item')];
    }

    public static function reward(array $r, array &$bad, string $label, int $level): ?array
    {
        $type = (string) ($r['type'] ?? '');
        if ($type === '' || $type === 'none') {
            return null;
        }
        if (!in_array($type, self::REWARDS, true) && !in_array($type, self::bcoinTypes(), true)) {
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
