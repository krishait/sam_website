<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Repo\BalanceRepo;

/**
 * Game servers and their B-Coins (Admin → Сервери, table server_settings, sql_servers.sql).
 *
 * Every server of config 'servers' (any ids, any number) shares the common B-Coins: the user_balances currency config
 * 'app.common_bc' names (default 'coins'). A server is «new» for new_days days after its launch_at (and from 30 days
 * before it): then it has a wallet of its own, currency 'srv:<id>' in user_balances (signed like every balance), so
 * players with big savings do not get ahead there; several servers may be new at once. Everything that pays out B-Coins
 * «for a server» (bonus server, cases, quests, launch and server bonuses, the shop for a character) goes through
 * BalanceRepo::coinColumnForServer(), which asks wallet() here. When the period ends, cron/server_wallets.php moves
 * what is left into the common B-Coins at the server's merge_rate (default 1:1) and the server becomes an ordinary one.
 * gc_daily_limit: how many G-Coins a player may spend per day on a new server's characters (ServerShop).
 * Any other B-Coins currency (coins2..coins5 of old servers, e.g. a closed free PvP server) is a legacy balance:
 * never shown to players, never spent, never merged by itself (Domain\LegacyBalances: Admin «Очистити» / «Відновити»).
 */
final class Servers
{
    public const WALLET_PREFIX = 'srv:';

    /** The own wallet currency of a server (used only while it is new). */
    public static function walletOf(int $id): string
    {
        return self::WALLET_PREFIX . $id;
    }

    /** Server id of a wallet currency 'srv:<id>', else null. */
    public static function walletServer(string $currency): ?int
    {
        return preg_match('/^srv:([1-9]\d{0,5})$/', $currency, $m) ? (int) $m[1] : null;
    }

    /** The common B-Coins currency: config 'app.common_bc', default 'coins'. */
    public static function common(): string
    {
        $c = (string) Config::get('app.common_bc', 'coins');
        return in_array($c, BalanceRepo::CURRENCIES, true) && $c !== 'goldcoins' ? $c : 'coins';
    }

    /**
     * The account's bonus server: whose B-Coins the cases, the «BC бонусного сервера гравця» rewards and the top bar use
     * (BalanceRepo::coinColumnForServer: that server's own wallet while it is new, else the common B-Coins). It is the
     * server of the main character (Кабінет → Персонажі); without one, or when that server is not in config 'servers',
     * the one saved before (user.bonus_svr: the old «Бонусний сервер» choice, kept in step by MainCharacter::set).
     * 0 = none yet (the cases ask to choose a main character).
     */
    public static function bonusOf(array $user): int
    {
        $ref = \Sam\Repo\MainCharacter::get((int) ($user['id'] ?? 0));
        $svr = $ref !== null ? (int) strstr($ref, ':', true) : 0;
        if (self::exists($svr)) {
            return $svr;
        }
        $old = (int) ($user['bonus_svr'] ?? 0);
        return self::exists($old) ? $old : 0;
    }

    /** A server of config 'servers'. */
    public static function exists(int $id): bool
    {
        return $id >= 1 && array_key_exists($id, (array) Config::get('servers', []));
    }

    /**
     * The B-Coins currencies players can see and spend: the common one and the wallets of servers that are new now.
     * @return list<string>
     */
    public static function activeColumns(): array
    {
        $out = [self::common()];
        foreach (self::all() as $s) {
            if ($s['is_new']) {
                $out[] = $s['wallet'];
            }
        }
        return array_values(array_unique($out));
    }

    /** G-Coins, the common B-Coins or a new server's wallet: what players see, spend and admins credit. */
    public static function spendable(string $currency): bool
    {
        return $currency === 'goldcoins' || in_array($currency, self::activeColumns(), true);
    }
    public const DEFAULT_DAYS = 60;
    public const DEFAULT_GC_LIMIT = 5000;

    /** @var array<int, array>|null */
    private static ?array $rows = null;

