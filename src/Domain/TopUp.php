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
 *  - premium bonus extends premium, never shortens it (the old FunPay code did);
 *  - x2 event (Admin → Оплата): while it runs every top-up gets the same amount again as a bonus, written as its own
 *    payments row (action topup_x2_bonus, order id <payment>:x2) in the same transaction, so it is audited separately,
 *    does not count as money paid (VIP, ratings, giveaway, finances) and can never be added twice: the payment id
 *    itself is credited only once.
 *  - happy hours (Admin → Події → Щасливі години): +X% the same way (action topup_happy_bonus, order id <payment>:hh);
 *    never together with x2: the larger bonus counts.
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

    /** The x2 event's bonus row in payments. */
    public const X2_ACTION = 'topup_x2_bonus';

    /** The happy hours' bonus row in payments (Events type topup: +X% while a window is open). */
    public const HAPPY_ACTION = 'topup_happy_bonus';

    /** The player's top-up history: what was paid plus the x2 / happy hours bonuses. */
    public const HISTORY_ACTIONS = [...self::DONATED_ACTIONS, self::X2_ACTION, self::HAPPY_ACTION, FirstTopUp::ACTION, Referrals::SHARE_ACTION];

    /** The x2 event as set in the admin (null = off or not set): unix start / end. @return array{start: int, end: int}|null */
    public static function x2(): ?array
    {
        if (!Config::get('topup.x2.enabled', false)) {
            return null;
        }
        $start = \Sam\Repo\PaymentSettings::time((string) Config::get('topup.x2.start', ''));
        $end = \Sam\Repo\PaymentSettings::time((string) Config::get('topup.x2.end', ''));
        return $start !== null && $end !== null && $end > $start ? ['start' => $start, 'end' => $end] : null;
    }

    public static function x2Active(?int $now = null): bool
    {
        $x = self::x2();
        $now ??= time();
        return $x !== null && $now >= $x['start'] && $now < $x['end'];
    }

    /** "?, ?, ?" for an IN (...) of $actions. */
    public static function in(array $actions = self::ACTIONS): string
    {
        return implode(', ', array_fill(0, count($actions), '?'));
    }

    /**
     * @param ?callable(Db): void $alsoInTx more writes that must succeed or fail with the credit (Monobank's bonus code)
     * @return array{coins: int, premium: bool, bonus: int, first: array{coins: int, rewards: list<array>}} bonus: the x2 / happy hours
     *   extra coins (0 when none runs); first: the first top-up gift (FirstTopUp)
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
            // Before this payment's row: is it the account's first top-up? (Admin → Оплата → Подарунок за перше поповнення)
            $first = FirstTopUp::applyInTx($db, $user, $coins, $paymentId);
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
            $bonus = 0;
            $happy = $coins > 0 ? Events::topupPercent() : 0;
            if ($coins > 0 && self::x2Active() && $happy <= 100) {
                $bonus = $coins;
                BalanceRepo::change($db, $userId, 'goldcoins', $bonus);
                $db->exec(
                    'INSERT INTO payments (user_id, username, amount, action, order_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
                    [$userId, (string) $user['username'], $bonus, self::X2_ACTION, mb_substr($paymentId, 0, 96) . ':x2']
                );
            } elseif ($happy > 0 && ($bonus = intdiv($coins * $happy, 100)) > 0) {
                BalanceRepo::change($db, $userId, 'goldcoins', $bonus);
                $db->exec(
                    'INSERT INTO payments (user_id, username, amount, action, order_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
                    [$userId, (string) $user['username'], $bonus, self::HAPPY_ACTION, mb_substr($paymentId, 0, 96) . ':hh']
                );
            }
            // The inviter's share of this purchase (Referrals, from the paid coins only); the buyer keeps everything.
            Referrals::shareInTx($db, $userId, $coins, $paymentId);
            if ($alsoInTx !== null) {
                $alsoInTx($db);
            }
            return ['coins' => $coins, 'premium' => $premium, 'bonus' => $bonus, 'first' => $first];
        });
        // A new VIP level (and its gifts) goes to the notification center: the player may not be on the site (Monobank cron).
        $vipAfter = Vip::info(Vip::totalDonated((string) $user['username']))['level'];
        if ($vipAfter > $vipBefore) {
            Notifications::notify((int) $user['id'], 'success', 'notif.ev_vip_level', ['n' => $vipAfter], '/cabinet/vip-rewards');
        }
        try { // a step of the monthly top-up ladder reached by this payment
            foreach (TopUpLadder::reachedBy((int) $user['id'], $coins) as $step) {
                Notifications::notify((int) $user['id'], 'success', 'ladder.notify', ['n' => number($step)], '/topup#ladder');
            }
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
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
              WHERE username = ? AND action IN (' . self::in(self::HISTORY_ACTIONS) . ')
              ORDER BY created_at DESC LIMIT ?',
            [$username, ...self::HISTORY_ACTIONS, $limit]
        );
    }
}
