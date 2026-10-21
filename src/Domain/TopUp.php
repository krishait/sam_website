<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Repo\BalanceRepo;

/**
 * Crediting G-Coins for real payments. Shared rules for every payment method:
 *  - one payment id can be credited only once (named DB lock + check inside the lock);
 *  - coins + premium bonus + payments row are written in one transaction;
 *  - premium bonus extends premium, never shortens it (the old FunPay code did).
 */
final class TopUp
{
    /** @return array{coins: int, premium: bool} */
    public static function credit(array $user, int $coins, string $action, string $paymentId): array
    {
        $db = Db::get();
        return $db->transaction(static function (Db $db) use ($user, $coins, $action, $paymentId): array {
            if ($db->value('SELECT 1 FROM payments WHERE order_id = ? LIMIT 1', [$paymentId]) !== null) {
                throw new PaymentException('already_used');
            }
            $userId = (int) $user['id'];
            BalanceRepo::change($db, $userId, 'goldcoins', $coins);

            $premium = false;
            $min = (int) Config::get('topup.premium_bonus.min_coins', 100);
            $days = (int) Config::get('topup.premium_bonus.days', 7);
            if ($min > 0 && $coins >= $min && $days > 0) {
                $db->exec(
                    'UPDATE user SET premium = 1,
                            premium_until = GREATEST(COALESCE(premium_until, NOW()), NOW() + INTERVAL ? DAY)
                      WHERE id = ?',
                    [$days, $userId]
                );
                $premium = true;
            }
            $db->exec(
                'INSERT INTO payments (user_id, username, amount, action, order_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
                [$userId, (string) $user['username'], $coins, $action, $paymentId]
            );
            return ['coins' => $coins, 'premium' => $premium];
        });
    }

    /** Runs $fn while holding a lock for this payment id, so two clicks cannot credit twice. */
    public static function withLock(string $paymentId, callable $fn): mixed
    {
        $db = Db::get();
        $name = 'sam3_pay:' . substr(hash('sha256', $paymentId), 0, 40);
        if (!$db->lock($name, 5)) {
            throw new PaymentException('busy');
        }
        try {
            return $fn();
        } finally {
            $db->unlock($name);
        }
    }

    /** @return list<array<string, mixed>> */
    public static function history(string $username, int $limit = 30): array
    {
        return Db::get()->all(
            "SELECT amount, action, order_id, created_at FROM payments
              WHERE username = ? AND action IN ('add', 'funpay_claim', 'paypal_topup', 'monobank_jar', 'admin_add')
              ORDER BY created_at DESC LIMIT ?",
            [$username, $limit]
        );
    }
}
