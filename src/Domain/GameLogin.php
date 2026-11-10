<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Auth\Auth;
use Sam\Core\Db;
use Sam\Core\Request;
use Sam\Repo\UserRepo;
use Sam\Security\RateLimiter;

/**
 * Google sign-in for the game client, done in the browser through the site's own Google OAuth.
 *
 *  1. game: POST /api/game/login/start      -> {req, secret, code, url}
 *  2. game opens url (/game/login/{req}) in the browser; the page shows the same short code as the game
 *     and a "Sign in with Google" button; after Google the request is approved for that site account;
 *  3. game: POST /api/game/login/poll {req, secret} every 2 s -> {status: pending|ok|error}
 *     'ok' carries uid + token exactly like samapi/Login.php (row in auth_tokens), so the game
 *     server accepts it the same way as a password login.
 *
 * The secret never leaves the game, so someone who sees the browser link cannot pick up the token.
 * The code on the page lets the player check that the link really came from their own game.
 */
final class GameLogin
{
    public const TTL = 600;
    private const TOKEN_DAYS = 30;
    private const CODE_CHARS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /** @return array{req: string, secret: string, code: string, url: string} */
    public static function start(Request $request): array
    {
        $limiter = new RateLimiter(20, 15);
        $key = 'game_login:' . $request->ip();
        if ($limiter->tooMany($key)) {
            throw new \RuntimeException('too_many');
        }
        $limiter->hit($key);

        $id = bin2hex(random_bytes(16));
        $secret = bin2hex(random_bytes(24));
        $code = '';
        for ($i = 0; $i < 4; $i++) {
            $code .= self::CODE_CHARS[random_int(0, strlen(self::CODE_CHARS) - 1)];
        }
        $db = Db::get();
        $db->exec('DELETE FROM game_login WHERE created_at < NOW() - INTERVAL 1 DAY');
        $db->exec(
            "INSERT INTO game_login (id, secret_hash, code, status, ip_address, created_at) VALUES (?, ?, ?, 'pending', ?, NOW())",
            [$id, hash('sha256', $secret), $code, substr($request->ip(), 0, 45)]
        );
        return ['req' => $id, 'secret' => $secret, 'code' => $code, 'url' => url('/game/login/' . $id)];
    }

    /** A request that can still be approved, or null. */
    public static function findPending(string $id): ?array
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $id)) {
            return null;
        }
        return Db::get()->one(
            "SELECT * FROM game_login WHERE id = ? AND status = 'pending' AND created_at > NOW() - INTERVAL ? SECOND",
            [$id, self::TTL]
        );
    }

    public static function approve(string $id, int $userId): bool
    {
        return Db::get()->exec(
            "UPDATE game_login SET status = 'approved', user_id = ? WHERE id = ? AND status = 'pending' AND created_at > NOW() - INTERVAL ? SECOND",
            [$userId, $id, self::TTL]
        ) === 1;
    }

    public static function deny(string $id, string $error): void
    {
        Db::get()->exec(
            "UPDATE game_login SET status = 'denied', error = ? WHERE id = ? AND status = 'pending'",
            [substr($error, 0, 32), $id]
        );
    }

    /** @return array{status: string, error?: string, uid?: string, token?: string, username?: string} */
    public static function poll(string $id, string $secret, Request $request): array
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $id) || $secret === '') {
            return ['status' => 'error', 'error' => 'not_found'];
        }
        $db = Db::get();
        $row = $db->one('SELECT *, created_at > NOW() - INTERVAL ? SECOND AS fresh FROM game_login WHERE id = ?', [self::TTL, $id]);
        if ($row === null || !hash_equals((string) $row['secret_hash'], hash('sha256', $secret))) {
            return ['status' => 'error', 'error' => 'not_found'];
        }
        if ($row['status'] === 'denied') {
            return ['status' => 'error', 'error' => (string) ($row['error'] ?: 'failed')];
        }
        if ($row['status'] === 'done') {
            return ['status' => 'error', 'error' => 'used'];
        }
        if (!(int) $row['fresh']) {
            return ['status' => 'error', 'error' => 'expired'];
        }
        if ($row['status'] !== 'approved') {
            return ['status' => 'pending'];
        }
        // Only one poll can turn an approved request into a token.
        if ($db->exec("UPDATE game_login SET status = 'done' WHERE id = ? AND status = 'approved'", [$id]) !== 1) {
            return ['status' => 'error', 'error' => 'used'];
        }
        $user = UserRepo::find((int) $row['user_id']);
        if ($user === null) {
            return ['status' => 'error', 'error' => 'blocked'];
        }
        $state = Auth::statusWithoutPassword($user);
        if ($state !== Auth::OK && $state !== Auth::NEEDS_2FA) {
            return ['status' => 'error', 'error' => 'blocked'];
        }
        if ((int) ($user['ban'] ?? 0) === 1) { // same check as samapi/Login.php
            return ['status' => 'error', 'error' => 'blocked'];
        }

        // Same token row as samapi/Login.php writes for a password login; signed for the game server (GameToken).
        $expires = time() + 86400 * self::TOKEN_DAYS;
        $token = GameToken::make((string) $user['userId'], $expires);
        $agent = mb_substr($request->userAgent(), 0, 255);
        $db->exec(
            'INSERT INTO auth_tokens (user_id, token, expires_at, user_agent, ip_address) VALUES (?, ?, ?, ?, ?)',
            [(int) $user['id'], $token, date('Y-m-d H:i:s', $expires), $agent, $request->ip()]
        );
        UserRepo::logLogin((int) $user['id'], $request->ip(), 'game/google ' . $agent);
        return [
            'status' => 'ok',
            'uid' => (string) $user['userId'],
            'token' => $token,
            'username' => (string) $user['username'],
            'name' => (string) ($user['realName'] ?? ''),
        ];
    }
}
