<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;

/**
 * Daily, weekly and monthly quests (cabinet → Quests, Admin → Quests). A quest: a period (daily = site time zone day, weekly =
 * Monday to Sunday, monthly = calendar month; monthly only for site quests), a type with a target, battle pass XP and up to MAX_REWARDS rewards like the VIP gifts (G-Coins, premium days,
 * site items into the inventory's free stack). Settings: storage/data/quests.json.
 *
 * Progress is per account. Game quests come from the character snapshots of the hourly role import (Snapshots): the
 * account's best character for growth (power, power %, levels, mounts, achievement points), all characters for time played,
 * game logins and guild membership. Site quests count the account's own actions in the period (cases opened, shop
 * purchases, items sent to a character, guild treasury gifts, battle pass check-in). A quest is claimed by hand once per
 * period (quest_claims, primary key user + period + quest, in the same transaction as the rewards).
 */
final class Quests
{
    public const MAX_REWARDS = 2;
    public const MAX_QUESTS = 30;
    /** type => the periods it fits (the battle pass check-in is only known for today) */
    public const TYPES = [
        'login' => ['daily', 'weekly'], 'playtime' => ['daily', 'weekly'], 'power_pct' => ['daily', 'weekly'], 'power' => ['daily', 'weekly'],
        'level' => ['daily', 'weekly'], 'mounts' => ['daily', 'weekly'], 'ap' => ['daily', 'weekly'], 'guild' => ['daily', 'weekly'],
        'cases' => ['daily', 'weekly', 'monthly'], 'shop' => ['daily', 'weekly', 'monthly'], 'send' => ['daily', 'weekly', 'monthly'], 'treasury' => ['daily', 'weekly', 'monthly'],
        'checkin' => ['daily'],
        // G-Coins / B-Coins spent in the shop in the period (transaction_logs purchases); B-Coins also in-game (billnotable)
        'spend_g' => ['daily', 'weekly', 'monthly'], 'spend_b' => ['daily', 'weekly', 'monthly'],
    ];
    private const GAME = ['login', 'playtime', 'power_pct', 'power', 'level', 'mounts', 'ap', 'guild'];

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'quest_claims'"
        ) !== null && Snapshots::ready();
    }

    public static function enabled(): bool
    {
        return self::ready() && self::settings()['on'] && self::active() !== [];
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{on: bool, quests: list<array{id: string, on: bool, period: string, type: string, target: int, xp: int, rewards: list<array>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $quests = [];
            foreach ((array) ($s['quests'] ?? self::defaults()) as $q) {
                if (is_array($q) && isset(self::TYPES[$q['type'] ?? '']) && preg_match('/^[a-z0-9]{1,16}$/', (string) ($q['id'] ?? ''))) {
                    $quests[] = ['id' => (string) $q['id'], 'on' => (bool) ($q['on'] ?? false), 'period' => in_array($q['period'] ?? '', ['weekly', 'monthly'], true) ? (string) $q['period'] : 'daily',
                        'type' => (string) $q['type'], 'target' => max(1, (int) ($q['target'] ?? 1)), 'xp' => max(0, (int) ($q['xp'] ?? 0)),
                        'rewards' => array_values(array_filter((array) ($q['rewards'] ?? []), 'is_array'))];
                }
            }
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'quests' => $quests];
        }
        return self::$settings;
    }

    /** Admin form → quests.json. Rows without a type are dropped. @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $quests = [];
        $ids = [];
        foreach (array_values(array_filter((array) ($in['quests'] ?? []), 'is_array')) as $i => $q) {
            $type = (string) ($q['type'] ?? '');
            if ($type === '' || $type === 'none') {
                continue;
            }
            $label = '#' . ($i + 1);
            $period = in_array($q['period'] ?? '', ['weekly', 'monthly'], true) ? (string) $q['period'] : 'daily';
            if (!isset(self::TYPES[$type]) || !in_array($period, self::TYPES[$type], true)) {
                $bad[] = $label . ': ' . t('quest.err_type');
                continue;
            }
            $target = (int) ($q['target'] ?? 0);
            $xp = (int) ($q['xp'] ?? 0);
            if ($target < 1 || $target > 1_000_000_000 || $xp < 0 || $xp > 100_000) {
                $bad[] = $label . ': ' . t('quest.target');
                continue;
            }
            $rewards = [];
            foreach (array_slice(array_values(array_filter((array) ($q['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                $reward = BattlePass::reward($r, $bad, $label, 1);
                if ($reward !== null) {
                    $rewards[] = $reward;
                }
            }
            // A quest keeps its id when edited (claims of this period stay); a new row gets a new one.
            $id = preg_match('/^[a-z0-9]{1,16}$/', (string) ($q['id'] ?? '')) && !isset($ids[$q['id']]) ? (string) $q['id'] : bin2hex(random_bytes(4));
            $ids[$id] = true;
            $quests[] = ['id' => $id, 'on' => !empty($q['on']), 'period' => $period, 'type' => $type, 'target' => $target, 'xp' => $xp, 'rewards' => $rewards];
        }
        if (count($quests) > self::MAX_QUESTS) {
            $bad[] = t('quest.err_many', ['n' => self::MAX_QUESTS]);
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        $data = ['on' => !empty($in['on']), 'quests' => $quests];
        if (@file_put_contents(self::file(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /** Quests players see: on and with something to give. @return list<array> */
    public static function active(): array
    {
        return array_values(array_filter(self::settings()['quests'], static fn ($q) => $q['on'] && ($q['rewards'] !== [] || $q['xp'] > 0)));
    }

    public static function periodKey(string $period, ?int $ts = null): string
    {
        if ($period === 'monthly') { // "2026-11"
            return (new \DateTimeImmutable('@' . ($ts ?? time())))->setTimezone(app_tz())->format('Y-m');
        }
        return Snapshots::key($period === 'weekly' ? 'week' : 'day', $ts);
    }

    /** Start of the current month (site time zone). */
    private static function monthStart(): int
    {
        return (new \DateTimeImmutable('first day of this month 00:00', app_tz()))->getTimestamp();
    }

    /** When the period of a quest ends (timestamp). */
    public static function resetAt(string $period): int
    {
        if ($period === 'monthly') {
            return (new \DateTimeImmutable('first day of next month 00:00', app_tz()))->getTimestamp();
        }
        $kind = $period === 'weekly' ? 'week' : 'day';
        return Snapshots::end($kind, Snapshots::key($kind));
    }

    /**
     * The account's quests of this day and week with progress.
     * @return array{daily: list<array>, weekly: list<array>} each quest + progress (int), done (bool), claimed (?string)
     */
    public static function overview(array $user): array
    {
        $out = ['daily' => [], 'weekly' => [], 'monthly' => []];
        if (!self::ready()) {
            return $out;
        }
        $claimed = self::claimed((int) $user['id']);
        foreach (self::active() as $q) {
            $progress = self::progress($user, $q);
            $out[$q['period']][] = $q + ['progress' => $progress, 'done' => $progress >= $q['target'],
                'claimed' => $claimed[self::periodKey($q['period']) . ':' . $q['id']] ?? null];
        }
        return $out;
    }

    /** Quests done but not claimed yet (the cabinet button's badge). */
    public static function claimableCount(array $user): int
    {
        if (!self::enabled()) {
            return 0;
        }
        $n = 0;
        foreach (self::overview($user) as $list) {
            foreach ($list as $q) {
                $n += $q['done'] && $q['claimed'] === null ? 1 : 0;
            }
        }
        return $n;
    }

    /**
     * Claims a quest of the current period. Throws QuestException: off, quest, not_done, claimed.
     * @return array{quest: array, rewards: list<array>, xp: int}
     */
    public static function claim(array $user, string $questId): array
    {
        if (!self::enabled()) {
            throw new QuestException('off');
        }
        $quest = null;
        foreach (self::active() as $q) {
            $quest = $q['id'] === $questId ? $q : $quest;
        }
        if ($quest === null) {
            throw new QuestException('quest');
        }
        if (self::progress($user, $quest) < $quest['target']) {
            throw new QuestException('not_done');
        }
        $userId = (int) $user['id'];
        $period = self::periodKey($quest['period']);
        Db::get()->transaction(static function (Db $db) use ($userId, $period, $quest): void {
            try {
                $db->exec('INSERT INTO quest_claims (user_id, period, quest_id, rewards) VALUES (?, ?, ?, ?)',
                    [$userId, $period, $quest['id'], mb_substr(json_encode(['xp' => $quest['xp'], 'r' => $quest['rewards'], 't' => $quest['type'], 'n' => $quest['target']]), 0, 500)]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new QuestException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $quest['rewards']);
            if ($quest['xp'] > 0) {
                BattlePass::grantXp($db, $userId, $quest['xp']);
            }
        });
        return ['quest' => $quest, 'rewards' => $quest['rewards'], 'xp' => BattlePass::enabled() ? $quest['xp'] : 0];
    }

    /** The account's progress towards a quest in the current period. */
    public static function progress(array $user, array $q): int
    {
        $kind = $q['period'] === 'weekly' ? 'week' : 'day';
        $key = Snapshots::key($kind);
        $since = date('Y-m-d H:i:s', $q['period'] === 'monthly' ? self::monthStart() : Snapshots::start($kind, $key));
        $userId = (int) $user['id'];
        if (in_array($q['type'], self::GAME, true)) {
            $chars = self::chars((string) $user['userId'], $kind, $key);
            $best = static fn (callable $f): int => $chars ? max(array_map($f, $chars)) : 0;
            return match ($q['type']) {
                'login' => $kind === 'week' ? Snapshots::loginDays((string) $user['userId'], $key)
                    : ($best(static fn ($c) => (int) $c['end']['last_login']) >= Snapshots::start($kind, $key) ? 1 : 0),
                'playtime' => intdiv(array_sum(array_map(static fn ($c) => Snapshots::gain($c, 'playtime'), $chars)), 60),
                'power_pct' => $best(static fn ($c) => (int) $c['base']['power'] > 0 ? intdiv(Snapshots::gain($c, 'power') * 100, (int) $c['base']['power']) : 0),
                'power', 'level', 'mounts', 'ap' => $best(static fn ($c) => Snapshots::gain($c, $q['type'])),
                'guild' => $best(static fn ($c) => $c['end']['league_id'] !== '' ? 1 : 0),
            };
        }
        $db = Db::get();
        $tx = static fn (string $action): int => (int) $db->value(
            'SELECT COUNT(*) FROM transaction_logs WHERE user_id = ? AND action_type = ? AND transaction_date >= ?', [$userId, $action, $since]);
        return match ($q['type']) {
            'cases' => $tx('case_open'),
            'shop' => $tx('purchase'),
            'send' => $tx('send_to_char'),
            'treasury' => GuildTreasury::ready() ? (int) $db->value(
                "SELECT COUNT(*) FROM guild_treasury_log WHERE user_id = ? AND action = 'donate' AND created_at >= ?", [$userId, $since]) : 0,
            'spend_g' => (int) $db->value("SELECT COALESCE(SUM(price_paid), 0) FROM transaction_logs WHERE user_id = ? AND action_type = 'purchase' AND currency_used = 'goldcoins' AND transaction_date >= ?", [$userId, $since]),
            'spend_b' => (int) $db->value("SELECT COALESCE(SUM(price_paid), 0) FROM transaction_logs WHERE user_id = ? AND action_type = 'purchase' AND (currency_used IN ('coins', 'coins2', 'coins3', 'coins4', 'coins5') OR currency_used LIKE 'srv:%') AND transaction_date >= ?", [$userId, $since])
                + self::gameSpend((string) $user['userId'], $since),
            'checkin' => BattlePass::ready() && $db->value('SELECT 1 FROM bp_progress WHERE user_id = ? AND season = ? AND last_checkin = CURDATE()',
                [$userId, BattlePass::season()]) !== null ? 1 : 0,
            default => 0,
        };
    }

    /**
     * Site coins spent on in-game purchases since $since: the bills game/samapi/Buybin.php writes to billnotable (moved
     * to billnotable_history after a week by the bill daemon). `money` is the price, set only when the coins were taken
     * (NULL = not enough coins). Buybin takes the B-Coins of the purchase's server first and only the rest from
     * G-Coins, and the bill does not keep that split, so the whole price counts as B-Coins. Site shop purchases are
     * never in these tables (they are in transaction_logs), so nothing is counted twice.
     */
    private static function gameSpend(string $accountId, string $since): int
    {
        static $tables = null;
        $db = Db::get();
        $tables ??= array_column($db->all(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('billnotable', 'billnotable_history')"), 'TABLE_NAME');
        if ($accountId === '' || $tables === []) {
            return 0;
        }
        // UNION (not UNION ALL) by billno: a bill being archived can be in both tables for a moment.
        $parts = array_map(static fn ($t) => "SELECT billno, money FROM `$t` WHERE uid = ? AND created_at >= ? AND money IS NOT NULL", $tables);
        $params = array_merge(...array_fill(0, count($tables), [$accountId, $since]));
        return (int) $db->value('SELECT COALESCE(SUM(CAST(money AS UNSIGNED)), 0) FROM (' . implode(' UNION ', $parts) . ') b', $params);
    }

    /** @return array<string, string> "<period>:<quest id>" => claimed_at, this day and week */
    private static function claimed(int $userId): array
    {
        $out = [];
        foreach (Db::get()->all('SELECT period, quest_id, claimed_at FROM quest_claims WHERE user_id = ? AND period IN (?, ?, ?)',
            [$userId, Snapshots::dayKey(), Snapshots::weekKey(), self::periodKey('monthly')]) as $r) {
            $out[$r['period'] . ':' . $r['quest_id']] = (string) $r['claimed_at'];
        }
        return $out;
    }

    /** The account's character snapshots of a period, cached for the request. */
    private static function chars(string $accountId, string $kind, string $key): array
    {
        static $cache = [];
        return $cache["$accountId|$kind|$key"] ??= Snapshots::forAccount($accountId, $kind, $key);
    }

    /** A starter set (all off until the admin adds rewards and switches them on). */
    private static function defaults(): array
    {
        return [
            ['id' => 'dlogin', 'period' => 'daily', 'type' => 'login', 'target' => 1, 'xp' => 10],
            ['id' => 'dplay', 'period' => 'daily', 'type' => 'playtime', 'target' => 60, 'xp' => 15],
            ['id' => 'dcheck', 'period' => 'daily', 'type' => 'checkin', 'target' => 1, 'xp' => 5],
            ['id' => 'wlogin', 'period' => 'weekly', 'type' => 'login', 'target' => 5, 'xp' => 40],
            ['id' => 'wpower', 'period' => 'weekly', 'type' => 'power_pct', 'target' => 5, 'xp' => 50],
            ['id' => 'wlevel', 'period' => 'weekly', 'type' => 'level', 'target' => 1, 'xp' => 30],
            ['id' => 'wmount', 'period' => 'weekly', 'type' => 'mounts', 'target' => 1, 'xp' => 30],
        ];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/quests.json';
    }
}
