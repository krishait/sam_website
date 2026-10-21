<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;

/**
 * "Project finances" page (the old site's donations.php): this month's top-ups against the monthly need, the reserve
 * fund, 12 months of top-ups, top-10 supporters and the latest top-ups.
 * Settings (admin → Site) live in storage/data/finance.json; the numbers are cached for CACHE_SECONDS.
 */
final class Finance
{
    /** Real top-ups (G-Coins bought). Old-site manual credits ("add") count for the yearly chart and tops, as before. */
    private const TOPUP_ACTIONS = ['funpay_claim', 'paypal_topup', 'monobank_jar'];
    private const HISTORY_ACTIONS = ['funpay_claim', 'paypal_topup', 'monobank_jar', 'add'];
    private const CACHE_SECONDS = 600;

    /** Defaults are the old site's: $188 a month, 123 G-Coins per $1, reserve $627 as of October 2026. */
    public const DEFAULTS = [
        'goal_usd' => 188,
        'gc_per_usd' => 123,
        'reserve_usd' => 627,
        'reserve_month' => '2026-10',
        'exclude' => 'Admin, Admin0, Bdhdjks',
        'show_names' => 1,
    ];

    /** @return array{goal_usd: int, gc_per_usd: int, reserve_usd: int, reserve_month: string, exclude: string, show_names: int} */
    public static function settings(): array
    {
        $saved = json_decode((string) @file_get_contents(self::settingsFile()), true);
        return array_intersect_key(array_merge(self::DEFAULTS, is_array($saved) ? $saved : []), self::DEFAULTS);
    }

