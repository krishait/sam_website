<?php
declare(strict_types=1);

namespace Sam\Admin;

use RuntimeException;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Repo\BalanceRepo;
use Sam\Repo\UserRepo;

/**
 * Clearing the site for a fresh start of the servers and the game. Only from the server's command line
 * (bin/site_wipe.php), only with 'maintenance' => ['allow_wipe' => true] in config.php, only after a typed phrase and
 * a full mysqldump of the site database. Admin → Обслуговування shows what it would clear (plan()).
 *
 * Table by table (SiteData::WIPE): settings, content, money and audit stay; player progress, game-synced data, chat
 * and logs are cleared; accounts and balances by the preset:
 *   accounts_gc  player accounts stay, G-Coins stay, B-Coins (every wallet) set to 0
 *   accounts     player accounts stay, every balance set to 0
 *   none         player accounts anonymised like a deleted account (AccountDeletion), only admins / moderators stay
 * Payments are always kept (so is the VIP level computed from them). The game servers' own databases are not touched.
 */
final class SiteWipe
{
    public const PRESETS = ['accounts_gc', 'accounts', 'none'];

    /** Chosen for the fresh start (10.12.2026): accounts and G-Coins stay. The others only with --preset on the command line. */
    public const DEFAULT_PRESET = 'accounts_gc';

    /** Logins and personal settings removed for player accounts with the 'none' preset. */
    private const PLAYER_LOGIN_TABLES = ['user_sessions', 'auth_tokens', 'push_subscriptions', 'user_prefs', 'chat_email_prefs'];

    public static function allowed(): bool
    {
        return Config::get('maintenance.allow_wipe') === true;
    }

    /** The phrase to type before clearing. */
    public static function phrase(): string
    {
        return 'ОЧИСТИТИ ' . (string) Config::get('db.name');
    }

    /**
     * What a wipe would do, table by table (read only).
     * @return list<array{table: string, action: string, rows: int, total: int}>
     *   action: keep | clear | zero_bc | zero_all | delete_bc | delete_all | anonymize | players | unknown
     */
    public static function plan(string $preset): array
    {
        self::checkPreset($preset);
        $db = Db::get();
        $out = [];
        foreach (SiteData::tables() as $t) {
            $total = (int) $db->value("SELECT COUNT(*) FROM `$t`");
            $kind = SiteData::WIPE[$t] ?? 'unknown';
            [$action, $rows] = match ($kind) {
                'keep', 'unknown' => [$kind, 0],
                'clear' => ['clear', $total],
                default => self::accountsAction($t, $preset),
            };
            $out[] = ['table' => $t, 'action' => $action, 'rows' => $rows, 'total' => $total];
        }
        return $out;
    }

    /** @return array{0: string, 1: int} */
    private static function accountsAction(string $t, string $preset): array
    {
        $db = Db::get();
        $staff = implode(',', [UserRepo::ROLE_ADMIN, UserRepo::ROLE_MODERATOR]);
        return match ($t) {
            'user' => $preset === 'none'
                ? ['anonymize', (int) $db->value("SELECT COUNT(*) FROM user WHERE usertype NOT IN ($staff) AND (username IS NULL OR username NOT LIKE 'Видалений акаунт #%')")]
                : ['keep', 0],
            'user_balances' => $preset === 'accounts_gc'
                ? ['zero_bc', (int) $db->value("SELECT COUNT(*) FROM user_balances WHERE currency_type <> 'goldcoins' AND balance <> 0")]
                : ['zero_all', (int) $db->value('SELECT COUNT(*) FROM user_balances WHERE balance <> 0')],
            'legacy_balances' => $preset === 'accounts_gc'
                ? ['delete_bc', (int) $db->value("SELECT COUNT(*) FROM legacy_balances WHERE currency_type <> 'goldcoins'")]
                : ['delete_all', (int) $db->value('SELECT COUNT(*) FROM legacy_balances')],
            default => $preset === 'none' // logins of player accounts
                ? ['players', (int) $db->value("SELECT COUNT(*) FROM `$t` x JOIN user u ON u.id = x.user_id WHERE u.usertype NOT IN ($staff)")]
                : ['keep', 0],
        };
    }

