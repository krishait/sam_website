<?php
declare(strict_types=1);

namespace Sam\Domain;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Sam\Core\Db;
use Sam\Core\Session;

/**
 * Daily site login streak (cabinet block, Admin → Серія входів): the first logged-in page view of a Kyiv day counts it
 * (touch(), once per session and day); a missed day starts again from 1. Milestone days (e.g. 3, 7, 14, 30) give their
 * rewards (like the VIP gifts) on the day they are reached; after the last one the cycle repeats (day 31 = day 1 of the
 * next round, so a 30-day cycle pays day 7 again on day 37). Tables: sql_streak.sql. Settings: storage/data/streak.json.
 */
final class LoginStreak
{
    private const TZ = 'Europe/Kyiv';
    public const MAX_MILESTONES = 8;
    public const MAX_REWARDS = 2;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'login_streak_rewards'"
        ) !== null;
    }

    public static function enabled(): bool
    {
        return self::ready() && self::settings()['on'] && self::settings()['milestones'] !== [];
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{on: bool, milestones: list<array{day: int, rewards: list<array>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $ms = [];
            foreach ((array) ($s['milestones'] ?? []) as $m) {
                if (is_array($m) && (int) ($m['day'] ?? 0) > 0) {
                    $ms[] = ['day' => (int) $m['day'], 'rewards' => array_values(array_filter((array) ($m['rewards'] ?? []), 'is_array'))];
                }
            }
            usort($ms, static fn ($a, $b) => $a['day'] <=> $b['day']);
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'milestones' => $ms];
        }
        return self::$settings;
    }

    /** @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $ms = [];
        $days = [];
        foreach (array_values(array_filter((array) ($in['milestones'] ?? []), 'is_array')) as $m) {
            $day = (int) ($m['day'] ?? 0);
            if ($day < 1) {
                continue;
            }
            $label = t('streak.day_n', ['n' => $day]);
            if ($day > 365 || isset($days[$day])) {
                $bad[] = $label;
                continue;
            }
            $days[$day] = true;
            $rewards = [];
            foreach (array_slice(array_values(array_filter((array) ($m['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                $reward = BattlePass::reward($r, $bad, $label, 1);
                if ($reward !== null) {
                    $rewards[] = $reward;
                }
            }
            if ($rewards) {
                $ms[] = ['day' => $day, 'rewards' => $rewards];
            }
        }
        if (count($ms) > self::MAX_MILESTONES) {
            $bad[] = t('quest.err_many', ['n' => self::MAX_MILESTONES]);
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['on' => !empty($in['on']), 'milestones' => $ms], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /** Counts today's visit (once per session and Kyiv day) and gives a milestone's rewards. Never throws. */
    public static function touch(array $user): void
    {
        $today = self::today();
        if (Session::get('streak_day') === $today || !self::enabled()) {
            return;
        }
        try {
            $userId = (int) $user['id'];
            $yesterday = (new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
            $given = Db::get()->transaction(static function (Db $db) use ($userId, $today, $yesterday): ?array {
                $row = $db->one('SELECT * FROM login_streaks WHERE user_id = ? FOR UPDATE', [$userId]);
                if ($row !== null && $row['last_day'] === $today) {
                    return null;
                }
                $streak = $row !== null && $row['last_day'] === $yesterday ? (int) $row['streak'] + 1 : 1;
                $db->exec('INSERT INTO login_streaks (user_id, last_day, streak, best) VALUES (?, ?, ?, ?)
                           ON DUPLICATE KEY UPDATE last_day = VALUES(last_day), streak = VALUES(streak), best = GREATEST(best, VALUES(best))',
                    [$userId, $today, $streak, $streak]);
                $ms = self::milestoneFor($streak);
                if ($ms === null || $db->exec('INSERT IGNORE INTO login_streak_rewards (user_id, day, streak, rewards) VALUES (?, ?, ?, ?)',
                        [$userId, $today, $streak, json_encode($ms['rewards'])]) === 0) {
                    return null;
                }
                VipRewards::grant($db, $userId, $ms['rewards']);
                return ['streak' => $streak, 'rewards' => $ms['rewards']];
            });
            Session::put('streak_day', $today);
            if ($given !== null) {
                Notifications::notify($userId, 'success', 'streak.notify', ['n' => $given['streak'],
                    'reward' => implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $given['rewards']))], '/cabinet');
            }
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
        }
    }

    /** The account's streak for the cabinet: current (0 when broken), best, the next milestone and the days to it. */
    public static function state(int $userId): array
    {
        $row = Db::get()->one('SELECT * FROM login_streaks WHERE user_id = ?', [$userId]);
        $yesterday = (new DateTimeImmutable(self::today()))->modify('-1 day')->format('Y-m-d');
        $streak = $row !== null && in_array($row['last_day'], [self::today(), $yesterday], true) ? (int) $row['streak'] : 0;
        $ms = self::settings()['milestones'];
        $cycle = max(array_column($ms, 'day') ?: [1]);
        $pos = $streak === 0 ? 0 : (($streak - 1) % $cycle) + 1;
        $next = null;
        foreach ($ms as $m) {
            if ($m['day'] > $pos) {
                $next = $m;
                break;
            }
        }
        $next ??= $ms[0] ?? null; // the cycle starts again
        $toNext = $next === null ? 0 : ($next['day'] > $pos ? $next['day'] - $pos : $cycle - $pos + $next['day']);
        return ['streak' => $streak, 'best' => (int) ($row['best'] ?? 0), 'pos' => $pos, 'cycle' => $cycle, 'milestones' => $ms, 'next' => $next, 'to_next' => $toNext,
            'today' => $row !== null && $row['last_day'] === self::today()];
    }

    /** The milestone a streak day lands on (repeating cycle), or null. */
    private static function milestoneFor(int $streak): ?array
    {
        $ms = self::settings()['milestones'];
        if ($ms === []) {
            return null;
        }
        $cycle = max(array_column($ms, 'day'));
        $pos = (($streak - 1) % $cycle) + 1;
        foreach ($ms as $m) {
            if ($m['day'] === $pos) {
                return $m;
            }
        }
        return null;
    }

    private static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::TZ)))->format('Y-m-d');
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/streak.json';
    }
}
