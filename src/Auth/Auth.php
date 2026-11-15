<?php
declare(strict_types=1);

namespace Sam\Auth;

use Sam\Core\Db;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Core\View;
use Sam\Mail\Mailer;
use Sam\Repo\UserRepo;
use Sam\Security\RateLimiter;

final class Auth
{
    public const OK = 'ok';
    public const NEEDS_2FA = '2fa';
    public const INVALID = 'invalid';
    public const LOCKED = 'locked';
    public const BANNED = 'banned';
    public const FROZEN = 'frozen';

    private const REMEMBER_COOKIE = 'sam3_remember';
    private const REMEMBER_DAYS = 30;

    /** Hash used when the login does not exist, so response time does not reveal valid usernames. */
    private const DUMMY_HASH = '$2y$10$7tFunVQ4S/Ryr3yE0Z5LkOaIX2fuBBvAyt0tEPGiiJtuBgdGKz22i';

    private static ?array $user = null;

    /** Restores the user from the session or from the remember-me cookie. */
    public static function boot(Request $request): void
    {
        $id = Session::get('uid');
        if ($id === null && isset($_COOKIE[self::REMEMBER_COOKIE])) {
            $id = self::loginFromCookie($request, (string) $_COOKIE[self::REMEMBER_COOKIE]);
        }
        if ($id === null) {
            return;
        }

        $user = UserRepo::find((int) $id);
        // A ban or freeze issued while the player is logged in takes effect on the next request.
        if ($user === null || self::blockReason($user) !== null) {
            self::logout();
            return;
        }
        // Ended from another device (Налаштування → Активні сесії): signed out here too.
        if (!Sessions::check((int) $user['id'], $request)) {
            self::logout();
            return;
        }
        self::$user = $user;
        UserRepo::touchSeen((int) $user['id']);
    }

    public static function check(): bool
    {
        return self::$user !== null;
    }

    public static function user(): ?array
    {
        return self::$user;
    }

    public static function id(): ?int
    {
        return self::$user ? (int) self::$user['id'] : null;
    }

    public static function isStaff(): bool
    {
        $type = (int) (self::$user['usertype'] ?? 0);
        return $type === UserRepo::ROLE_ADMIN || $type === UserRepo::ROLE_MODERATOR;
    }

    /**
     * Checks login + password. Never says which of the two was wrong.
     * @return array{status: string, user?: array, until?: ?string}
     */
    public static function attempt(string $login, string $password, Request $request): array
    {
        $limiter = new RateLimiter(5, 15);
        $ip = $request->ip();
        if ($limiter->tooMany($ip)) {
            return ['status' => self::LOCKED];
        }

        $user = $login !== '' ? UserRepo::findByLogin($login) : null;
        if ($user === null || !self::passwordMatches($user, $password)) {
            if ($user === null) {
                password_verify($password, self::DUMMY_HASH);
            }
            $limiter->hit($ip);
            return ['status' => self::INVALID];
        }
        $limiter->clear($ip);

        $reason = self::blockReason($user);
        if ($reason !== null) {
            return ['status' => $reason, 'until' => $user['ban_until'] ?? null];
        }

        if ((int) $user['two_factor_method'] > 0) {
            return ['status' => self::NEEDS_2FA, 'user' => $user];
        }
        return ['status' => self::OK, 'user' => $user];
    }

    /**
     * For Google/Telegram sign-in: the provider proved who it is, but bans, freezes
     * and the account's own 2FA still apply.
     */
    public static function statusWithoutPassword(array $user): string
    {
        $reason = self::blockReason($user);
        if ($reason !== null) {
            return $reason;
        }
        return (int) $user['two_factor_method'] > 0 ? self::NEEDS_2FA : self::OK;
    }

