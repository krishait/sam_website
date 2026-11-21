<?php
declare(strict_types=1);

namespace Sam\Domain;

use DateTimeImmutable;
use RuntimeException;
use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Repo\BalanceException;
use Sam\Repo\BalanceRepo;

/**
 * Holiday calendar (Admin → Святковий календар, cabinet → card at the top, banner on every page): for a holiday period
 * set by the admin (New Year, Halloween…, up to 31 days) every day has a gift, taken once on that day; a missed day can
 * be bought back for G-Coins when the admin set a price (0 = no buy-back); a grand prize for N days taken (all by
 * default). Days follow the site time zone. Settings: storage/data/holiday.json; claims: table holiday_claims
 * (sql_rewards_v2.sql), per holiday (its start date) — a new holiday starts clean.
 */
final class HolidayCalendar
{
    public const THEMES = ['newyear' => '&#127876;', 'winter' => '&#10052;', 'halloween' => '&#127875;', 'valentine' => '&#128157;',
        'easter' => '&#129370;', 'summer' => '&#9728;', 'birthday' => '&#127874;', 'other' => '&#127881;'];
    public const MAX_DAYS = 31;

    private static ?array $settings = null;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'holiday_claims'"
        ) !== null;
    }

    /** @return array{on: bool, theme: string, titles: array<string, string>, start: string, end: string, price: int, default: ?array, days: array<int, array>, grand: ?array, grand_days: int} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $days = [];
            foreach ((array) ($s['days'] ?? []) as $d => $r) {
                if ((int) $d >= 1 && (int) $d <= self::MAX_DAYS && is_array($r)) {
                    $days[(int) $d] = $r;
                }
            }
            self::$settings = [
                'on' => (bool) ($s['on'] ?? false),
                'theme' => isset(self::THEMES[$s['theme'] ?? '']) ? (string) $s['theme'] : 'newyear',
                'titles' => ['uk' => (string) ($s['titles']['uk'] ?? ''), 'en' => (string) ($s['titles']['en'] ?? ''), 'ru' => (string) ($s['titles']['ru'] ?? '')],
                'start' => (string) ($s['start'] ?? ''), 'end' => (string) ($s['end'] ?? ''),
                'price' => max(0, (int) ($s['price'] ?? 0)),
                'default' => is_array($s['default'] ?? null) ? $s['default'] : null,
                'days' => $days,
                'grand' => is_array($s['grand'] ?? null) ? $s['grand'] : null,
                'grand_days' => max(0, (int) ($s['grand_days'] ?? 0)),
            ];
        }
        return self::$settings;
    }

    /** Number of days of the holiday (0 = not set). */
    public static function length(): int
    {
        $s = self::settings();
        $a = self::date($s['start']);
        $b = self::date($s['end']);
        return $a && $b && $b >= $a ? min(self::MAX_DAYS, (int) $a->diff($b)->days + 1) : 0;
    }

    /** Today's day number in the holiday (1…length), 0 before it, length + 1 after it. */
    public static function today(): int
    {
        $start = self::date(self::settings()['start']);
        if ($start === null) {
            return 0;
        }
        $now = new DateTimeImmutable('today', app_tz());
        if ($now < $start) {
            return 0;
        }
        return min(self::length() + 1, (int) $start->diff($now)->days + 1);
    }

    /** On and running today. */
    public static function active(): bool
    {
        $t = self::today();
        return self::ready() && self::settings()['on'] && self::length() > 0 && $t >= 1 && $t <= self::length();
    }

    public static function title(): string
    {
        $t = self::settings()['titles'];
        return trim($t[Lang::locale()] ?? '') !== '' ? trim($t[Lang::locale()]) : ($t['uk'] !== '' ? $t['uk'] : t('hcal.title'));
    }

    public static function icon(): string
    {
        return self::THEMES[self::settings()['theme']];
    }

    /** The gift of a day (its own, else the default one), or null. */
    public static function reward(int $day): ?array
    {
        $s = self::settings();
        return $s['days'][$day] ?? $s['default'];
    }

    /** Days needed for the grand prize (0 = no grand prize). */
    public static function grandDays(): int
    {
        $s = self::settings();
        return $s['grand'] === null ? 0 : min(self::length(), $s['grand_days'] > 0 ? $s['grand_days'] : self::length());
    }

    /** @return array{today: int, days: int, taken: array<int, string>, count: int, grand: ?string} taken: day => free|bought; grand: claimed_at */
    public static function state(int $userId): array
    {
        $taken = [];
        $grand = null;
        foreach (Db::get()->all('SELECT day, kind, claimed_at FROM holiday_claims WHERE user_id = ? AND cal = ?', [$userId, self::key()]) as $r) {
            if ((int) $r['day'] === 0) {
                $grand = (string) $r['claimed_at'];
            } else {
                $taken[(int) $r['day']] = (string) $r['kind'];
            }
        }
        return ['today' => self::today(), 'days' => self::length(), 'taken' => $taken, 'count' => count($taken), 'grand' => $grand];
    }

    /** Today's gift not taken yet (cabinet badge, banner). */
    public static function todayOpen(int $userId): bool
    {
        return self::active() && !isset(self::state($userId)['taken'][self::today()]);
    }

    /** Takes today's gift. Throws QuestException: off, already. */
    public static function take(array $user): ?array
    {
        if (!self::active()) {
            throw new QuestException('off');
        }
        return self::give($user, self::today(), 'free', 0);
    }

    /** Buys back a missed day. Throws QuestException: off, day, already, no_funds. */
    public static function buy(array $user, int $day): ?array
    {
        $price = self::settings()['price'];
        if (!self::active() || $price <= 0) {
            throw new QuestException('off');
        }
        if ($day < 1 || $day >= self::today()) {
            throw new QuestException('day');
        }
        return self::give($user, $day, 'bought', $price);
    }

    /** The grand prize. Throws QuestException: off, not_done, claimed. */
    public static function claimGrand(array $user): array
    {
        $need = self::grandDays();
        if (!self::active() || $need === 0) {
            throw new QuestException('off');
        }
        $userId = (int) $user['id'];
        $reward = self::settings()['grand'];
        $key = self::key();
        Db::get()->transaction(static function (Db $db) use ($userId, $need, $reward, $key): void {
            if ((int) $db->value('SELECT COUNT(*) FROM holiday_claims WHERE user_id = ? AND cal = ? AND day > 0', [$userId, $key]) < $need) {
                throw new QuestException('not_done');
            }
            try {
                $db->exec("INSERT INTO holiday_claims (user_id, cal, day, kind, price) VALUES (?, ?, 0, 'grand', 0)", [$userId, $key]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new QuestException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, [$reward]);
        });
        return $reward;
    }

    private static function give(array $user, int $day, string $kind, int $price): ?array
    {
        $userId = (int) $user['id'];
        $reward = self::reward($day);
        $key = self::key();
        try {
            Db::get()->transaction(static function (Db $db) use ($userId, $day, $kind, $price, $reward, $key): void {
                try {
                    $db->exec('INSERT INTO holiday_claims (user_id, cal, day, kind, price) VALUES (?, ?, ?, ?, ?)', [$userId, $key, $day, $kind, $price]);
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

    /** Admin form. @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $start = self::date((string) ($in['start'] ?? ''));
        $end = self::date((string) ($in['end'] ?? ''));
        if ($start === null || $end === null || $end < $start || (int) $start->diff($end)->days + 1 > self::MAX_DAYS) {
            $bad[] = t('hcal.period', ['n' => self::MAX_DAYS]);
        }
        $default = BattlePass::reward((array) ($in['default'] ?? []), $bad, t('cal.default'), 1);
        $days = [];
        foreach ((array) ($in['days'] ?? []) as $d => $r) {
            if ((int) $d >= 1 && (int) $d <= self::MAX_DAYS && is_array($r)) {
                $reward = BattlePass::reward($r, $bad, t('cal.day_n', ['n' => (int) $d]), 1);
                if ($reward !== null) {
                    $days[(int) $d] = $reward;
                }
            }
        }
        $grand = BattlePass::reward((array) ($in['grand'] ?? []), $bad, t('hcal.grand'), 1);
        $grandDays = (int) ($in['grand_days'] ?? 0);
        $price = (int) ($in['price'] ?? 0);
        if ($grandDays < 0 || $grandDays > self::MAX_DAYS) {
            $bad[] = t('hcal.grand_days');
        }
        if ($price < 0 || $price > 1_000_000) {
            $bad[] = t('cal.price');
        }
        $titles = [];
        foreach (['uk', 'en', 'ru'] as $l) {
            $titles[$l] = mb_substr(trim((string) ($in['title_' . $l] ?? '')), 0, 60);
        }
        if ($titles['uk'] === '') {
            $bad[] = t('hcal.title_field');
        }
        if (!empty($in['on']) && $default === null && $days === []) {
            $bad[] = t('hcal.err_no_gifts');
        }
        if ($bad) {
            return $bad;
        }
        $data = ['on' => !empty($in['on']), 'theme' => isset(self::THEMES[$in['theme'] ?? '']) ? (string) $in['theme'] : 'newyear', 'titles' => $titles,
            'start' => $start->format('Y-m-d'), 'end' => $end->format('Y-m-d'), 'price' => $price, 'default' => $default, 'days' => $days,
            'grand' => $grand, 'grand_days' => $grandDays];
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /** Admin: how many accounts took gifts. @return array{accounts: int, gifts: int, bought: int, paid: int, grand: int} */
    public static function stats(): array
    {
        if (!self::ready()) {
            return ['accounts' => 0, 'gifts' => 0, 'bought' => 0, 'paid' => 0, 'grand' => 0];
        }
        $r = Db::get()->one("SELECT COUNT(DISTINCT user_id) AS accounts, SUM(day > 0) AS gifts, SUM(kind = 'bought') AS bought, SUM(price) AS paid, SUM(day = 0) AS grand
                               FROM holiday_claims WHERE cal = ?", [self::key()]) ?? [];
        return array_map('intval', $r + ['accounts' => 0, 'gifts' => 0, 'bought' => 0, 'paid' => 0, 'grand' => 0]);
    }

    /** Claims belong to one holiday: its start date. */
    private static function key(): string
    {
        return self::settings()['start'];
    }

    private static function date(string $v): ?DateTimeImmutable
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', trim($v), app_tz());
        return $d === false ? null : $d;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/holiday.json';
    }
}