    /**
     * A full dump of the site database (mysqldump, credentials in a temporary 0600 file, never on the command line).
     * @return string the file written
     */
    public static function dump(): string
    {
        $dir = (string) (Config::get('maintenance.backup_dir') ?: BASE_PATH . '/storage/backups');
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            throw new RuntimeException("Cannot create $dir");
        }
        $c = (array) Config::get('db');
        $cred = $dir . '/.my-' . bin2hex(random_bytes(6)) . '.cnf';
        $out = $dir . '/site-' . $c['name'] . '-' . date('Ymd-His') . '.sql';
        file_put_contents($cred, "[client]\nuser=\"" . addcslashes((string) $c['user'], '"\\') . "\"\npassword=\"" . addcslashes((string) $c['pass'], '"\\')
            . "\"\nhost=\"" . $c['host'] . "\"\nport=" . (int) ($c['port'] ?? 3306) . "\n");
        @chmod($cred, 0600);
        try {
            $cmd = [(string) (Config::get('maintenance.mysqldump') ?: 'mysqldump'), '--defaults-extra-file=' . $cred, '--single-transaction',
                '--routines', '--no-tablespaces', '--default-character-set=utf8mb4', '--result-file=' . $out, (string) $c['name']];
            $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            if (!is_resource($p)) {
                throw new RuntimeException('mysqldump could not be started');
            }
            stream_get_contents($pipes[1]);
            $err = stream_get_contents($pipes[2]);
            $code = proc_close($p);
            if ($code !== 0 || !is_file($out) || filesize($out) < 100) {
                throw new RuntimeException('mysqldump failed (' . $code . '): ' . trim((string) $err));
            }
            @chmod($out, 0600);
            return $out;
        } finally {
            @unlink($cred);
        }
    }

    /**
     * Clears the site. Callers check allowed(), the phrase and make the dump first (bin/site_wipe.php).
     * @return array<string, int> rows changed per table
     */
    public static function run(string $preset): array
    {
        self::checkPreset($preset);
        $db = Db::get();
        $done = [];
        $tables = SiteData::tables();
        foreach ($tables as $t) {
            if ((SiteData::WIPE[$t] ?? '') === 'clear') {
                $done[$t] = $db->exec("DELETE FROM `$t`");
            }
        }
        $staff = [UserRepo::ROLE_ADMIN, UserRepo::ROLE_MODERATOR];
        // balances: 0 with a fresh check (B-Coins only, or every wallet)
        $where = $preset === 'accounts_gc' ? "currency_type <> 'goldcoins' AND balance <> 0" : 'balance <> 0';
        foreach (array_chunk($db->all("SELECT user_id, currency_type FROM user_balances WHERE $where ORDER BY user_id"), 500) as $chunk) {
            $db->transaction(static function (Db $db) use ($chunk, &$done): void {
                foreach ($chunk as $b) {
                    if (BalanceRepo::valid((string) $b['currency_type'])) {
                        BalanceRepo::repair($db, (int) $b['user_id'], (string) $b['currency_type'], 0);
                    } else {
                        $db->exec('DELETE FROM user_balances WHERE user_id = ? AND currency_type = ?', [(int) $b['user_id'], (string) $b['currency_type']]);
                    }
                    $done['user_balances'] = ($done['user_balances'] ?? 0) + 1;
                }
            });
        }
        if (in_array('legacy_balances', $tables, true)) {
            $done['legacy_balances'] = $db->exec('DELETE FROM legacy_balances' . ($preset === 'accounts_gc' ? " WHERE currency_type <> 'goldcoins'" : ''));
        }
        if ($preset === 'none') {
            $in = implode(',', $staff);
            foreach (self::PLAYER_LOGIN_TABLES as $t) {
                if (in_array($t, $tables, true)) {
                    $done[$t] = $db->exec("DELETE x FROM `$t` x JOIN user u ON u.id = x.user_id WHERE u.usertype NOT IN ($in)");
                }
            }
            foreach ($db->all("SELECT * FROM user WHERE usertype NOT IN ($in) AND (username IS NULL OR username NOT LIKE 'Видалений акаунт #%')") as $u) {
                $db->transaction(static fn (Db $db) => AccountDeletion::anonymize($db, $u, false));
                $done['user'] = ($done['user'] ?? 0) + 1;
            }
        }
        // game-synced files (guild lists), filled again by the hourly import; caches
        foreach ([...(glob(BASE_PATH . '/storage/data/guilds/*.json') ?: []), ...(glob(BASE_PATH . '/storage/cache/*') ?: [])] as $f) {
            if (is_file($f) && basename($f) !== '.gitkeep' && @unlink($f)) {
                $done['files'] = ($done['files'] ?? 0) + 1;
            }
        }
        return array_filter($done);
    }

    private static function checkPreset(string $preset): void
    {
        if (!in_array($preset, self::PRESETS, true)) {
            throw new RuntimeException('preset');
        }
    }
}
