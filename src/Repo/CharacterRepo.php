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
        return Db::get()->all(
            'SELECT CharacterId, ServerClusterId, ServerName, HostPlayerName, CharacterName, HostPlayerLevel, Level,
                    HostPlayerFightPower, Gender, LastLoginTime, GameWorldInstInfoName
               FROM characters
              WHERE AccountID = ?
              ORDER BY CAST(HostPlayerFightPower AS UNSIGNED) DESC',
            [$accountId]
        );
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
