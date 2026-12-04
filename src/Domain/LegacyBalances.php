<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Db;
use Sam\Repo\BalanceRepo;

/**
 * Legacy B-Coins balances: any currency in user_balances that is not G-Coins, the common B-Coins or the wallet of a
 * server that is new now (Domain\Servers), e.g. coins2..coins5 left from old servers (a closed free PvP server). They
 * are never shown to players or spent. Admin → Сервери «Очистити старі рахунки» (or bin/clear_legacy_balances.php)
 * copies every non-zero row to legacy_balances (sql_servers_legacy.sql: balance and its signature as they were, who and
 * when) and sets the balance to 0 with a fresh signature; «Відновити» writes the copies back. G-Coins and the common
 * B-Coins are never touched.
 */
final class LegacyBalances
{
    private const CHUNK = 500;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'legacy_balances'"
        ) !== null;
    }

    public static function isLegacy(string $currency): bool
    {
        return $currency !== '' && $currency !== 'goldcoins' && $currency !== Servers::common() && !Servers::spendable($currency);
    }

    /**
     * Legacy currencies that still hold coins. @return array<string, array{accounts: int, sum: int}>
     */
    public static function current(): array
    {
        $out = [];
        foreach (Db::get()->all('SELECT currency_type AS c, COUNT(*) AS n, COALESCE(SUM(balance), 0) AS sum FROM user_balances WHERE balance <> 0 GROUP BY currency_type ORDER BY currency_type') as $r) {
            if (self::isLegacy((string) $r['c'])) {
                $out[(string) $r['c']] = ['accounts' => (int) $r['n'], 'sum' => (int) $r['sum']];
            }
        }
        return $out;
    }

    /**
     * Copies waiting to be restored. @return array<string, array{accounts: int, sum: int, cleared_at: string}>
     */
    public static function backups(): array
    {
        if (!self::ready()) {
            return [];
        }
        $out = [];
        foreach (Db::get()->all('SELECT currency_type AS c, COUNT(*) AS n, COALESCE(SUM(balance), 0) AS sum, MAX(cleared_at) AS at FROM legacy_balances WHERE restored_at IS NULL GROUP BY currency_type ORDER BY currency_type') as $r) {
            $out[(string) $r['c']] = ['accounts' => (int) $r['n'], 'sum' => (int) $r['sum'], 'cleared_at' => (string) $r['at']];
        }
        return $out;
    }

    /**
     * Backs up and zeroes every non-zero balance of a legacy currency (chunks of 500 accounts per transaction, rows
     * locked). $by: who (admin username or 'cli'). @return array{accounts: int, sum: int}
     */
    public static function clear(string $currency, string $by): array
    {
        if (!self::isLegacy($currency) || !self::ready()) {
            throw new \InvalidArgumentException('not a legacy currency');
        }
        $done = ['accounts' => 0, 'sum' => 0];
        $db = Db::get();
        $ids = array_map('intval', array_column($db->all('SELECT id FROM user_balances WHERE currency_type = ? AND balance <> 0 ORDER BY id', [$currency]), 'id'));
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $r = $db->transaction(static function (Db $db) use ($chunk, $currency, $by): array {
                $n = 0;
                $sum = 0;
                $in = implode(',', array_fill(0, count($chunk), '?'));
                foreach ($db->all("SELECT id, user_id, balance, balance_check FROM user_balances WHERE id IN ($in) AND currency_type = ? AND balance <> 0 FOR UPDATE", [...$chunk, $currency]) as $b) {
                    $uid = (int) $b['user_id'];
                    $amount = (int) $b['balance'];
                    $db->exec('INSERT INTO legacy_balances (user_id, currency_type, balance, balance_check, check_ok, cleared_by) VALUES (?, ?, ?, ?, ?, ?)', [
                        $uid, $currency, $amount, $b['balance_check'],
                        hash_equals(BalanceRepo::sign($uid, $currency, $amount), (string) $b['balance_check']) ? 1 : 0, mb_substr($by, 0, 64),
                    ]);
                    $db->exec('UPDATE user_balances SET balance = 0, balance_check = ? WHERE id = ?', [BalanceRepo::sign($uid, $currency, 0), (int) $b['id']]);
                    $n++;
                    $sum += $amount;
                }
                return [$n, $sum];
            });
            $done['accounts'] += $r[0];
            $done['sum'] += $r[1];
        }
        \Sam\Admin\Audit::log('legacy_clear', null, ['currency' => $currency, 'by' => $by] + $done);
        return $done;
    }

    /**
     * Writes the copies of a currency back: balance and signature exactly as they were. An account whose balance is no
     * longer 0 is skipped (its copy stays). @return array{accounts: int, sum: int, skipped: int}
     */
    public static function restore(string $currency, string $by): array
    {
        if (!self::ready() || $currency === 'goldcoins' || $currency === Servers::common() || Servers::spendable($currency)) {
            throw new \InvalidArgumentException('not a legacy currency');
        }
        $done = ['accounts' => 0, 'sum' => 0, 'skipped' => 0];
        $db = Db::get();
        $ids = array_map('intval', array_column($db->all('SELECT id FROM legacy_balances WHERE currency_type = ? AND restored_at IS NULL ORDER BY id', [$currency]), 'id'));
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $r = $db->transaction(static function (Db $db) use ($chunk, $currency): array {
                $r = [0, 0, 0];
                $in = implode(',', array_fill(0, count($chunk), '?'));
                foreach ($db->all("SELECT id, user_id, balance, balance_check FROM legacy_balances WHERE id IN ($in) AND restored_at IS NULL FOR UPDATE", $chunk) as $c) {
                    $uid = (int) $c['user_id'];
                    $now = $db->one('SELECT id, balance FROM user_balances WHERE user_id = ? AND currency_type = ? FOR UPDATE', [$uid, $currency]);
                    if ($now !== null && (int) $now['balance'] !== 0) {
                        $r[2]++;
                        continue;
                    }
                    $db->exec(
                        'INSERT INTO user_balances (user_id, currency_type, balance, balance_check) VALUES (?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE balance = VALUES(balance), balance_check = VALUES(balance_check)',
                        [$uid, $currency, (int) $c['balance'], $c['balance_check']]
                    );
                    $db->exec('UPDATE legacy_balances SET restored_at = NOW() WHERE id = ?', [(int) $c['id']]);
                    $r[0]++;
                    $r[1] += (int) $c['balance'];
                }
                return $r;
            });
            $done['accounts'] += $r[0];
            $done['sum'] += $r[1];
            $done['skipped'] += $r[2];
        }
        \Sam\Admin\Audit::log('legacy_restore', null, ['currency' => $currency, 'by' => $by] + $done);
        return $done;
    }
}
