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
