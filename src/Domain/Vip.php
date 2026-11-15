<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;

/**
 * VIP level from the total of donations. Levels 1-100: the G-Coins total each level needs, its shop discount and an
 * optional gift (VipRewards). Admin → VIP saves them in storage/data/vip.json; without the file levels 1-20 are the
 * old site's (getVipInfo()) and 21-100 continue them (+5 000 per level, discount up to 95% at level 100).
 */
final class Vip
{
    public const MAX_LEVEL = 100;
    public const MAX_DISCOUNT = 95;
    /** Gifts per level (each one like a battle pass reward: G-Coins, premium days or a site item). */
    public const MAX_REWARDS = 3;
    /** Levels with their own frame and title; higher levels wear the last one (see frameClass / title). */
    public const STYLED_LEVELS = 20;

    /** The old site's levels 1-20: [min total, shop discount %]. */
    private const OLD_LEVELS = [
        [30, 5], [100, 10], [500, 15], [1000, 20], [1500, 25], [1800, 30], [2000, 35], [2500, 40], [3500, 45], [5500, 50],
        [7500, 55], [9500, 60], [15500, 65], [20500, 70], [25500, 75], [30500, 76], [35500, 77], [40500, 78], [45500, 79], [50500, 80],
    ];

    private const DONATION_ACTIONS = TopUp::DONATED_ACTIONS;

    private static ?array $levels = null;

    /** Counted by username, exactly like the old site, so both show the same VIP level. */
    public static function totalDonated(string $username): int
    {
        $in = implode(',', array_fill(0, count(self::DONATION_ACTIONS), '?'));
        return (int) Db::get()->value(
            "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE username = ? AND action IN ($in)",
            [$username, ...self::DONATION_ACTIONS]
        );
    }

    /**
     * VIP levels of many site accounts at once (rating): characters.AccountID = user.userId, totals by username as above.
     * @param list<string> $accountIds
     * @return array<string, int> userId => VIP level (accounts with level 0 or unknown are left out)
     */
    public static function levelsByAccount(array $accountIds): array
    {
        $accountIds = array_values(array_unique(array_filter(array_map('strval', $accountIds), static fn ($a) => $a !== '')));
        if ($accountIds === []) {
            return [];
        }
        $ids = implode(',', array_fill(0, count($accountIds), '?'));
        $actions = implode(',', array_fill(0, count(self::DONATION_ACTIONS), '?'));
        $out = [];
        foreach (Db::get()->all(
            "SELECT u.userId, COALESCE(SUM(p.amount), 0) AS total
               FROM user u JOIN payments p ON p.username = u.username AND p.action IN ($actions)
              WHERE u.userId IN ($ids)
              GROUP BY u.userId",
            [...self::DONATION_ACTIONS, ...$accountIds]
        ) as $r) {
            $level = self::info((int) $r['total'])['level'];
            if ($level > 0) {
                $out[(string) $r['userId']] = $level;
            }
        }
        return $out;
    }

    /** @return array{level: int, discount: int, next_at: ?int, current_at: int} */
    public static function info(int $total): array
    {
        $levels = self::levels();
        for ($i = count($levels) - 1; $i >= 0; $i--) {
            if ($total >= $levels[$i]['at']) {
                return ['level' => $i + 1, 'discount' => $levels[$i]['discount'], 'next_at' => $levels[$i + 1]['at'] ?? null, 'current_at' => $levels[$i]['at']];
            }
        }
        return ['level' => 0, 'discount' => 0, 'next_at' => $levels[0]['at'] ?? null, 'current_at' => 0];
    }

    /**
     * Level 1 first (index 0 = level 1).
     * chest: G-Coins of the weekly VIP chest at this level, null = the default (chestCoins).
     * @return list<array{at: int, discount: int, rewards: list<array{type: string, amount: int, item?: int}>, chest: ?int}>
     */
    public static function levels(): array
    {
        if (self::$levels === null) {
            $saved = json_decode((string) @file_get_contents(self::file()), true);
            $levels = [];
            foreach (is_array($saved['levels'] ?? null) ? $saved['levels'] : [] as $l) {
                if (is_array($l) && isset($l['at'], $l['discount'])) {
                    $levels[] = ['at' => (int) $l['at'], 'discount' => (int) $l['discount'], 'rewards' => array_values(array_filter((array) ($l['rewards'] ?? []), 'is_array')),
                        'chest' => isset($l['chest']) && $l['chest'] !== '' ? (int) $l['chest'] : null];
                }
            }
            self::$levels = $levels !== [] ? array_slice($levels, 0, self::MAX_LEVEL) : self::defaultLevels();
        }
        return self::$levels;
    }

