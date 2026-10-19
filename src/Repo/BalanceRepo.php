<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Config;
use Sam\Core\Db;

/**
 * Reads `user_balances`. Each row carries balance_check = sha256("id:currency:balance:SECRET"),
 * exactly like the old site, so a row edited by hand in the DB is detected.
 * Balances change only through change(), inside a transaction.
 */
final class BalanceRepo
{
    public const CURRENCIES = ['goldcoins', 'coins', 'coins2', 'coins3', 'coins4', 'coins5'];

    /**
     * @return array<string, array{balance: int, valid: bool}>
     */
    public static function forUser(int $userId): array
    {
        $rows = Db::get()->all(
            'SELECT currency_type, balance, balance_check FROM user_balances WHERE user_id = ?',
            [$userId]
        );

        $result = [];
        foreach (self::CURRENCIES as $currency) {
            $result[$currency] = ['balance' => 0, 'valid' => true];
        }
        foreach ($rows as $row) {
            $currency = (string) $row['currency_type'];
            if (!in_array($currency, self::CURRENCIES, true)) {
                continue;
            }
            $balance = (int) $row['balance'];
            $result[$currency] = [
                'balance' => $balance,
                'valid' => hash_equals(self::sign($userId, $currency, $balance), (string) $row['balance_check']),
            ];
        }
        return $result;
    }

    /**
     * Adds (or with a negative delta, takes) coins. Must run inside Db::transaction():
     * the row is locked, its checksum verified, and the new value written with a new checksum.
     * @return int the new balance
     */
    public static function change(Db $db, int $userId, string $currency, int $delta): int
    {
        if (!in_array($currency, self::CURRENCIES, true)) {
            throw new \InvalidArgumentException("Unknown currency $currency");
        }
        $row = $db->one(
            'SELECT balance, balance_check FROM user_balances WHERE user_id = ? AND currency_type = ? FOR UPDATE',
            [$userId, $currency]
        );
        $current = 0;
        if ($row !== null) {
            $current = (int) $row['balance'];
            if (!hash_equals(self::sign($userId, $currency, $current), (string) $row['balance_check'])) {
                error_log("BALANCE TAMPERING DETECTED user_id=$userId currency=$currency");
                throw new BalanceException('balance_integrity');
            }
        }
        $new = $current + $delta;
        if ($delta < 0 && $new < 0) {
            throw new BalanceException('not_enough_funds');
        }
        $db->exec(
            'INSERT INTO user_balances (user_id, currency_type, balance, balance_check) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE balance = VALUES(balance), balance_check = VALUES(balance_check)',
            [$userId, $currency, $new, self::sign($userId, $currency, $new)]
        );
        return $new;
    }

    public static function sign(int $userId, string $currency, int $balance): string
    {
        return hash('sha256', "{$userId}:{$currency}:{$balance}:" . Config::get('security.balance_secret'));
    }

    /** Which coin column belongs to which bonus server - same mapping as the old site. */
    public static function coinColumnForServer(int $bonusSvr): string
    {
        return ($bonusSvr >= 2 && $bonusSvr <= 5) ? 'coins' . $bonusSvr : 'coins';
    }
}
