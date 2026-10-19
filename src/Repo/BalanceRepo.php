<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Config;
use Sam\Core\Db;

/**
 * Reads `user_balances`. Each row carries balance_check = sha256("id:currency:balance:SECRET"),
 * exactly like the old site, so a row edited by hand in the DB is detected.
 * Milestone 1 is read-only: nothing here changes a balance.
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
