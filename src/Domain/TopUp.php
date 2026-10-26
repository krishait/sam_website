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
    /**
     * payments.action of real-money top-ups (G-Coins bought), every payment method. The one list for ratings,
     * giveaways, the battle pass, finances and admin stats: a new payment method is added here only.
     */
    public const ACTIONS = ['funpay_claim', 'paypal_topup', 'monobank_jar'];

    /** Counted as donated (VIP level, top-up history): real top-ups plus manual credits (old site "add", admin "admin_add"). */
    public const DONATED_ACTIONS = [...self::ACTIONS, 'add', 'admin_add'];

    /** "?, ?, ?" for an IN (...) of $actions. */
    public static function in(array $actions = self::ACTIONS): string
    {
        return implode(', ', array_fill(0, count($actions), '?'));
    }

    /**
     * @param ?callable(Db): void $alsoInTx more writes that must succeed or fail with the credit (Monobank's bonus code)
     * @return array{coins: int, premium: bool}
     */
    public static function credit(array $user, int $coins, string $action, string $paymentId, ?callable $alsoInTx = null): array
    {
        $db = Db::get();
        $vipBefore = Vip::info(Vip::totalDonated((string) $user['username']))['level'];
        $r = $db->transaction(static function (Db $db) use ($user, $coins, $action, $paymentId, $alsoInTx): array {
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
            if ($alsoInTx !== null) {
                $alsoInTx($db);
            }
            return ['coins' => $coins, 'premium' => $premium];
        });
        // A new VIP level (and its gifts) goes to the notification center: the player may not be on the site (Monobank cron).
        $vipAfter = Vip::info(Vip::totalDonated((string) $user['username']))['level'];
        if ($vipAfter > $vipBefore) {
            Notifications::notify((int) $user['id'], 'success', 'notif.ev_vip_level', ['n' => $vipAfter], '/cabinet/vip-rewards');
        }
        return $r;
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
            'SELECT amount, action, order_id, created_at FROM payments
              WHERE username = ? AND action IN (' . self::in(self::DONATED_ACTIONS) . ')
              ORDER BY created_at DESC LIMIT ?',
            [$username, ...self::DONATED_ACTIONS, $limit]
        );
    }
}
