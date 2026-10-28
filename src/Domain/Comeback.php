<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;

/**
 * Returning players (cabinet block "Welcome back", settings in Admin → Завдання). The role import passes every game
 * account's latest login (record()); a login that comes at least the smallest tier's days after the previous one is a
 * return (account_activity.returned_at, gap_days). The account then has `window` days to claim the gift of the largest tier
 * its break reaches (up to 3 rewards like the VIP gifts), once per return, and at most once every `cooldown` days.
 * Tables: sql_comeback.sql. Settings: storage/data/comeback.json.
 */
final class Comeback
{
    public const MAX_TIERS = 4;
    public const MAX_REWARDS = 3;
    private const BATCH = 500;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('account_activity', 'comeback_claims')"
        ) == 2;
    }

    public static function enabled(): bool
    {
        return self::ready() && self::settings()['on'] && self::settings()['tiers'] !== [];
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{on: bool, window: int, cooldown: int, tiers: list<array{days: int, rewards: list<array>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $tiers = [];
            foreach ((array) ($s['tiers'] ?? []) as $t) {
                if (is_array($t) && (int) ($t['days'] ?? 0) > 0) {
                    $tiers[] = ['days' => (int) $t['days'], 'rewards' => array_values(array_filter((array) ($t['rewards'] ?? []), 'is_array'))];
                }
            }
            usort($tiers, static fn ($a, $b) => $a['days'] <=> $b['days']);
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'window' => max(1, (int) ($s['window'] ?? 14)),
                'cooldown' => max(0, (int) ($s['cooldown'] ?? 90)), 'tiers' => $tiers];
        }
        return self::$settings;
    }

    /** @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $tiers = [];
        $seen = [];
        foreach (array_values(array_filter((array) ($in['tiers'] ?? []), 'is_array')) as $t) {
            $days = (int) ($t['days'] ?? 0);
            if ($days < 1) {
                continue;
            }
            $label = t('comeback.days_n', ['n' => $days]);
            if ($days > 3650 || isset($seen[$days])) {
                $bad[] = $label;
                continue;
            }
            $seen[$days] = true;
            $rewards = [];
            foreach (array_slice(array_values(array_filter((array) ($t['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                $reward = BattlePass::reward($r, $bad, $label, 1);
                if ($reward !== null) {
                    $rewards[] = $reward;
                }
            }
            if ($rewards) {
                $tiers[] = ['days' => $days, 'rewards' => $rewards];
            }
        }
        $window = (int) ($in['window'] ?? 14);
        $cooldown = (int) ($in['cooldown'] ?? 90);
        if ($window < 1 || $window > 365) {
            $bad[] = t('comeback.window');
        }
        if ($cooldown < 0 || $cooldown > 3650) {
            $bad[] = t('comeback.cooldown');
        }
        if (count($tiers) > self::MAX_TIERS) {
            $bad[] = t('quest.err_many', ['n' => self::MAX_TIERS]);
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['on' => !empty($in['on']), 'window' => $window, 'cooldown' => $cooldown, 'tiers' => $tiers], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /**
     * From the role import: account => its latest game login (timestamp). Accounts seen for the first time are only
     * stored; a later login after a break of at least the smallest tier is a return.
     */
    public static function record(array $lastByAccount): void
    {
        if (!self::ready() || $lastByAccount === []) {
            return;
        }
        $minGap = (self::settings()['tiers'][0]['days'] ?? 30) * 86400;
        $db = Db::get();
        foreach (array_chunk($lastByAccount, self::BATCH, true) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $ids = array_map('strval', array_keys($chunk));
            $old = array_column($db->all("SELECT account_id, last_login FROM account_activity WHERE account_id IN ($in)", $ids), 'last_login', 'account_id');
            // An account seen for the first time starts at its latest login on any server (the other servers' imports
            // come at other minutes), so its first import never looks like a return.
            $known = array_column($db->all("SELECT AccountID, MAX(CAST(LastLoginTime AS UNSIGNED)) AS t FROM characters WHERE AccountID IN ($in) GROUP BY AccountID", $ids), 't', 'AccountID');
            $values = [];
            $params = [];
            foreach ($chunk as $account => $last) {
                $prev = isset($old[$account]) ? (int) $old[$account] : null;
                if ($prev === null) {
                    $last = max($last, (int) ($known[$account] ?? 0));
                }
                if ($last <= 0 || ($prev !== null && $last <= $prev)) {
                    continue;
                }
                $back = $prev !== null && $prev > 0 && $last - $prev >= $minGap;
                $values[] = '(?, ?, ?, ?)';
                array_push($params, (string) $account, $last, $back ? $last : null, $back ? intdiv($last - $prev, 86400) : 0);
            }
            if ($values) {
                // A new return replaces returned_at / gap_days; a plain later login only moves last_login.
                $db->exec('INSERT INTO account_activity (account_id, last_login, returned_at, gap_days) VALUES ' . implode(', ', $values) . '
                           ON DUPLICATE KEY UPDATE returned_at = IF(VALUES(returned_at) IS NULL, returned_at, VALUES(returned_at)),
                                                   gap_days = IF(VALUES(returned_at) IS NULL, gap_days, VALUES(gap_days)), last_login = VALUES(last_login)', $params);
            }
        }
    }

    /** The gift the account can claim now: the return, its tier and rewards, or null. */
    public static function offer(array $user): ?array
    {
        if (!self::enabled()) {
            return null;
        }
        $s = self::settings();
        $a = Db::get()->one('SELECT * FROM account_activity WHERE account_id = ? AND returned_at IS NOT NULL', [(string) $user['userId']]);
        if ($a === null || (int) $a['returned_at'] < time() - $s['window'] * 86400) {
            return null;
        }
        $tier = null;
        foreach ($s['tiers'] as $t) {
            $tier = (int) $a['gap_days'] >= $t['days'] ? $t : $tier;
        }
        if ($tier === null) {
            return null;
        }
        $last = Db::get()->one('SELECT returned_at, claimed_at FROM comeback_claims WHERE user_id = ? ORDER BY claimed_at DESC LIMIT 1', [(int) $user['id']]);
        if ($last !== null && ((int) $last['returned_at'] === (int) $a['returned_at'] || strtotime((string) $last['claimed_at']) > time() - $s['cooldown'] * 86400)) {
            return null;
        }
        return ['returned_at' => (int) $a['returned_at'], 'gap_days' => (int) $a['gap_days'], 'tier' => $tier,
            'until' => (int) $a['returned_at'] + $s['window'] * 86400];
    }

    /** Claims the current gift. Throws ComebackException: none, claimed. @return list<array> rewards */
    public static function claim(array $user): array
    {
        $offer = self::offer($user);
        if ($offer === null) {
            throw new ComebackException('none');
        }
        $userId = (int) $user['id'];
        $rewards = $offer['tier']['rewards'];
        Db::get()->transaction(static function (Db $db) use ($userId, $offer, $rewards): void {
            try {
                $db->exec('INSERT INTO comeback_claims (user_id, returned_at, gap_days, rewards) VALUES (?, ?, ?, ?)',
                    [$userId, $offer['returned_at'], $offer['gap_days'], json_encode($rewards)]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new ComebackException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $rewards);
        });
        return $rewards;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/comeback.json';
    }
}