    private static ?bool $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'server_settings'"
        ) !== null;
    }

    /**
     * Every server of the config with its settings.
     * @return array<int, array{id: int, name: string, launch_at: ?string, new_days: int, merge_rate: float, gc_daily_limit: int, merged_at: ?string, is_new: bool, new_until: ?int, wallet: string}>
     */
    public static function all(): array
    {
        if (self::$rows === null) {
            $saved = [];
            if (self::ready()) {
                foreach (Db::get()->all('SELECT * FROM server_settings') as $r) {
                    $saved[(int) $r['server_id']] = $r;
                }
            }
            self::$rows = [];
            foreach ((array) Config::get('servers', []) as $id => $name) {
                $id = (int) $id;
                $r = $saved[$id] ?? [];
                $launch = isset($r['launch_at']) && $r['launch_at'] !== null ? (string) $r['launch_at'] : null;
                $days = (int) ($r['new_days'] ?? self::DEFAULT_DAYS);
                $until = $launch !== null ? strtotime($launch) + $days * 86400 : null;
                $isNew = $until !== null && empty($r['merged_at']) && time() < $until && time() >= strtotime($launch) - 30 * 86400;
                self::$rows[$id] = [
                    'id' => $id, 'name' => (string) $name, 'launch_at' => $launch, 'new_days' => $days,
                    'merge_rate' => (float) ($r['merge_rate'] ?? 1), 'gc_daily_limit' => (int) ($r['gc_daily_limit'] ?? self::DEFAULT_GC_LIMIT),
                    'merged_at' => $r['merged_at'] ?? null, 'is_new' => $isNew, 'new_until' => $until,
                    'wallet' => $isNew ? self::walletOf($id) : self::common(),
                ];
            }
        }
        return self::$rows;
    }

    public static function get(int $id): ?array
    {
        return self::all()[$id] ?? null;
    }

    public static function isNew(int $id): bool
    {
        return (bool) (self::get($id)['is_new'] ?? false);
    }

    /** Balance column of a server's B-Coins: its own wallet while it is new, else the common one. */
    public static function wallet(int $id): string
    {
        return self::get($id)['wallet'] ?? self::common();
    }

    /** Admin form. @return list<string> bad fields */
    public static function save(int $id, array $in): array
    {
        if (!isset(self::all()[$id])) {
            return ['id'];
        }
        $bad = [];
        $launch = trim((string) ($in['launch_at'] ?? ''));
        $ts = $launch === '' ? null : strtotime($launch);
        if ($launch !== '' && $ts === false) {
            $bad[] = t('srv.launch_at');
        }
        $days = (int) ($in['new_days'] ?? self::DEFAULT_DAYS);
        $rate = round((float) str_replace(',', '.', (string) ($in['merge_rate'] ?? '1')), 3);
        $gc = (int) ($in['gc_daily_limit'] ?? self::DEFAULT_GC_LIMIT);
        if ($days < 0 || $days > 365) {
            $bad[] = t('srv.new_days');
        }
        if ($rate < 0 || $rate > 100) {
            $bad[] = t('srv.merge_rate');
        }
        if ($gc < 0 || $gc > 10_000_000) {
            $bad[] = t('srv.gc_limit');
        }
        if ($bad) {
            return $bad;
        }
        Db::get()->exec(
            'INSERT INTO server_settings (server_id, launch_at, new_days, merge_rate, gc_daily_limit) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE merged_at = IF(launch_at <=> VALUES(launch_at), merged_at, NULL), launch_at = VALUES(launch_at), new_days = VALUES(new_days), merge_rate = VALUES(merge_rate), gc_daily_limit = VALUES(gc_daily_limit)',
            [$id, $ts === null ? null : date('Y-m-d H:i:s', $ts), $days, $rate, $gc]
        );
        self::$rows = null;
        return [];
    }

    /**
     * Moves a server's own wallet into the common B-Coins at its merge_rate (rounded down) and marks it merged; each
     * account in its own transaction (rows locked, both balances re-signed by BalanceRepo::change). Safe to run again:
     * an emptied wallet is skipped. $force: before the end of the period (Admin «Злити зараз»).
     * @return array{accounts: int, moved: int, credited: int}
     */
    public static function merge(int $id, bool $force = false): array
    {
        $s = self::get($id);
        if ($s === null || !self::ready()) {
            return ['accounts' => 0, 'moved' => 0, 'credited' => 0];
        }
        if (!$force && ($s['new_until'] === null || time() < $s['new_until'])) {
            return ['accounts' => 0, 'moved' => 0, 'credited' => 0];
        }
        $done = self::mergeColumn(self::walletOf($id), (float) $s['merge_rate'], $s['name']);
        Db::get()->exec('INSERT INTO server_settings (server_id, merged_at) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE merged_at = NOW()', [$id]);
        \Sam\Admin\Audit::log('server_merge', null, ['server' => $id, 'force' => $force] + $done);
        self::$rows = null;
        return $done;
    }

    /**
     * Moves a whole B-Coins currency into the common one at $rate (rounded down), account by account (own transaction,
     * rows locked, both re-signed). Refuses the common one and G-Coins.
     * @return array{accounts: int, moved: int, credited: int}
     */
    public static function mergeColumn(string $col, float $rate, string $label): array
    {
        $common = self::common();
        $done = ['accounts' => 0, 'moved' => 0, 'credited' => 0];
        if ($col === $common || !BalanceRepo::valid($col) || $col === 'goldcoins') {
            return $done;
        }
        $db = Db::get();
        $s = ['merge_rate' => $rate, 'name' => $label];
        foreach ($db->all('SELECT user_id FROM user_balances WHERE currency_type = ? AND balance > 0', [$col]) as $row) {
            $uid = (int) $row['user_id'];
            try {
                $r = $db->transaction(static function (Db $db) use ($uid, $col, $s, $common): array {
                    $amount = (int) $db->value('SELECT balance FROM user_balances WHERE user_id = ? AND currency_type = ? FOR UPDATE', [$uid, $col]);
                    if ($amount <= 0) {
                        return [0, 0];
                    }
                    BalanceRepo::change($db, $uid, $col, -$amount);
                    $credit = (int) floor($amount * $s['merge_rate']);
                    if ($credit > 0) {
                        BalanceRepo::change($db, $uid, $common, $credit);
                    }
                    return [$amount, $credit];
                });
            } catch (\Throwable $e) {
                \Sam\Core\ErrorHandler::log($e); // a broken balance check: that account waits for Admin → player → «Відновити підпис»
                continue;
            }
            if ($r[0] > 0) {
                $done['accounts']++;
                $done['moved'] += $r[0];
                $done['credited'] += $r[1];
                Notifications::notify($uid, 'info', 'srv.notify_merged', ['server' => $s['name'], 'n' => number($r[0]), 'm' => number($r[1])], '/cabinet');
            }
        }
        return $done;
    }

    /** Cron: merges every server whose «new» period has ended and is not merged yet. @return array<int, array> */
    public static function mergeDue(): array
    {
        $out = [];
        foreach (self::all() as $id => $s) {
            if ($s['merged_at'] === null && $s['new_until'] !== null && time() >= $s['new_until']) {
                $out[$id] = self::merge($id);
            }
        }
        return $out;
    }
}
