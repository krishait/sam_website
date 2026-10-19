<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Db;

/** VIP level from the total of donations, same thresholds as getVipInfo() on the old site. */
final class Vip
{
    /** [min total, level, shop discount %] from highest to lowest. */
    private const LEVELS = [
        [50500, 20, 80], [45500, 19, 79], [40500, 18, 78], [35500, 17, 77], [30500, 16, 76],
        [25500, 15, 75], [20500, 14, 70], [15500, 13, 65], [9500, 12, 60], [7500, 11, 55],
        [5500, 10, 50], [3500, 9, 45], [2500, 8, 40], [2000, 7, 35], [1800, 6, 30],
        [1500, 5, 25], [1000, 4, 20], [500, 3, 15], [100, 2, 10], [30, 1, 5],
    ];

    private const DONATION_ACTIONS = ['add', 'funpay_claim', 'paypal_topup', 'admin_add'];

    /** Counted by username, exactly like the old site, so both show the same VIP level. */
    public static function totalDonated(string $username): int
    {
        $in = implode(',', array_fill(0, count(self::DONATION_ACTIONS), '?'));
        return (int) Db::get()->value(
            "SELECT COALESCE(SUM(amount), 0) FROM payments WHERE username = ? AND action IN ($in)",
            [$username, ...self::DONATION_ACTIONS]
        );
    }

    /** @return array{level: int, discount: int, next_at: ?int, current_at: int} */
    public static function info(int $total): array
    {
        $next = null;
        foreach (self::LEVELS as [$min, $level, $discount]) {
            if ($total >= $min) {
                return ['level' => $level, 'discount' => $discount, 'next_at' => $next, 'current_at' => $min];
            }
            $next = $min;
        }
        return ['level' => 0, 'discount' => 0, 'next_at' => $next, 'current_at' => 0];
    }
}
