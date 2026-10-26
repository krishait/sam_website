<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Db;

/** `characters` is filled by the game; AccountID = user.userId. */
final class CharacterRepo
{
    /** @return list<array<string, mixed>> */
    public static function forAccount(string $accountId): array
    {
        if ($accountId === '') {
            return [];
        }
        // Profession (class 1-6) is an optional column filled by the role import (see RoleImport / DEPLOY.md).
        $prof = self::hasProfession() ? ', Profession' : ', NULL AS Profession';
        return Db::get()->all(
            "SELECT CharacterId, ServerClusterId, ServerName, HostPlayerName, CharacterName, HostPlayerLevel, Level,
                    HostPlayerFightPower, Gender, LastLoginTime, GameWorldInstInfoName$prof
               FROM characters
              WHERE AccountID = ?
              ORDER BY CAST(HostPlayerFightPower AS UNSIGNED) DESC",
            [$accountId]
        );
    }

    /**
     * Form value for one character: "<server>:<CharacterId>". The same CharacterId can exist on several servers
     * (the key of `characters` is CharacterId + ServerClusterId), so a bare id is not enough to pick one.
     */
    public static function ref(array $c): string
    {
        return (int) $c['ServerClusterId'] . ':' . (string) $c['CharacterId'];
    }

    /**
     * The account's character by a form value from ref() (or a bare CharacterId, accepted only when it is unique
     * among the account's characters). String comparison on purpose: "123abc" must never match character 123.
     */
    public static function ownedBy(string $accountId, string $ref): ?array
    {
        if ($accountId === '' || !preg_match('/^(?:(\d{1,5}):)?(\d{1,20})$/', trim($ref), $m)) {
            return null;
        }
        $sql = 'SELECT CharacterId, ServerClusterId, ServerName, HostPlayerName FROM characters WHERE CharacterId = ? AND AccountID = ?';
        $rows = $m[1] !== ''
            ? Db::get()->all($sql . ' AND ServerClusterId = ? LIMIT 1', [$m[2], $accountId, $m[1]])
            : Db::get()->all($sql . ' LIMIT 2', [$m[2], $accountId]);
        return count($rows) === 1 ? $rows[0] : null;
    }

    private static function hasProfession(): bool
    {
        static $has = null;
        return $has ??= Db::get()->value(
            "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'characters' AND COLUMN_NAME = 'Profession'"
        ) !== null;
    }

    /** LastLoginTime is a varchar written by the game: unix seconds, milliseconds or a date string. */
    public static function lastLogin(mixed $raw): ?int
    {
        $raw = trim((string) $raw);
        if ($raw === '' || $raw === '0') {
            return null;
        }
        if (ctype_digit($raw)) {
            $n = (int) $raw;
            return $n > 100000000000 ? intdiv($n, 1000) : $n;
        }
        $ts = strtotime($raw);
        return $ts === false ? null : $ts;
    }
}
