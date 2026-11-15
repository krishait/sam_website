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

    /** Normalizes FunPay order status across RU / UK / EN locales to canonical values. */
    public static function normalizeStatus(string $status): string
    {
        $cleaned = trim($status);
        $key = mb_strtolower($cleaned, 'UTF-8');
        $aliases = [
            'закрыт' => 'Закрыт',
            'закрыто' => 'Закрыт',
            'закрито' => 'Закрыт',
            'закритий' => 'Закрыт',
            'closed' => 'Закрыт',
            'оплачен' => 'Оплачен',
            'оплачено' => 'Оплачен',
            'сплачено' => 'Оплачен',
            'сплачений' => 'Оплачен',
            'оплачений' => 'Оплачен',
            'paid' => 'Оплачен',
            'возврат' => 'Возврат',
            'возвращен' => 'Возврат',
            'возвращено' => 'Возврат',
            'повернення' => 'Возврат',
            'повернуто' => 'Возврат',
            'повернено' => 'Возврат',
            'refund' => 'Возврат',
            'refunded' => 'Возврат',
        ];
        return $aliases[$key] ?? $cleaned;
    }

    /**
     * Extracts the coin amount from a FunPay order title
     * (handles thousands separators like "10 500" / "10,500" and units "шт.", "pcs.", "монет", "coins").
     */
    public static function extractCoins(string $title): ?int
    {
        if ($title === '') {
            return null;
        }
        $num = '(\d+(?:(?:[\s\x{00A0}\x{202F}]+\d{3})+|(?:,\d{3})+)?)';
        $patterns = [
            '/' . $num . '\s*(?:монет[аыи]?|g-?coins?|coins?)(?![\p{L}\p{N}_])/iu',
            '/(?:^|,)\s*' . $num . '\s*(?:шт\.?|pcs\.?)(?![\p{L}\p{N}_])/iu',
            '/' . $num . '\s*(?:шт\.?|pcs\.?)(?![\p{L}\p{N}_])/iu',
            '/(?:^|,)\s*' . $num . '\s*$/u',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $title, $m)) {
                $amount = (int) preg_replace('/[\s\x{00A0}\x{202F},]+/u', '', $m[1]);
                if ($amount > 0) {
                    return $amount;
                }
            }
        }
        return null;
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
                $oldStatus = $fp->value('SELECT status FROM orders WHERE order_id = ?', [(string) $row['order_id']]);
                if (is_string($oldStatus) && self::normalizeStatus($oldStatus) === 'Оплачен') {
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
            $allowed = array_map(
                static fn (string $s): string => self::normalizeStatus($s),
                Config::get('topup.funpay.statuses', ['Закрыт', 'Оплачен'])
            );
            if (!in_array(self::normalizeStatus((string) $order['status']), $allowed, true)) {
                throw new PaymentException('not_paid');
            }
            $marker = (string) Config::get('topup.funpay.title_contains', '');
            if ($marker !== '' && mb_stripos((string) $order['title'], $marker) === false) {
                throw new PaymentException('wrong_lot');
            }
            $coins = self::extractCoins((string) $order['title']);
            if ($coins === null || $coins <= 0) {
                throw new PaymentException('no_amount');
            }

            $r = TopUp::credit($user, $coins, 'funpay_claim', $orderId);
            return $r + ['order' => $orderId];
        });
    }
}