    /** @return list<string> fields with a bad value (nothing saved then) */
    public static function saveSettings(array $in): array
    {
        $v = [
            'goal_usd' => (int) ($in['goal_usd'] ?? 0),
            'gc_per_usd' => (int) ($in['gc_per_usd'] ?? 0),
            'reserve_usd' => (int) ($in['reserve_usd'] ?? 0),
            'reserve_month' => trim((string) ($in['reserve_month'] ?? '')),
            'exclude' => implode(', ', array_slice(array_filter(array_map('trim', explode(',', (string) ($in['exclude'] ?? '')))), 0, 50)),
            'show_names' => !empty($in['show_names']) ? 1 : 0,
        ];
        $bad = [];
        if ($v['goal_usd'] < 1 || $v['goal_usd'] > 1_000_000) {
            $bad[] = 'goal_usd';
        }
        if ($v['gc_per_usd'] < 1 || $v['gc_per_usd'] > 100_000) {
            $bad[] = 'gc_per_usd';
        }
        if (abs($v['reserve_usd']) > 10_000_000) {
            $bad[] = 'reserve_usd';
        }
        if (!preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $v['reserve_month'])) {
            $bad[] = 'reserve_month';
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::settingsFile());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::settingsFile(), json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::settingsFile());
        }
        @unlink(self::cacheFile());
        return [];
    }

    /**
     * Everything the page shows. Amounts are G-Coins; USD = G-Coins / gc_per_usd.
     * @return array<string, mixed>
     */
    public static function stats(): array
    {
        $s = self::settings();
        $cached = json_decode((string) @file_get_contents(self::cacheFile()), true);
        if (!is_array($cached) || ($cached['at'] ?? 0) < time() - self::CACHE_SECONDS || ($cached['month'] ?? '') !== date('Y-m')) {
            $cached = self::compute($s);
            @mkdir(dirname(self::cacheFile()), 0775, true);
            @file_put_contents(self::cacheFile(), json_encode($cached, JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
        // The reserve pays the monthly need: every new month since reserve_month takes goal_usd off it (as before).
        [$y, $m] = array_map('intval', explode('-', $s['reserve_month']));
        $months = max(0, ((int) date('Y') - $y) * 12 + (int) date('n') - $m);
        $reserveUsd = $s['reserve_usd'] - $months * $s['goal_usd'];
        $goal = $s['goal_usd'] * $s['gc_per_usd'];
        return $cached + [
            'goal_usd' => $s['goal_usd'],
            'gc_per_usd' => $s['gc_per_usd'],
            'goal' => $goal,
            'percent' => $goal > 0 ? min(100, (int) floor($cached['month_total'] * 100 / $goal)) : 0,
            'reserve_usd' => $reserveUsd,
            'reserve' => $reserveUsd * $s['gc_per_usd'],
            'reserve_months' => $s['goal_usd'] > 0 ? round(max(0, $reserveUsd) / $s['goal_usd'], 1) : 0,
            'show_names' => (bool) $s['show_names'],
        ];
    }

    private static function compute(array $s): array
    {
        $db = Db::get();
        $exclude = array_values(array_filter(array_map('trim', explode(',', $s['exclude']))));
        $topup = self::in(self::TOPUP_ACTIONS);
        $history = self::in(self::HISTORY_ACTIONS);
        $notExcluded = $exclude ? ' AND p.username NOT IN (' . self::in($exclude) . ')' : '';
        $monthStart = date('Y-m-01 00:00:00');
        $name = "COALESCE(NULLIF(u.realName, ''), u.username, p.username)";

        $monthTotal = (int) $db->value(
            "SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.action IN ($topup) AND p.created_at >= ?$notExcluded",
            [...self::TOPUP_ACTIONS, $monthStart, ...$exclude]
        );
        $top = static fn (string $actions, array $actionList, string $since) => $db->all(
            "SELECT $name AS name, SUM(p.amount) AS total FROM payments p LEFT JOIN user u ON u.id = p.user_id
              WHERE p.action IN ($actions) AND p.username IS NOT NULL AND p.username <> '' AND p.created_at >= ?$notExcluded
              GROUP BY p.username ORDER BY total DESC LIMIT 10",
            [...$actionList, $since, ...$exclude]
        );
        $recent = $db->all(
            "SELECT $name AS name, p.amount, p.created_at FROM payments p LEFT JOIN user u ON u.id = p.user_id
              WHERE p.action IN ($topup)$notExcluded ORDER BY p.created_at DESC LIMIT 5",
            [...self::TOPUP_ACTIONS, ...$exclude]
        );
        $first = date('Y-m-01', strtotime(date('Y-m-01') . ' -11 months'));
        $byMonth = [];
        foreach ($db->all(
            "SELECT DATE_FORMAT(p.created_at, '%Y-%m') AS ym, SUM(p.amount) AS total FROM payments p
              WHERE p.action IN ($history) AND p.created_at >= ?$notExcluded GROUP BY ym",
            [...self::HISTORY_ACTIONS, $first, ...$exclude]
        ) as $r) {
            $byMonth[$r['ym']] = (int) $r['total'];
        }
        $chart = [];
        for ($i = 11; $i >= 0; $i--) {
            $ym = date('Y-m', strtotime(date('Y-m-01') . " -$i months"));
            $chart[] = ['ym' => $ym, 'total' => $byMonth[$ym] ?? 0];
        }
        $cast = static fn (array $rows) => array_map(static fn ($r) => ['name' => (string) $r['name'], 'total' => (int) $r['total']], $rows);
        return [
            'at' => time(),
            'month' => date('Y-m'),
            'month_total' => $monthTotal,
            'top_all' => $cast($top($history, self::HISTORY_ACTIONS, '2000-01-01')),
            'top_month' => $cast($top($topup, self::TOPUP_ACTIONS, $monthStart)),
            'recent' => array_map(static fn ($r) => ['name' => (string) $r['name'], 'amount' => (int) $r['amount'], 'at' => (string) $r['created_at']], $recent),
            'chart' => $chart,
        ];
    }

    private static function in(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }

    private static function settingsFile(): string
    {
        return BASE_PATH . '/storage/data/finance.json';
    }

    private static function cacheFile(): string
    {
        return BASE_PATH . '/storage/cache/finance.json';
    }
}
