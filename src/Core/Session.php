<?php
declare(strict_types=1);

namespace Sam\Core;

final class Session
{
    private const IDLE_TIMEOUT = 7200; // 2 hours without activity -> new session

    public static function start(Request $request): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        if (PHP_VERSION_ID < 80400) {
            // PHP 8.4 deprecated these two settings (its defaults are already strong).
            ini_set('session.sid_length', '48');
            ini_set('session.sid_bits_per_character', '6');
        }

        session_name('SAM3SID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $request->isSecure(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $now = time();
        $last = $_SESSION['_last_seen'] ?? $now;
        if ($now - $last > self::IDLE_TIMEOUT) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['_last_seen'] = $now;
    }

    /** Call after login/logout so a pre-auth session id can never be reused. */
    public static function regenerate(): void
    {
        session_regenerate_id(true);
        unset($_SESSION['_csrf']);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function pull(string $key, mixed $default = null): mixed
    {
        $value = $_SESSION[$key] ?? $default;
        unset($_SESSION[$key]);
        return $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $p['path'],
                'secure' => $p['secure'],
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        session_destroy();
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
    }

    /** @return list<array{type: string, message: string}> */
    public static function takeFlashes(): array
    {
        return self::pull('_flash', []);
    }

    /** Old form input, so a failed form keeps what the user typed (never passwords). */
    public static function withOld(array $input): void
    {
        $_SESSION['_old'] = $input;
    }

    public static function old(string $key): string
    {
        return (string) ($_SESSION['_old_now'][$key] ?? '');
    }

    /** Moves last request's old input into the current request. */
    public static function ageOldInput(): void
    {
        $_SESSION['_old_now'] = $_SESSION['_old'] ?? [];
        unset($_SESSION['_old']);
    }
}
