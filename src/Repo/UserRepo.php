<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Db;

/** Works on the existing `user` table without changing its structure. */
final class UserRepo
{
    public const ROLE_PLAYER = 1;
    public const ROLE_ADMIN = 2;
    public const ROLE_FROZEN = 3;
    public const ROLE_MODERATOR = 4;

    private const COLUMNS = 'id, userId, username, password, email, verified, ban, ban_until, chatban, chatban_until, usertype,
        trn_date, realName, photo, lang, premium, premium_until, bonus_svr, two_factor_method,
        two_factor_code, two_factor_expiry, two_factor_secret, regist_token_expiry, notify_on_new_login, google_id, telegram_id';

    public static function find(int $id): ?array
    {
        return Db::get()->one('SELECT ' . self::COLUMNS . ' FROM user WHERE id = ?', [$id]);
    }

    /** Login works with username or e-mail. */
    public static function findByLogin(string $login): ?array
    {
        $column = str_contains($login, '@') ? 'email' : 'username';
        return Db::get()->one('SELECT ' . self::COLUMNS . " FROM user WHERE $column = ? LIMIT 1", [$login]);
    }

    public static function usernameTaken(string $username): bool
    {
        return Db::get()->value('SELECT 1 FROM user WHERE username = ? LIMIT 1', [$username]) !== null;
    }

    public static function emailTaken(string $email): bool
    {
        return Db::get()->value('SELECT 1 FROM user WHERE email = ? LIMIT 1', [$email]) !== null;
    }

    public static function create(string $username, string $email, string $hash, string $lang, bool $verified, ?string $token): int
    {
        $db = Db::get();
        $db->exec(
            'INSERT INTO user (userId, username, password, email, regist_token, regist_token_expiry, lang, trn_date, usertype, verified)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?)',
            [
                self::newUserId(),
                $username,
                $hash,
                $email,
                $token,
                $token ? date('Y-m-d H:i:s', time() + 86400) : null,
                $lang,
                self::ROLE_PLAYER,
                $verified ? 1 : 0,
            ]
        );
        return $db->lastId();
    }

    public static function updatePassword(int $id, string $hash): void
    {
        Db::get()->exec('UPDATE user SET password = ? WHERE id = ?', [$hash, $id]);
    }

    public static function setLang(int $id, string $lang): void
    {
        Db::get()->exec('UPDATE user SET lang = ? WHERE id = ?', [$lang, $id]);
    }

    public static function setVerifyToken(int $id, string $token): void
    {
        Db::get()->exec(
            'UPDATE user SET regist_token = ?, regist_token_expiry = ? WHERE id = ?',
            [$token, date('Y-m-d H:i:s', time() + 86400), $id]
        );
    }

    /** Same rules as the old verify.php, so links from both sites keep working. */
    public static function verifyByToken(string $token): bool
    {
        return Db::get()->exec(
            'UPDATE user SET verified = 1, regist_token = NULL, regist_token_expiry = NULL
              WHERE regist_token = ? AND regist_token_expiry > NOW() AND verified = 0',
            [$token]
        ) === 1;
    }

    public static function setTwoFactorCode(int $id, string $code, int $ttlSeconds): void
    {
        Db::get()->exec(
            'UPDATE user SET two_factor_code = ?, two_factor_expiry = ? WHERE id = ?',
            [$code, date('Y-m-d H:i:s', time() + $ttlSeconds), $id]
        );
    }

    public static function clearTwoFactorCode(int $id): void
    {
        Db::get()->exec('UPDATE user SET two_factor_code = NULL, two_factor_expiry = NULL WHERE id = ?', [$id]);
    }

    public static function logLogin(int $id, string $ip, string $agent): void
    {
        Db::get()->exec(
            'INSERT INTO login_history (user_id, ip_address, user_agent, login_time) VALUES (?, ?, ?, NOW())',
            [$id, $ip, $agent]
        );
    }

    public static function knownIp(int $id, string $ip): bool
    {
        return Db::get()->value('SELECT 1 FROM login_history WHERE user_id = ? AND ip_address = ? LIMIT 1', [$id, $ip]) !== null;
    }

    /** @return list<array<string, mixed>> */
    public static function recentLogins(int $id, int $limit = 5): array
    {
        return Db::get()->all(
            'SELECT ip_address, user_agent, login_time FROM login_history WHERE user_id = ? ORDER BY login_time DESC LIMIT ?',
            [$id, $limit]
        );
    }

    /** Same format as the old site (uniqid) - the game links characters by this value. */
    private static function newUserId(): string
    {
        $db = Db::get();
        do {
            $id = uniqid();
        } while ($db->value('SELECT 1 FROM user WHERE userId = ? LIMIT 1', [$id]) !== null);
        return $id;
    }
}