    public static function login(array $user, bool $remember, Request $request): void
    {
        Session::regenerate();
        Sessions::startNew(); // a new sign-in = a new row in Активні сесії
        Session::put('uid', (int) $user['id']);
        if (!empty($user['lang'])) {
            Session::put('lang', $user['lang']);
        }
        self::$user = $user;
        if ((int) ($user['notify_on_new_login'] ?? 0) === 1 && !empty($user['email'])
            && !UserRepo::knownIp((int) $user['id'], $request->ip())) {
            Mailer::send(
                (string) $user['email'],
                t('mail.new_ip_subject'),
                View::render('mail/new_ip', ['username' => $user['username'], 'ip' => $request->ip(), 'agent' => $request->userAgent()], 'mail/layout')
            );
        }
        UserRepo::logLogin((int) $user['id'], $request->ip(), $request->userAgent());

        if ($remember) {
            self::issueRememberToken((int) $user['id'], $request);
        }
    }

    public static function logout(): void
    {
        if (isset($_COOKIE[self::REMEMBER_COOKIE])) {
            Db::get()->exec('DELETE FROM auth_tokens WHERE token = ?', [hash('sha256', (string) $_COOKIE[self::REMEMBER_COOKIE])]);
            self::setCookie('', time() - 3600);
        }
        self::$user = null;
        Session::destroy();
    }

    public static function hashPassword(string $plain): string
    {
        // user.password is varchar(60): bcrypt only.
        return password_hash($plain, PASSWORD_BCRYPT);
    }

    /** @return string|null one of BANNED / FROZEN, or null when the account may log in */
    private static function blockReason(array $user): ?string
    {
        if ((int) $user['usertype'] === UserRepo::ROLE_FROZEN) {
            return self::FROZEN;
        }
        if ((int) ($user['ban'] ?? 0) === 1) {
            $until = $user['ban_until'] ?? null;
            if ($until === null || strtotime((string) $until) > time()) {
                return self::BANNED;
            }
        }
        return null;
    }

    private static function passwordMatches(array $user, string $password): bool
    {
        $stored = (string) ($user['password'] ?? '');
        if ($stored === '' || $password === '') {
            return false; // Google/Telegram-only accounts have no password
        }

        if (str_starts_with($stored, '$2y$')) {
            if (!password_verify($password, $stored)) {
                return false;
            }
            if (password_needs_rehash($stored, PASSWORD_BCRYPT)) {
                UserRepo::updatePassword((int) $user['id'], self::hashPassword($password));
            }
            return true;
        }

        // Some very old accounts still hold a plain-text password: accept once, then store a hash.
        if (hash_equals($stored, $password)) {
            UserRepo::updatePassword((int) $user['id'], self::hashPassword($password));
            return true;
        }
        return false;
    }

    private static function issueRememberToken(int $userId, Request $request): void
    {
        $token = bin2hex(random_bytes(32));
        // Only the hash is stored: a leaked auth_tokens table cannot be used to log in.
        Db::get()->exec(
            'INSERT INTO auth_tokens (user_id, token, user_agent, ip_address, expires_at) VALUES (?, ?, ?, ?, ?)',
            [$userId, hash('sha256', $token), $request->userAgent(), $request->ip(), date('Y-m-d H:i:s', time() + 86400 * self::REMEMBER_DAYS)]
        );
        Sessions::rememberToken(hash('sha256', $token));
        self::setCookie($token, time() + 86400 * self::REMEMBER_DAYS);
    }

    private static function loginFromCookie(Request $request, string $token): ?int
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            self::setCookie('', time() - 3600);
            return null;
        }
        $db = Db::get();
        $hash = hash('sha256', $token);
        $userId = $db->value('SELECT user_id FROM auth_tokens WHERE token = ? AND expires_at > NOW() LIMIT 1', [$hash]);
        if ($userId === null) {
            self::setCookie('', time() - 3600);
            return null;
        }

        // One-time use: replace the token on every cookie login (its old session row goes with it).
        $db->exec('DELETE FROM auth_tokens WHERE token = ?', [$hash]);
        Sessions::forgetRemember($hash);
        $user = UserRepo::find((int) $userId);
        if ($user === null || self::blockReason($user) !== null) {
            self::setCookie('', time() - 3600);
            return null;
        }
        self::login($user, true, $request);
        return (int) $userId;
    }

    private static function setCookie(string $value, int $expires): void
    {
        setcookie(self::REMEMBER_COOKIE, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => Request::current()?->isSecure() ?? false,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
