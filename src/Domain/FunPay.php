<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;

/**
 * FunPay orders are written into the `funpay_orders` DB by the parser bot.
 * A player claims an order by its number; we credit the "N шт." from the lot title.
 *
 * Fixes over the old site:
 *  - the same order cannot be credited twice by two parallel requests (lock);
 *  - the lot title must belong to this game (config topup.funpay.title_contains),
 *    so an order for a different lot of the same seller cannot be turned into coins;
 *  - premium bonus extends instead of overwriting.
 */
final class FunPay
{
    public static function hasAgreed(int $userId): bool
    {
        return Db::get('db_funpay')->value('SELECT 1 FROM donation_agreements WHERE user_id = ? LIMIT 1', [$userId]) !== null;
    }

    public static function agree(int $userId, string $username): void
    {
        Db::get('db_funpay')->exec(
            'INSERT IGNORE INTO donation_agreements (user_id, username, agreed_at) VALUES (?, ?, NOW())',
            [$userId, $username]
        );
    }

    public static function normalize(string $orderId): string
    {
        return strtoupper(ltrim(trim($orderId), '#'));
    }

    /** @return array{coins: int, premium: bool, order: string} */
    public static function claim(array $user, string $rawOrderId): array
    {
        if (!Config::get('topup.funpay.enabled', false)) {
            throw new PaymentException('method_off'); // switched off in the admin panel
        }
        $orderId = self::normalize($rawOrderId);
        if (!preg_match('/^[A-Z0-9]{6,20}$/', $orderId)) {
            throw new PaymentException('bad_order');
        }
        if (!self::hasAgreed((int) $user['id'])) {
            throw new PaymentException('agree_first');
        }

        return TopUp::withLock('funpay:' . $orderId, static function () use ($user, $orderId): array {
            $fp = Db::get('db_funpay');

            // Old rule kept: an order that was paid but never confirmed by the buyer for 24h+
            // blocks new claims (protects against refunds after the coins were spent).
            $old = Db::get()->all(
                "SELECT order_id FROM payments WHERE username = ? AND action = 'funpay_claim' AND created_at < NOW() - INTERVAL 24 HOUR",
                [(string) $user['username']]
            );
            foreach ($old as $row) {
                if ($fp->value('SELECT status FROM orders WHERE order_id = ?', [(string) $row['order_id']]) === 'Оплачен') {
                    throw new PaymentException('unconfirmed', ['order' => $row['order_id']]);
                }
            }

            if (Db::get()->value('SELECT 1 FROM payments WHERE order_id = ? LIMIT 1', [$orderId]) !== null) {
                throw new PaymentException('already_used');
            }
            $order = $fp->one('SELECT title, status FROM orders WHERE order_id = ?', [$orderId]);
            if ($order === null) {
                throw new PaymentException('not_found');
            }
            if (!in_array($order['status'], Config::get('topup.funpay.statuses', ['Закрыт', 'Оплачен']), true)) {
                throw new PaymentException('not_paid');
            }
            $marker = (string) Config::get('topup.funpay.title_contains', '');
            if ($marker !== '' && mb_stripos((string) $order['title'], $marker) === false) {
                throw new PaymentException('wrong_lot');
            }
            if (!preg_match('/,\s*(\d+)\s*шт\./u', (string) $order['title'], $m) || (int) $m[1] <= 0) {
                throw new PaymentException('no_amount');
            }
            $coins = (int) $m[1];

            $r = TopUp::credit($user, $coins, 'funpay_claim', $orderId);
            return $r + ['order' => $orderId];
        });
    }
}
