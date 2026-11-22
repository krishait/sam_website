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

    /** One reward given (inside VipRewards::grant's transaction). $currency: the balance column for coins, else null. */
    public static function record(Db $db, int $userId, array $reward, ?string $currency): void
    {
        if (!self::ready()) {
            return;
        }
        $type = $currency !== null ? ($currency === 'goldcoins' ? 'gc' : 'bc') : (string) $reward['type'];
        if (!in_array($type, ['gc', 'bc', 'premium', 'item'], true)) {
            return;
        }
        $db->exec('INSERT INTO bonus_ledger (user_id, source, type, amount, item_id) VALUES (?, ?, ?, ?, ?)',
            [$userId, self::source(), $type, (int) $reward['amount'], $type === 'item' ? (int) $reward['item'] : null]);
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
