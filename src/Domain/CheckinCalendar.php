<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\BalanceException;
use Sam\Repo\BalanceRepo;

/**
 * Monthly check-in calendar (cabinet → Завдання, Admin → Завдання → Календар місяця). Every day of the month has one reward;
 * it is free only when marked on that day. Missed days of this month can be bought back for G-Coins (price in the admin).
 * Extra rewards for a number of marked days in the month (free or bought), taken once per month each.
 * Days follow the site time zone. Tables: sql_checkin.sql. Settings: storage/data/checkin.json
 * {"on", "price", "default": reward, "days": {"1": reward, …}, "bonuses": [{"days": 7, "reward": …}]}.
 */
final class CheckinCalendar
{
    public const MAX_BONUSES = 6;

    private static ?array $settings = null;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('checkin_days', 'checkin_bonus')"
        ) == 2;
    }

    public static function enabled(): bool
    {
        return self::ready() && self::settings()['on'];
    }

    /** @return array{on: bool, price: int, default: ?array, days: array<int, array>, bonuses: list<array{days: int, reward: array}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $days = [];
            foreach ((array) ($s['days'] ?? []) as $d => $r) {
                if ((int) $d >= 1 && (int) $d <= 31 && is_array($r)) {
                    $days[(int) $d] = $r;
                }
            }
            $bonuses = array_values(array_filter((array) ($s['bonuses'] ?? []), static fn ($b) => is_array($b) && (int) ($b['days'] ?? 0) > 0 && is_array($b['reward'] ?? null)));
            usort($bonuses, static fn ($a, $b) => (int) $a['days'] <=> (int) $b['days']);
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'price' => max(0, (int) ($s['price'] ?? 50)),
                'default' => is_array($s['default'] ?? null) ? $s['default'] : null, 'days' => $days, 'bonuses' => $bonuses];
        }
        return self::$settings;
    }

    /** The reward of a day (its own, else the default one), or null. */
    public static function reward(int $day): ?array
    {
        $s = self::settings();
        return $s['days'][$day] ?? $s['default'];
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', app_tz());
    }

    /**
     * The calendar of this month for the account.
     * @return array{month: string, today: int, days: int, marked: array<int, string>, count: int, bonuses: list<array>, price: int}
     */
    public static function state(int $userId): array
    {
        $now = self::now();
        $month = $now->format('Y-m');
        $marked = [];
        foreach (Db::get()->all('SELECT day, kind FROM checkin_days WHERE user_id = ? AND month = ?', [$userId, $month]) as $r) {
            $marked[(int) $r['day']] = (string) $r['kind'];
        }
        $taken = array_map('intval', array_column(Db::get()->all('SELECT days FROM checkin_bonus WHERE user_id = ? AND month = ?', [$userId, $month]), 'days'));
        $bonuses = array_map(static fn ($b) => $b + ['claimed' => in_array((int) $b['days'], $taken, true), 'ready' => count($marked) >= (int) $b['days']], self::settings()['bonuses']);
        return ['month' => $month, 'today' => (int) $now->format('j'), 'days' => (int) $now->format('t'), 'marked' => $marked, 'count' => count($marked),
            'bonuses' => $bonuses, 'price' => self::settings()['price']];
    }

    /** Marks today (free reward). Throws QuestException: off, already, no_reward. @return ?array the reward */
    public static function mark(array $user): ?array
    {
        if (!self::enabled()) {
            throw new QuestException('off');
        }
        $now = self::now();
        return self::give($user, $now->format('Y-m'), (int) $now->format('j'), 'free', 0);
    }

    /** Buys back a missed day of this month. Throws QuestException: off, day, already, no_funds. @return ?array the reward */
    public static function buy(array $user, int $day): ?array
    {
        if (!self::enabled()) {
            throw new QuestException('off');
        }
        $now = self::now();
        if ($day < 1 || $day >= (int) $now->format('j')) {
            throw new QuestException('day'); // only days that already passed (today is free)
        }
        return self::give($user, $now->format('Y-m'), $day, 'bought', self::settings()['price']);
    }

    private static function give(array $user, string $month, int $day, string $kind, int $price): ?array
    {
        $userId = (int) $user['id'];
        $reward = self::reward($day);
        try {
            Db::get()->transaction(static function (Db $db) use ($userId, $month, $day, $kind, $price, $reward): void {
                try {
                    $db->exec('INSERT INTO checkin_days (user_id, month, day, kind, price, rewards) VALUES (?, ?, ?, ?, ?, ?)',
                        [$userId, $month, $day, $kind, $price, json_encode($reward ? [$reward] : [])]);
                } catch (\mysqli_sql_exception $e) {
                    if ($e->getCode() === 1062) {
                        throw new QuestException('already');
                    }
                    throw $e;
                }
                if ($price > 0) {
                    BalanceRepo::change($db, $userId, 'goldcoins', -$price);
                }
                if ($reward !== null) {
                    VipRewards::grant($db, $userId, [$reward]);
                }
            });
        } catch (BalanceException $e) {
            throw new QuestException($e->getMessage() === 'not_enough_funds' ? 'no_funds' : 'balance');
        }
        return $reward;
    }

    /** Takes an extra reward for marked days. Throws QuestException: off, bonus, not_done, claimed. */
    public static function claimBonus(array $user, int $days): array
    {
        if (!self::enabled()) {
            throw new QuestException('off');
        }
        $bonus = null;
        foreach (self::settings()['bonuses'] as $b) {
            $bonus = (int) $b['days'] === $days ? $b : $bonus;
        }
        if ($bonus === null) {
            throw new QuestException('bonus');
        }
        $userId = (int) $user['id'];
        $month = self::now()->format('Y-m');
        Db::get()->transaction(static function (Db $db) use ($userId, $month, $days, $bonus): void {
            $count = (int) $db->value('SELECT COUNT(*) FROM checkin_days WHERE user_id = ? AND month = ?', [$userId, $month]);
            if ($count < $days) {
                throw new QuestException('not_done');
            }
            try {
                $db->exec('INSERT INTO checkin_bonus (user_id, month, days, rewards) VALUES (?, ?, ?, ?)', [$userId, $month, $days, json_encode([$bonus['reward']])]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new QuestException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, [$bonus['reward']]);
        });
        return $bonus['reward'];
    }

    /** Admin form. @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $default = BattlePass::reward((array) ($in['default'] ?? []), $bad, t('cal.default'), 1);
        $days = [];
        foreach ((array) ($in['days'] ?? []) as $d => $r) {
            if ((int) $d >= 1 && (int) $d <= 31 && is_array($r)) {
                $reward = BattlePass::reward($r, $bad, t('cal.day_n', ['n' => (int) $d]), 1);
                if ($reward !== null) {
                    $days[(int) $d] = $reward;
                }
            }
        }
        $bonuses = [];
        foreach (array_slice(array_values(array_filter((array) ($in['bonuses'] ?? []), 'is_array')), 0, self::MAX_BONUSES) as $b) {
            $n = (int) ($b['days'] ?? 0);
            if ($n < 1) {
                continue;
            }
            $reward = BattlePass::reward((array) ($b['reward'] ?? []), $bad, t('cal.bonus_n', ['n' => $n]), 1);
            if ($n > 31) {
                $bad[] = t('cal.bonus_n', ['n' => $n]);
            } elseif ($reward !== null) {
                $bonuses[] = ['days' => $n, 'reward' => $reward];
            }
        }
        $price = (int) ($in['price'] ?? 0);
        if ($price < 0 || $price > 1_000_000) {
            $bad[] = t('cal.price');
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['on' => !empty($in['on']), 'price' => $price, 'default' => $default, 'days' => $days, 'bonuses' => $bonuses], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/checkin.json';
    }
}