    /** The old site's 20 levels, then +5 000 G-Coins per level and the discount rising evenly to 95% at level 100. */
    public static function defaultLevels(): array
    {
        $out = [];
        foreach (self::OLD_LEVELS as [$at, $discount]) {
            $out[] = ['at' => $at, 'discount' => $discount, 'rewards' => [], 'chest' => null];
        }
        [$lastAt, $lastDiscount] = self::OLD_LEVELS[count(self::OLD_LEVELS) - 1];
        $from = count(self::OLD_LEVELS);
        for ($level = $from + 1; $level <= self::MAX_LEVEL; $level++) {
            $out[] = [
                'at' => $lastAt + ($level - $from) * 5000,
                'discount' => (int) round($lastDiscount + (self::MAX_DISCOUNT - $lastDiscount) * ($level - $from) / (self::MAX_LEVEL - $from)),
                'rewards' => [],
                'chest' => null,
            ];
        }
        return $out;
    }

    /**
     * G-Coins of the weekly VIP chest for a level: the admin's value for that level (Admin → VIP), otherwise
     * level × cases.vip_per_level (100), as before. 0 for no VIP.
     */
    public static function chestCoins(int $level): int
    {
        if ($level < 1) {
            return 0;
        }
        return self::levels()[$level - 1]['chest'] ?? $level * (int) \Sam\Core\Config::get('cases.vip_per_level', 100);
    }

    /**
     * Frame / badge classes. 1-20: the old site's frames (vip-level-N). 21-100: eight animated tiers, one per
     * 10 levels (vip-tier-1 … vip-tier-8), each level with its own colour and pace (vip-lv-N); see app.css.
     */
    public static function frameClass(int $level): string
    {
        if ($level <= self::STYLED_LEVELS) {
            return 'vip-level-' . max(0, $level);
        }
        $level = min($level, self::MAX_LEVEL);
        return 'vip-level-plus vip-tier-' . (intdiv($level - self::STYLED_LEVELS - 1, 10) + 1) . ' vip-lv-' . $level;
    }

    /** Title of a level: lang vip.rank_1 for levels 1-10, vip.rank_2 for 11-20 … vip.rank_10 for 91-100; vip.title_0 without VIP. */
    public static function title(int $level): string
    {
        return $level < 1 ? t('vip.title_0') : t('vip.rank_' . min(10, intdiv(min($level, self::MAX_LEVEL) - 1, 10) + 1));
    }

    /**
     * Admin form → vip.json. Rows are levels 1, 2, 3, ... in order; empty rows at the end are dropped, the
     * totals must grow with each level, discounts are 0-95%. @return list<string> bad fields (nothing saved then)
     */
    public static function save(array $in): array
    {
        $rows = array_values(array_filter((array) ($in['levels'] ?? []), 'is_array'));
        $filled = static fn (array $r): bool => trim((string) ($r['at'] ?? '')) !== '';
        while ($rows !== [] && !$filled($rows[count($rows) - 1])) {
            array_pop($rows);
        }
        $bad = [];
        $levels = [];
        $prev = 0;
        foreach (array_slice($rows, 0, self::MAX_LEVEL) as $i => $row) {
            $n = $i + 1;
            $label = t('vip.level_n', ['n' => $n]);
            $at = (int) trim((string) ($row['at'] ?? ''));
            if (!$filled($row) || $at <= $prev) {
                $bad[] = $label . ': ' . t('vip.err_order');
            }
            $prev = max($prev, $at);
            $discount = (int) ($row['discount'] ?? 0);
            if ($discount < 0 || $discount > self::MAX_DISCOUNT) {
                $bad[] = $label . ': ' . t('vip.err_discount', ['max' => self::MAX_DISCOUNT]);
            }
            $rewards = [];
            foreach (array_slice(array_values(array_filter((array) ($row['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                $reward = BattlePass::reward($r, $bad, $label, $n);
                if ($reward !== null) {
                    $rewards[] = $reward;
                }
            }
            // Weekly chest: empty = default (level × 100), otherwise 0..10 000 000 G-Coins.
            $chestRaw = trim((string) ($row['chest'] ?? ''));
            $chest = $chestRaw === '' ? null : (int) $chestRaw;
            if ($chest !== null && ($chest < 0 || $chest > 10_000_000 || !preg_match('/^\d+$/', $chestRaw))) {
                $bad[] = $label . ': ' . t('vip.err_chest');
            }
            $levels[] = ['at' => $at, 'discount' => max(0, min(self::MAX_DISCOUNT, $discount)), 'rewards' => $rewards, 'chest' => $chest];
        }
        if ($levels === []) {
            $bad[] = t('vip.level_n', ['n' => 1]) . ': ' . t('vip.err_order');
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['levels' => $levels], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$levels = null;
        return [];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/vip.json';
    }
}
