<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Db;

/**
 * What the bonuses hand out (Admin → Статистика бонусів). Every reward goes through VipRewards::grant, which writes one
 * row per reward here in the same transaction: the source (the mechanic's class that gave it), G-Coins / B-Coins /
 * premium days / items. Bonus coins credited outside grant are read where they already are: the x2 / happy hours /
 * first top-up / referral rows of payments, the won prediction stakes. Table bonus_ledger (sql_rewards_v2.sql); counts
 * from the day it exists.
 */
final class BonusLedger
{
    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bonus_ledger'"
        ) !== null;
    }

    /** One reward given (inside VipRewards::grant's transaction). $currency: the balance column for coins, else null. $source: when not called from grant. */
    public static function record(Db $db, int $userId, array $reward, ?string $currency, ?string $source = null): void
    {
        if (!self::ready()) {
            return;
        }
        $type = $currency !== null ? ($currency === 'goldcoins' ? 'gc' : 'bc') : (string) $reward['type'];
        if (!in_array($type, ['gc', 'bc', 'premium', 'item'], true)) {
            return;
        }
        $db->exec('INSERT INTO bonus_ledger (user_id, source, type, amount, item_id, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $source ?? self::source(), $type, (int) $reward['amount'], $type === 'item' ? (int) $reward['item'] : null, date('Y-m-d H:i:s')]);
    }

    // ---------- the daily cap of free G-Coins ----------

    /** Set while a reward is paid for (a paid wheel spin, a bought case): the cap is about free G-Coins only. */
    private static bool $paid = false;

    /** Runs $fn with the cap off: the prize of something the player paid for. */
    public static function paid(callable $fn): mixed
    {
        $before = self::$paid;
        self::$paid = true;
        try {
            return $fn();
        } finally {
            self::$paid = $before;
        }
    }

    /** G-Coins one account may get from all bonuses together per day (site time zone); 0 = no cap. */
    public static function cap(): int
    {
        static $cap = null;
        if ($cap === null) {
            $s = json_decode((string) @file_get_contents(BASE_PATH . '/storage/data/bonus_cap.json'), true);
            $cap = max(0, (int) ($s['gc'] ?? 0));
        }
        return $cap;
    }

    public static function saveCap(int $gc): void
    {
        $file = BASE_PATH . '/storage/data/bonus_cap.json';
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        if (@file_put_contents($file, json_encode(['gc' => max(0, $gc)]), LOCK_EX) === false) {
            throw new \RuntimeException('Cannot write ' . $file);
        }
    }

    /**
     * Inside VipRewards::grant: how many of $amount free G-Coins the account may still get today. The user row is locked,
     * so parallel claims cannot pass the cap together. A cut is written to storage/logs/bonus_cap.log and the player is told.
     */
    public static function capGc(Db $db, int $userId, int $amount): int
    {
        $cap = self::cap();
        if ($cap <= 0 || $amount <= 0 || self::$paid || !self::ready()) {
            return $amount;
        }
        $db->value('SELECT id FROM user WHERE id = ? FOR UPDATE', [$userId]);
        $start = (new \DateTimeImmutable('today', app_tz()))->format('Y-m-d H:i:s');
        $given = (int) $db->value("SELECT COALESCE(SUM(amount), 0) FROM bonus_ledger WHERE user_id = ? AND type = 'gc' AND created_at >= ?", [$userId, $start]);
        $allowed = max(0, min($amount, $cap - $given));
        if ($allowed < $amount) {
            @file_put_contents(BASE_PATH . '/storage/logs/bonus_cap.log', json_encode(['at' => date('c'), 'user' => $userId, 'source' => self::source(),
                'wanted' => $amount, 'given' => $allowed, 'today' => $given, 'cap' => $cap]) . "\n", FILE_APPEND | LOCK_EX);
            Notifications::notify($userId, 'warn', 'bcap.notify', ['n' => number($allowed), 'of' => number($amount), 'cap' => number($cap)]);
        }
        return $allowed;
    }

    /** The cap for a reward given outside VipRewards::grant (the VIP chest): capped amount, also written to the ledger. */
    public static function capAndRecord(Db $db, int $userId, int $amount, string $currency, string $source): int
    {
        if ($currency === 'goldcoins') {
            $amount = self::capGc($db, $userId, $amount);
        }
        if ($amount > 0) {
            self::record($db, $userId, ['type' => 'coins', 'amount' => $amount], $currency, $source);
        }
        return $amount;
    }

    /** Cuts by the cap today (Admin → Статистика бонусів). @return array{count: int, accounts: int, lost: int} */
    public static function capHits(): array
    {
        $today = date('Y-m-d');
        $count = 0;
        $lost = 0;
        $users = [];
        foreach (@file(BASE_PATH . '/storage/logs/bonus_cap.log', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $d = json_decode($line, true);
            if (is_array($d) && str_starts_with((string) ($d['at'] ?? ''), $today)) {
                $count++;
                $lost += (int) $d['wanted'] - (int) $d['given'];
                $users[(int) $d['user']] = true;
            }
        }
        return ['count' => $count, 'accounts' => count($users), 'lost' => $lost];
    }

    /** The mechanic that called VipRewards::grant: its class name (VipRewards itself for the VIP gifts). */
    private static function source(): string
    {
        $frames = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12);
        $grant = false;
        foreach ($frames as $f) {
            $class = (string) ($f['class'] ?? '');
            if ($class === VipRewards::class && ($f['function'] ?? '') === 'grant') {
                $grant = true;
                continue;
            }
            if ($grant && $class !== '' && $class !== Db::class && $class !== self::class) {
                $short = substr($class, (int) strrpos($class, '\\') + 1);
                return $short === 'VipRewards' ? 'VipRewards' : mb_substr($short, 0, 32);
            }
        }
        return 'other';
    }

    /**
     * Totals per source for a period: accounts, gc, bc, premium (days), items (pieces), rows.
     * @return array{rows: list<array>, total: array, days: list<array{day: string, gc: int, bc: int}>}
     */
    public static function stats(int $from, int $to): array
    {
        $db = Db::get();
        $a = date('Y-m-d H:i:s', $from);
        $b = date('Y-m-d H:i:s', $to);
        $rows = [];
        $add = static function (string $source, array $r) use (&$rows): void {
            $x = &$rows[$source];
            $x ??= ['source' => $source, 'accounts' => 0, 'gc' => 0, 'bc' => 0, 'premium' => 0, 'items' => 0, 'times' => 0];
            foreach (['accounts', 'gc', 'bc', 'premium', 'items', 'times'] as $k) {
                $x[$k] += (int) ($r[$k] ?? 0);
            }
            unset($x);
        };
        $days = [];
        if (self::ready()) {
            foreach ($db->all("SELECT source, COUNT(DISTINCT user_id) AS accounts, COUNT(*) AS times,
                                      SUM(IF(type = 'gc', amount, 0)) AS gc, SUM(IF(type = 'bc', amount, 0)) AS bc,
                                      SUM(IF(type = 'premium', amount, 0)) AS premium, SUM(IF(type = 'item', amount, 0)) AS items
                                 FROM bonus_ledger WHERE created_at >= ? AND created_at < ? GROUP BY source", [$a, $b]) as $r) {
                $add((string) $r['source'], $r);
            }
            foreach ($db->all("SELECT DATE(created_at) AS day, SUM(IF(type = 'gc', amount, 0)) AS gc, SUM(IF(type = 'bc', amount, 0)) AS bc
                                 FROM bonus_ledger WHERE created_at >= ? AND created_at < ? GROUP BY DATE(created_at)", [$a, $b]) as $r) {
                $days[(string) $r['day']] = ['day' => (string) $r['day'], 'gc' => (int) $r['gc'], 'bc' => (int) $r['bc']];
            }
        }
        // Bonus G-Coins written as payments rows (not through grant).
        $pay = [TopUp::X2_ACTION => 'TopUpX2', TopUp::HAPPY_ACTION => 'HappyHours', FirstTopUp::ACTION => 'FirstTopUp', Referrals::SHARE_ACTION => 'ReferralShare'];
        foreach ($db->all('SELECT action, COUNT(DISTINCT user_id) AS accounts, COUNT(*) AS times, SUM(amount) AS gc, DATE(created_at) AS day FROM payments
                            WHERE action IN (' . TopUp::in(array_keys($pay)) . ') AND created_at >= ? AND created_at < ? GROUP BY action, DATE(created_at)',
            [...array_keys($pay), $a, $b]) as $r) {
            $add($pay[$r['action']], ['accounts' => $r['accounts'], 'times' => $r['times'], 'gc' => $r['gc']]);
            $d = &$days[(string) $r['day']];
            $d ??= ['day' => (string) $r['day'], 'gc' => 0, 'bc' => 0];
            $d['gc'] += (int) $r['gc'];
            unset($d);
        }
        // Won prediction stakes (B-Coins won above the stake; by the day of the bet: the table keeps no payout time).
        if (Predictions::stakesReady()) {
            foreach ($db->all("SELECT COUNT(DISTINCT user_id) AS accounts, COUNT(*) AS times, SUM(payout - stake) AS bc FROM predictions
                                WHERE status = 'won' AND created_at >= ? AND created_at < ?", [$a, $b]) as $r) {
                if ((int) $r['times'] > 0) {
                    $add('PredictionStakes', $r);
                }
            }
        }
        // Accounts per source are counted per day for the payments rows; the overall unique count is read once.
        $total = ['accounts' => self::ready() ? (int) $db->value('SELECT COUNT(DISTINCT user_id) FROM bonus_ledger WHERE created_at >= ? AND created_at < ?', [$a, $b]) : 0,
            'gc' => 0, 'bc' => 0, 'premium' => 0, 'items' => 0, 'times' => 0];
        foreach ($rows as $r) {
            foreach (['gc', 'bc', 'premium', 'items', 'times'] as $k) {
                $total[$k] += $r[$k];
            }
        }
        $rows = array_values($rows);
        usort($rows, static fn ($x, $y) => [$y['gc'], $y['bc'], $y['times']] <=> [$x['gc'], $x['bc'], $x['times']]);
        ksort($days);
        return ['rows' => $rows, 'total' => $total, 'days' => array_values($days)];
    }

    /** Accounts that got the most G-Coins from bonuses in a period. @return list<array{id: int, username: string, gc: int, bc: int, times: int}> */
    public static function top(int $from, int $to, int $limit = 15): array
    {
        if (!self::ready()) {
            return [];
        }
        return Db::get()->all("SELECT u.id, u.username, SUM(IF(l.type = 'gc', l.amount, 0)) AS gc, SUM(IF(l.type = 'bc', l.amount, 0)) AS bc, COUNT(*) AS times
                                 FROM bonus_ledger l JOIN user u ON u.id = l.user_id
                                WHERE l.created_at >= ? AND l.created_at < ? GROUP BY u.id, u.username ORDER BY gc DESC, bc DESC LIMIT " . (int) $limit,
            [date('Y-m-d H:i:s', $from), date('Y-m-d H:i:s', $to)]);
    }
}
