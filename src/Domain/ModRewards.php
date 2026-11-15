<?php
declare(strict_types=1);

namespace Sam\Domain;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\UserRepo;

/**
 * Daily moderator reward (cabinet block «Нагорода модератора», Admin → Модератори): an account with the moderator role
 * (and admins when `admins` is on) claims up to 3 rewards once per day (site time zone); missed days do not add up. The role is read
 * from the database at the claim, so a removed role stops it at once. Rewards are given like the VIP gifts (G-Coins,
 * premium days, items to the unsellable free stack) and show in Admin → user → item operations ('mod_reward'). The admin
 * page also reports per moderator for the last 30 days: days claimed, actions in the admin audit log, last seen.
 * Tables: sql_mod_rewards.sql. Settings: storage/data/mod_rewards.json.
 */
final class ModRewards
{
    public const MAX_REWARDS = 3;
    public const REPORT_DAYS = 30;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'moderator_rewards'"
        ) !== null;
    }

    public static function enabled(): bool
    {
        return self::ready() && self::settings()['on'] && self::settings()['rewards'] !== [];
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{on: bool, admins: bool, rewards: list<array>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'admins' => (bool) ($s['admins'] ?? false),
                'period' => max(1, min(365, (int) ($s['period'] ?? 1))), // days between claims (1 = once a day, as before)
                'rewards' => array_values(array_filter((array) ($s['rewards'] ?? []), 'is_array'))];
        }
        return self::$settings;
    }

    /** @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $rewards = [];
        foreach (array_slice(array_values(array_filter((array) ($in['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
            $reward = BattlePass::reward($r, $bad, t('modr.reward'), 1);
            if ($reward !== null) {
                $rewards[] = $reward;
            }
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['on' => !empty($in['on']), 'admins' => !empty($in['admins']), 'period' => max(1, min(365, (int) ($in['period'] ?? 1))), 'rewards' => $rewards], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /** The role gets the reward: a moderator, or an admin when admins are included. */
    public static function eligible(array $user): bool
    {
        $type = (int) ($user['usertype'] ?? 0);
        return $type === UserRepo::ROLE_MODERATOR || ($type === UserRepo::ROLE_ADMIN && self::settings()['admins']);
    }

    /** For the cabinet block: claimed today or not, seconds to the next day (site time zone), the rewards. */
    public static function state(array $user): ?array
    {
        if (!self::enabled() || !self::eligible($user)) {
            return null;
        }
        $next = self::nextDay((int) $user['id']);
        $claimed = $next !== null && $next > self::today();
        $at = $claimed ? (new DateTimeImmutable($next . ' 00:00', app_tz()))->getTimestamp() : time();
        return ['claimed' => $claimed, 'next_in' => max(0, $at - time()), 'next_at' => $at, 'period' => self::settings()['period'], 'rewards' => self::settings()['rewards']];
    }

    /**
     * Today's reward, once per account and day (site time zone) (primary key), only while the account has the role (read again from
     * the database). Throws ModRewardException (off, role, claimed). @return list<array> the rewards given
     */
    public static function claim(int $userId): array
    {
        if (!self::enabled()) {
            throw new ModRewardException('off');
        }
        $rewards = self::settings()['rewards'];
        $today = self::today();
        Db::get()->transaction(static function (Db $db) use ($userId, $rewards, $today): void {
            $u = $db->one('SELECT id, usertype FROM user WHERE id = ? FOR UPDATE', [$userId]);
            if ($u === null || !self::eligible($u)) {
                throw new ModRewardException('role');
            }
            $next = self::nextDay($userId, $db);
            if ($next !== null && $next > $today) {
                throw new ModRewardException('claimed');
            }
            if ($db->exec('INSERT IGNORE INTO moderator_rewards (user_id, day, usertype, rewards) VALUES (?, ?, ?, ?)',
                    [$userId, $today, (int) $u['usertype'], json_encode($rewards)]) === 0) {
                throw new ModRewardException('claimed');
            }
            VipRewards::grant($db, $userId, $rewards);
        });
        return $rewards;
    }

    /** The first day (Y-m-d) the next reward can be taken: the last claim + period days; null = never claimed. */
    private static function nextDay(int $userId, ?Db $db = null): ?string
    {
        $last = ($db ?? Db::get())->value('SELECT MAX(day) FROM moderator_rewards WHERE user_id = ?', [$userId]);
        if ($last === null) {
            return null;
        }
        return (new DateTimeImmutable((string) $last, app_tz()))->modify('+' . self::settings()['period'] . ' days')->format('Y-m-d');
    }

    /** Claims for Admin → user → item operations, shaped like its rows. */
    public static function adminRows(int $userId): array
    {
        if (!self::ready()) {
            return [];
        }
        $out = [];
        foreach (Db::get()->all('SELECT * FROM moderator_rewards WHERE user_id = ? ORDER BY day DESC LIMIT 400', [$userId]) as $r) {
            foreach ((array) json_decode((string) $r['rewards'], true) as $rw) {
                $out[] = ['id' => 0, 'item_id' => $rw['type'] === 'item' ? (int) $rw['item'] : 0, 'item_ingame_id' => '', 'quantity' => (int) $rw['amount'],
                    'action_type' => 'mod_reward', 'source' => (int) $r['usertype'] === UserRepo::ROLE_ADMIN ? 'admin' : 'moderator',
                    'currency_used' => $rw['type'] === 'item' ? '' : \Sam\Controller\BattlePassController::rewardLabel($rw),
                    'price_paid' => null, 'character_id' => '', 'cluster' => 0, 'transaction_date' => (string) $r['created_at'], 'archived' => 0, 'server_response' => (string) $r['day']];
            }
        }
        return $out;
    }

    /**
     * Admin report, last REPORT_DAYS days: every moderator (and admin when included, or who claimed) with the days claimed,
     * the actions in the admin audit log by type, and last seen.
     */
    public static function report(): array
    {
        $db = Db::get();
        $since = (new DateTimeImmutable('now', app_tz()))->modify('-' . (self::REPORT_DAYS - 1) . ' days')->format('Y-m-d');
        $claims = self::ready() ? array_column($db->all('SELECT user_id, COUNT(*) AS n, MAX(day) AS last FROM moderator_rewards WHERE day >= ? GROUP BY user_id', [$since]), null, 'user_id') : [];
        $types = self::settings()['admins'] ? [UserRepo::ROLE_MODERATOR, UserRepo::ROLE_ADMIN] : [UserRepo::ROLE_MODERATOR];
        $ids = array_map('intval', array_keys($claims));
        $users = $db->all('SELECT id, username, realName, usertype, last_seen FROM user WHERE usertype IN (' . implode(',', $types) . ')'
            . ($ids ? ' OR id IN (' . implode(',', $ids) . ')' : '') . ' ORDER BY usertype DESC, username');
        $actions = self::auditActions(strtotime($since . ' 00:00:00'));
        foreach ($users as &$u) {
            $a = $actions[(int) $u['id']] ?? [];
            arsort($a);
            $u += ['days' => (int) ($claims[$u['id']]['n'] ?? 0), 'last_claim' => $claims[$u['id']]['last'] ?? null, 'actions' => array_sum($a), 'by_action' => $a];
        }
        return $users;
    }

    /** admin_id => action => count, from storage/logs/admin.log (newest lines first, stops at $since). */
    private static function auditActions(int $since): array
    {
        $file = \Sam\Admin\Audit::file();
        $lines = is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
        $out = [];
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $row = json_decode($lines[$i], true);
            if (!is_array($row)) {
                continue;
            }
            if ((int) strtotime((string) ($row['at'] ?? '')) < $since) {
                break;
            }
            if (isset($row['admin_id'])) {
                $action = (string) ($row['action'] ?? '?');
                $out[(int) $row['admin_id']][$action] = ($out[(int) $row['admin_id']][$action] ?? 0) + 1;
            }
        }
        return $out;
    }

    private static function today(): string
    {
        return (new DateTimeImmutable('now', app_tz()))->format('Y-m-d');
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/mod_rewards.json';
    }
}
