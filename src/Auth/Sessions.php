<?php
declare(strict_types=1);

namespace Sam\Auth;

use Sam\Core\Db;
use Sam\Core\Request;

/**
 * The account's sign-ins on devices (Налаштування → Активні сесії). Each signed-in browser gets a random key in its
 * session; the table user_sessions keeps the key's hash, the browser, the IP and when it was last seen (updated at
 * most every few minutes) plus the hash of its "remember me" token. Ending a session marks it revoked and deletes its
 * remember token: that browser is signed out on its next request (Auth::boot). A password change ends all the others.
 * Table: sql_sessions.sql; without it nothing is recorded and the settings page shows only the recent logins.
 */
final class Sessions
{
    private const TOUCH_EVERY = 300;
    public const SHOW_DAYS = 30;

    public static function ready(): bool
    {
        static $ready = null;
        try {
            return $ready ??= Db::get()->value("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_sessions'") !== null;
        } catch (\Throwable) {
            return $ready = false;
        }
    }

    /** This browser's key hash (the key itself only lives in the PHP session). */
    public static function currentHash(): string
    {
        if (empty($_SESSION['_sess_key'])) {
            $_SESSION['_sess_key'] = bin2hex(random_bytes(16));
        }
        return hash('sha256', (string) $_SESSION['_sess_key']);
    }

    /** A fresh sign-in: a new key (Auth::login), so a new row. */
    public static function startNew(): void
    {
        unset($_SESSION['_sess_key'], $_SESSION['_sess_seen']);
    }

    /** The remember-me token this browser got (its hash), so ending the session also ends the token. */
    public static function rememberToken(string $hash): void
    {
        $_SESSION['_remember_hash'] = $hash;
        unset($_SESSION['_sess_seen']); // written with the next touch
    }

    /** A remember token was used up (one-time): the session it belonged to is gone (a new one starts now). */
    public static function forgetRemember(string $hash): void
    {
        if (self::ready()) {
            Db::get()->exec('DELETE FROM user_sessions WHERE remember_hash = ? AND revoked = 0', [$hash]);
        }
    }

    /**
     * Every request of a signed-in browser: false when this session was ended from another device (the caller signs it
     * out); otherwise records / refreshes it. Never throws.
     */
    public static function check(int $userId, Request $request): bool
    {
        if (!self::ready()) {
            return true;
        }
        try {
            $db = Db::get();
            $hash = self::currentHash();
            $row = $db->one('SELECT id, user_id, revoked FROM user_sessions WHERE key_hash = ?', [$hash]);
            if ($row !== null && (int) $row['revoked'] === 1) {
                return false; // ended from another device
            }
            if ($row !== null && (int) $row['user_id'] !== $userId) {
                return self::fresh($userId, $request); // another account in this browser without a new key
            }
            if ($row === null) {
                $db->exec('INSERT INTO user_sessions (user_id, key_hash, remember_hash, ip, user_agent) VALUES (?, ?, ?, ?, ?)',
                    [$userId, $hash, $_SESSION['_remember_hash'] ?? null, mb_substr($request->ip(), 0, 45), mb_substr($request->userAgent(), 0, 255)]);
                $_SESSION['_sess_seen'] = time();
            } elseif (time() - (int) ($_SESSION['_sess_seen'] ?? 0) >= self::TOUCH_EVERY) {
                $db->exec('UPDATE user_sessions SET last_seen = NOW(), ip = ?, remember_hash = COALESCE(?, remember_hash) WHERE id = ?',
                    [mb_substr($request->ip(), 0, 45), $_SESSION['_remember_hash'] ?? null, (int) $row['id']]);
                $_SESSION['_sess_seen'] = time();
            }
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
        }
        return true;
    }

    /** Another account signed in in this browser without a new key (should not happen): start a new row. */
    private static function fresh(int $userId, Request $request): bool
    {
        self::startNew();
        return self::check($userId, $request);
    }

