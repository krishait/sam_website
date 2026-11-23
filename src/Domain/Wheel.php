<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\BalanceException;
use Sam\Repo\BalanceRepo;

/**
 * Wheel of fortune (/wheel, Admin → Колесо фортуни): free spins per day (site time zone) and, when the admin sets a price,
 * extra spins for G-Coins up to a daily limit. Sectors (2–12) with weights; a sector gives a reward like the VIP gifts or
 * nothing («Спробуй ще»). One spin = one transaction: the user row is locked, the spin counted, the price taken, the prize
 * given (VipRewards::grant: the bonus statistics and the daily G-Coins cap apply). Table wheel_spins (sql_rewards_v2.sql);
 * settings storage/data/wheel.json.
 */
final class Wheel
{
    public const MIN_SECTORS = 2;
    public const MAX_SECTORS = 12;

    private static ?array $settings = null;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wheel_spins'"
        ) !== null;
    }

    /** @return array{on: bool, free: int, price: int, paid_limit: int, sectors: list<array{reward: ?array, weight: int}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $sectors = [];
            foreach ((array) ($s['sectors'] ?? []) as $x) {
                if (is_array($x) && (int) ($x['weight'] ?? 0) > 0) {
                    $sectors[] = ['reward' => is_array($x['reward'] ?? null) ? $x['reward'] : null, 'weight' => (int) $x['weight']];
                }
            }
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'free' => max(0, min(10, (int) ($s['free'] ?? 1))), 'price' => max(0, (int) ($s['price'] ?? 0)),
                'paid_limit' => max(0, min(1000, (int) ($s['paid_limit'] ?? 10))), 'sectors' => $sectors];
        }
        return self::$settings;
    }

    public static function enabled(): bool
    {
        $s = self::settings();
        return $s['on'] && count($s['sectors']) >= self::MIN_SECTORS && self::ready();
    }

    /** Spins left today. @return array{free: int, paid: int, price: int} */
    public static function state(int $userId): array
    {
        $s = self::settings();
        $r = Db::get()->one('SELECT SUM(paid = 0) AS free, SUM(paid > 0) AS paid FROM wheel_spins WHERE user_id = ? AND day = ?', [$userId, self::today()]) ?? [];
        return ['free' => max(0, $s['free'] - (int) ($r['free'] ?? 0)),
            'paid' => $s['price'] > 0 ? max(0, $s['paid_limit'] - (int) ($r['paid'] ?? 0)) : 0, 'price' => $s['price']];
    }

    /** Chance of each sector in %. @return list<float> */
    public static function chances(): array
    {
        $sectors = self::settings()['sectors'];
        $total = max(1, array_sum(array_column($sectors, 'weight')));
        return array_map(static fn ($x) => round($x['weight'] * 100 / $total, 1), $sectors);
    }

    /**
     * One spin: free while there are free spins today, else paid. Throws RuntimeException: off, none_left; BalanceException
     * (not enough G-Coins). @return array{sector: int, reward: ?array, paid: int, state: array}
     */
    public static function spin(array $user): array
    {
        if (!self::enabled()) {
            throw new RuntimeException('off');
        }
        $s = self::settings();
        $userId = (int) $user['id'];
        $r = Db::get()->transaction(static function (Db $db) use ($userId, $s): array {
            $db->value('SELECT id FROM user WHERE id = ? FOR UPDATE', [$userId]);
            $used = $db->one('SELECT SUM(paid = 0) AS free, SUM(paid > 0) AS paid FROM wheel_spins WHERE user_id = ? AND day = ?', [$userId, self::today()]) ?? [];
            $price = 0;
            if ((int) ($used['free'] ?? 0) >= $s['free']) {
                if ($s['price'] <= 0 || (int) ($used['paid'] ?? 0) >= $s['paid_limit']) {
                    throw new RuntimeException('none_left');
                }
                $price = $s['price'];
                BalanceRepo::change($db, $userId, 'goldcoins', -$price);
            }
            $sector = self::roll($s['sectors']);
            $reward = $s['sectors'][$sector]['reward'];
            if ($reward !== null) { // a paid spin's prize is not under the daily cap of free G-Coins
                $price > 0 ? BonusLedger::paid(static fn () => VipRewards::grant($db, $userId, [$reward])) : VipRewards::grant($db, $userId, [$reward]);
            }
            $db->exec('INSERT INTO wheel_spins (user_id, day, paid, sector, prize) VALUES (?, ?, ?, ?, ?)',
                [$userId, self::today(), $price, $sector, $reward !== null ? json_encode($reward) : '']);
            return ['sector' => $sector, 'reward' => $reward, 'paid' => $price];
        });
        return $r + ['state' => self::state($userId)];
    }

    /** The account's last spins (the wheel page). @return list<array{at: int, paid: int, reward: ?array}> */
    public static function history(int $userId, int $limit = 20): array
    {
        return array_map(static fn ($r) => ['at' => (int) strtotime((string) $r['created_at']), 'paid' => (int) $r['paid'],
            'reward' => $r['prize'] !== '' ? json_decode((string) $r['prize'], true) : null],
            Db::get()->all('SELECT paid, prize, created_at FROM wheel_spins WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int) $limit, [$userId]));
    }

    /** Admin: today's spins and G-Coins paid for them. @return array{spins: int, accounts: int, paid: int} */
    public static function todayStats(): array
    {
        if (!self::ready()) {
            return ['spins' => 0, 'accounts' => 0, 'paid' => 0];
        }
        $r = Db::get()->one('SELECT COUNT(*) AS spins, COUNT(DISTINCT user_id) AS accounts, COALESCE(SUM(paid), 0) AS paid FROM wheel_spins WHERE day = ?', [self::today()]) ?? [];
        return array_map('intval', $r + ['spins' => 0, 'accounts' => 0, 'paid' => 0]);
    }

    /** Admin form. @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $sectors = [];
        foreach (array_slice(array_values(array_filter((array) ($in['sectors'] ?? []), 'is_array')), 0, self::MAX_SECTORS) as $i => $x) {
            $weight = (int) ($x['weight'] ?? 0);
            if ($weight <= 0) {
                continue; // an unused row
            }
            $label = t('wheel.sector_n', ['n' => $i + 1]);
            $type = (string) ($x['reward']['type'] ?? 'none');
            $reward = $type === 'none' || $type === '' ? null : BattlePass::reward((array) $x['reward'], $bad, $label, 1);
            if ($weight > 1_000_000) {
                $bad[] = $label . ': ' . t('event.weight');
            }
            $sectors[] = ['reward' => $reward, 'weight' => $weight];
        }
        $on = !empty($in['on']);
        if ($on && count($sectors) < self::MIN_SECTORS) {
            $bad[] = t('wheel.err_sectors', ['n' => self::MIN_SECTORS]);
        }
        $free = (int) ($in['free'] ?? 1);
        $price = (int) ($in['price'] ?? 0);
        $limit = (int) ($in['paid_limit'] ?? 10);
        if ($free < 0 || $free > 10) {
            $bad[] = t('wheel.free');
        }
        if ($price < 0 || $price > 1_000_000) {
            $bad[] = t('wheel.price');
        }
        if ($limit < 0 || $limit > 1000) {
            $bad[] = t('wheel.paid_limit');
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['on' => $on, 'free' => $free, 'price' => $price, 'paid_limit' => $limit, 'sectors' => $sectors], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /** @param list<array{weight: int}> $sectors */
    private static function roll(array $sectors): int
    {
        $n = random_int(1, max(1, array_sum(array_column($sectors, 'weight'))));
        foreach ($sectors as $i => $x) {
            $n -= $x['weight'];
            if ($n <= 0) {
                return $i;
            }
        }
        return count($sectors) - 1;
    }

    private static function today(): string
    {
        return (new \DateTimeImmutable('now', app_tz()))->format('Y-m-d');
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/wheel.json';
    }
}
