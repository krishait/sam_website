<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Config;
use Sam\Core\Db;

/**
 * The account's main character (Кабінет → Головний персонаж): one choice for the whole site. Every «to which character»
 * list (shop «Купити на», inventory send, VIP gifts, promo codes, guild rewards, mentorship, elections) starts on it,
 * and choosing it also makes its server the bonus server (user.bonus_svr: which B-Coins the top bar, the cases and the
 * shop use first). Table user_prefs (sql_user_prefs.sql); without it the lists simply start on their first entry.
 */
final class MainCharacter
{
    private static array $cache = [];

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_prefs'"
        ) !== null;
    }

    /** The main character's ref ("<server>:<CharacterId>", CharacterRepo::ref) or null. */
    public static function get(int $userId): ?string
    {
        if ($userId < 1) {
            return null;
        }
        if (!array_key_exists($userId, self::$cache)) {
            self::$cache[$userId] = self::ready()
                ? (($v = Db::get()->value('SELECT main_char FROM user_prefs WHERE user_id = ?', [$userId])) !== null && $v !== '' ? (string) $v : null)
                : null;
        }
        return self::$cache[$userId];
    }

    /** Sets it (and the bonus server to its server). Returns the character, or null when it is not the account's. */
    public static function set(array $user, string $ref): ?array
    {
        $c = CharacterRepo::ownedBy((string) $user['userId'], $ref);
        if ($c === null || !self::ready()) {
            return null;
        }
        $userId = (int) $user['id'];
        $value = CharacterRepo::ref($c);
        $db = Db::get();
        $db->exec('INSERT INTO user_prefs (user_id, main_char) VALUES (?, ?) ON DUPLICATE KEY UPDATE main_char = VALUES(main_char)', [$userId, $value]);
        $server = (int) $c['ServerClusterId'];
        if ($server >= 1 && $server <= 5 && array_key_exists($server, (array) Config::get('servers', []))) {
            $db->exec('UPDATE user SET bonus_svr = ? WHERE id = ?', [$server, $userId]);
        }
        self::$cache[$userId] = $value;
        return $c;
    }

    /** ' selected' for the option of the signed-in player's main character (for <option> tags). */
    public static function selected(array $c): string
    {
        $main = self::get((int) \Sam\Auth\Auth::id());
        return $main !== null && $main === CharacterRepo::ref($c) ? ' selected' : '';
    }
}