    /** @return list<array> sessions seen in the last SHOW_DAYS days, the current one first */
    public static function list(int $userId): array
    {
        if (!self::ready()) {
            return [];
        }
        $db = Db::get();
        $db->exec('DELETE FROM user_sessions WHERE user_id = ? AND last_seen < NOW() - INTERVAL 60 DAY', [$userId]);
        $rows = $db->all('SELECT * FROM user_sessions WHERE user_id = ? AND revoked = 0 AND last_seen >= NOW() - INTERVAL ' . self::SHOW_DAYS . ' DAY ORDER BY last_seen DESC',
            [$userId]);
        $me = self::currentHash();
        foreach ($rows as &$r) {
            $r['current'] = hash_equals((string) $r['key_hash'], $me);
        }
        unset($r);
        usort($rows, static fn ($a, $b) => (int) $b['current'] <=> (int) $a['current']);
        return $rows;
    }

    /** End one session of the account (not the current one: that is "log out"). @return bool ended */
    public static function end(int $userId, int $id): bool
    {
        $row = Db::get()->one('SELECT id, key_hash, remember_hash FROM user_sessions WHERE id = ? AND user_id = ? AND revoked = 0', [$id, $userId]);
        if ($row === null || hash_equals((string) $row['key_hash'], self::currentHash())) {
            return false;
        }
        self::revoke([$row]);
        return true;
    }

    /** End every session of the account except this browser's. @return int how many */
    public static function endOthers(int $userId): int
    {
        if (!self::ready()) {
            return 0;
        }
        $rows = Db::get()->all('SELECT id, remember_hash FROM user_sessions WHERE user_id = ? AND revoked = 0 AND key_hash <> ?', [$userId, self::currentHash()]);
        self::revoke($rows);
        return count($rows);
    }

    private static function revoke(array $rows): void
    {
        $db = Db::get();
        foreach ($rows as $r) {
            $db->exec('UPDATE user_sessions SET revoked = 1 WHERE id = ?', [(int) $r['id']]);
            if (!empty($r['remember_hash'])) {
                $db->exec('DELETE FROM auth_tokens WHERE token = ?', [(string) $r['remember_hash']]);
            }
        }
    }

    /** "Chrome · Windows", "Safari · iPhone", "Гра" for the game client. */
    public static function device(string $ua): string
    {
        if ($ua === '') {
            return '—';
        }
        $os = match (true) {
            (bool) preg_match('/iPhone/i', $ua) => 'iPhone',
            (bool) preg_match('/iPad/i', $ua) => 'iPad',
            (bool) preg_match('/Android/i', $ua) => 'Android',
            (bool) preg_match('/Windows/i', $ua) => 'Windows',
            (bool) preg_match('/Mac OS X|Macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/Linux/i', $ua) => 'Linux',
            default => '',
        };
        $browser = match (true) {
            (bool) preg_match('/Edg\//', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/', $ua) => 'Opera',
            (bool) preg_match('/YaBrowser/', $ua) => 'Yandex',
            (bool) preg_match('/SamsungBrowser/', $ua) => 'Samsung Internet',
            (bool) preg_match('/Firefox\//', $ua) => 'Firefox',
            (bool) preg_match('/Chrome\//', $ua) => 'Chrome',
            (bool) preg_match('/Safari\//', $ua) => 'Safari',
            default => '',
        };
        $out = implode(' · ', array_filter([$browser, $os]));
        return $out !== '' ? $out : mb_substr($ua, 0, 60);
    }

    /** 203.0.113.* / 2001:db8:1:2:* */
    public static function maskIp(string $ip): string
    {
        if (str_contains($ip, ':')) {
            return implode(':', array_slice(explode(':', $ip), 0, 4)) . ':*';
        }
        $p = explode('.', $ip);
        return count($p) === 4 ? "$p[0].$p[1].$p[2].*" : $ip;
    }
}
