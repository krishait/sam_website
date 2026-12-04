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
    /** The fixed currencies: G-Coins, the common B-Coins and the old per-server columns (coins2..coins5: legacy, Domain\Servers). */
    public const CURRENCIES = ['goldcoins', 'coins', 'coins2', 'coins3', 'coins4', 'coins5'];

    /** A fixed currency or a server's own wallet 'srv:<id>' (Domain\Servers). */
    public static function valid(string $currency): bool
    {
        return in_array($currency, self::CURRENCIES, true) || \Sam\Domain\Servers::walletServer($currency) !== null;
    }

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
        // the fixed ones and the wallets of servers that are new now (0 until the first coin), then any other wallet row
        foreach ([...self::CURRENCIES, ...\Sam\Domain\Servers::activeColumns()] as $currency) {
            $result[$currency] = ['balance' => 0, 'valid' => true];
        }
        foreach ($rows as $row) {
            $currency = (string) $row['currency_type'];
            if (!self::valid($currency)) {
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
        if (!self::valid($currency)) {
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

    /**
     * Admin repair of a balance whose check no longer matches (edited by hand, a broken update): writes the value the
     * admin confirmed with a fresh check. The secret and the check itself stay as they are. Must run inside
     * Db::transaction(); the row is locked. @return array{old: int, old_valid: bool, existed: bool}
     */
    public static function repair(Db $db, int $userId, string $currency, int $value): array
    {
        if (!self::valid($currency) || $value < 0) {
            throw new \InvalidArgumentException('currency / value');
        }
        $row = $db->one('SELECT balance, balance_check FROM user_balances WHERE user_id = ? AND currency_type = ? FOR UPDATE', [$userId, $currency]);
        $old = (int) ($row['balance'] ?? 0);
        $db->exec(
            'INSERT INTO user_balances (user_id, currency_type, balance, balance_check) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE balance = VALUES(balance), balance_check = VALUES(balance_check)',
            [$userId, $currency, $value, self::sign($userId, $currency, $value)]
        );
        return ['old' => $old, 'old_valid' => $row === null || hash_equals(self::sign($userId, $currency, $old), (string) $row['balance_check']), 'existed' => $row !== null];
    }

    /**
     * Rows whose check does not match (read only). @return list<array{user_id: int, currency: string, balance: int}>
     * $userId: one account, or null for every account (in pages of 5000 rows).
     */
    public static function invalidRows(?int $userId = null): array
    {
        $out = [];
        $db = Db::get();
        $last = 0;
        do {
            $rows = $userId !== null
                ? $db->all('SELECT id, user_id, currency_type, balance, balance_check FROM user_balances WHERE user_id = ?', [$userId])
                : $db->all('SELECT id, user_id, currency_type, balance, balance_check FROM user_balances WHERE id > ? ORDER BY id LIMIT 5000', [$last]);
            foreach ($rows as $r) {
                $last = (int) $r['id'];
                if (!hash_equals(self::sign((int) $r['user_id'], (string) $r['currency_type'], (int) $r['balance']), (string) $r['balance_check'])) {
                    $out[] = ['user_id' => (int) $r['user_id'], 'currency' => (string) $r['currency_type'], 'balance' => (int) $r['balance']];
                }
            }
        } while ($userId === null && count($rows) === 5000);
        return $out;
    }

    public static function sign(int $userId, string $currency, int $balance): string
    {
        return hash('sha256', "{$userId}:{$currency}:{$balance}:" . Config::get('security.balance_secret'));
    }

    /**
     * The B-Coins currency of a server: the common one, or the server's own wallet 'srv:<id>' while it is a new server
     * (Admin → Сервери, Domain\Servers). Old per-server columns (coins2..coins5) are never used.
     */
    public static function coinColumnForServer(int $server): string
    {
        return \Sam\Domain\Servers::wallet($server);
    }
}
