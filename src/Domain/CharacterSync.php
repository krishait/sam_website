<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Game\Iweb;
use Sam\Security\RateLimiter;

/**
 * Keeps the site's `characters` table in step with the game: the client no longer posts character data,
 * so the site asks the game servers (IWEB GetAccCharList / GetChar, read-only) itself.
 * A game account is user.userId (= characters.AccountID).
 */
final class CharacterSync
{
    /** How often one account may be refreshed from the cabinet (minutes). */
    private const THROTTLE_MINUTES = 10;

    /** @return array<int, string> clusterId => server name, for servers the site can talk to */
    public static function servers(): array
    {
        $names = (array) Config::get('servers', []);
        $out = [];
        foreach (array_keys((array) Config::get('iweb', [])) as $id) {
            $out[(int) $id] = (string) ($names[$id] ?? ('#' . $id));
        }
        return $out;
    }

    /**
     * Refreshes every character of the account on every server. Characters the game no longer lists are removed
     * from the site, but only for servers that answered.
     * @return array{servers: int, failed: list<string>, added: int, updated: int, removed: int}
     */
    public static function syncAccount(array $user): array
    {
        $account = (string) ($user['userId'] ?? '');
        $res = ['servers' => 0, 'failed' => [], 'added' => 0, 'updated' => 0, 'removed' => 0];
        if (!preg_match('/^[\w\-]{1,64}$/', $account)) {
            return $res;
        }
        foreach (self::servers() as $cluster => $name) {
            $list = Iweb::accountCharacters($cluster, $account);
            if ($list === null) {
                $res['failed'][] = $name; // not reachable, or no characters there
                continue;
            }
            $res['servers']++;
            $seen = [];
            foreach ($list as $c) {
                $seen[] = $c['id'];
                $info = Iweb::character($cluster, $c['id']);
                if ($info !== null && (($info['isdel'] ?? '') === '是' || (string) $info['accountid'] !== $account)) {
                    continue; // deleted in the game, or (never expected) another account
                }
                $res[self::store($cluster, $name, $account, $c['id'], $c['name'], $c['level'], $info)]++;
            }
            $in = $seen ? ' AND CharacterId NOT IN (' . implode(',', array_fill(0, count($seen), '?')) . ')' : '';
            $res['removed'] += Db::get()->exec(
                "DELETE FROM characters WHERE AccountID = ? AND ServerClusterId = ?$in",
                [$account, (string) $cluster, ...$seen]
            );
        }
        return $res;
    }

    /** Cabinet: refresh at most once per THROTTLE_MINUTES per account (also when the page is just opened). */
    public static function syncIfDue(array $user, bool $force = false): ?array
    {
        $limiter = new RateLimiter(1, self::THROTTLE_MINUTES);
        $key = 'csync:' . (int) $user['id'];
        if ($limiter->tooMany($key)) {
            return null;
        }
        $limiter->hit($key);
        return self::syncAccount($user);
    }

    /**
     * Manual add by character id on one server: only when the game says the character belongs to this account.
     * @return string the character name
     */
    public static function addById(array $user, int $cluster, string $charId): string
    {
        $servers = self::servers();
        if (!isset($servers[$cluster]) || !preg_match('/^\d{1,20}$/', $charId)) {
            throw new AccountException('char_bad');
        }
        $limiter = new RateLimiter(10, 10);
        $key = 'cadd:' . (int) $user['id'];
        if ($limiter->tooMany($key)) {
            throw new AccountException('char_too_many');
        }
        $limiter->hit($key);
        $info = Iweb::character($cluster, $charId);
        if ($info === null) {
            throw new AccountException('char_not_found');
        }
        if ((string) $info['accountid'] !== (string) $user['userId']) {
            throw new AccountException('char_not_yours');
        }
        if (($info['isdel'] ?? '') === '是') {
            throw new AccountException('char_deleted');
        }
        self::store($cluster, $servers[$cluster], (string) $user['userId'], $charId, (string) ($info['name'] ?? ''), (int) ($info['level'] ?? 0), $info);
        return (string) ($info['name'] ?? $charId);
    }

    /** Manual remove: only unlinks the character from the site. */
    public static function remove(array $user, int $cluster, string $charId): bool
    {
        return Db::get()->exec(
            'DELETE FROM characters WHERE AccountID = ? AND ServerClusterId = ? AND CharacterId = ?',
            [(string) $user['userId'], (string) $cluster, $charId]
        ) > 0;
    }

    /** Cron: accounts that signed in to the site in the last $days days, oldest refresh first is not tracked: random order. */
    public static function syncActive(int $days = 14, int $limit = 300): array
    {
        $users = Db::get()->all(
            'SELECT u.id, u.userId FROM user u
              WHERE u.userId IS NOT NULL AND u.userId <> \'\' AND EXISTS (SELECT 1 FROM login_history l WHERE l.user_id = u.id AND l.login_time > NOW() - INTERVAL ? DAY)
              ORDER BY RAND() LIMIT ' . $limit,
            [$days]
        );
        $total = ['accounts' => 0, 'added' => 0, 'updated' => 0, 'removed' => 0, 'failed' => 0];
        foreach ($users as $u) {
            $r = self::syncAccount($u);
            $total['accounts']++;
            $total['added'] += $r['added'];
            $total['updated'] += $r['updated'];
            $total['removed'] += $r['removed'];
            $total['failed'] += count($r['failed']);
        }
        return $total;
    }

    /**
     * Names the role export left empty (it cannot convert some "fancy" Unicode names), asked from the game one by one
     * (IWEB GetChar, read-only, UTF-8). A few per run: the next runs continue. Returns how many were filled.
     */
    public static function fillMissingNames(int $limit = 60): int
    {
        $clusters = array_map('strval', array_keys(self::servers()));
        if ($clusters === []) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($clusters), '?'));
        $filled = 0;
        foreach (Db::get()->all(
            "SELECT CharacterId, ServerClusterId FROM characters
              WHERE (HostPlayerName IS NULL OR HostPlayerName = '') AND ServerClusterId IN ($in) AND CharacterId REGEXP '^[0-9]+$'
              ORDER BY RAND() LIMIT " . $limit,
            $clusters
        ) as $c) {
            $info = Iweb::character((int) $c['ServerClusterId'], (string) $c['CharacterId']);
            $name = $info === null ? '' : RoleImport::name((string) ($info['name'] ?? ''));
            if ($name !== '') {
                Db::get()->exec(
                    "UPDATE characters SET HostPlayerName = ?, CharacterName = ? WHERE CharacterId = ? AND ServerClusterId = ? AND (HostPlayerName IS NULL OR HostPlayerName = '')",
                    [$name, $name, (string) $c['CharacterId'], (string) $c['ServerClusterId']]
                );
                $filled++;
            }
        }
        return $filled;
    }

    /** @return 'added'|'updated' */
    private static function store(int $cluster, string $serverName, string $account, string $charId, string $name, int $level, ?array $info): string
    {
        $exists = Db::get()->value('SELECT 1 FROM characters WHERE CharacterId = ? AND ServerClusterId = ?', [$charId, (string) $cluster]) !== null;
        $last = isset($info['lastlogintime']) ? strtotime($info['lastlogintime']) : false;
        $gender = isset($info['sex']) ? ($info['sex'] === '女' ? '1' : '0') : null;
        $name = mb_substr($name, 0, 60);
        if ($exists) {
            Db::get()->exec(
                'UPDATE characters SET HostPlayerName = IF(? = \'\', HostPlayerName, ?), HostPlayerLevel = ?, Level = ?, AccountID = ?, ServerName = ?,
                        LastLoginTime = COALESCE(?, LastLoginTime), Gender = COALESCE(?, Gender)
                  WHERE CharacterId = ? AND ServerClusterId = ?',
                [$name, $name, (string) $level, (string) $level, $account, $serverName, $last ? (string) $last : null, $gender, $charId, (string) $cluster]
            );
            return 'updated';
        }
        Db::get()->exec(
            'INSERT INTO characters (CharacterId, ServerClusterId, HostPlayerName, CharacterName, HostPlayerLevel, Level, AccountID, ServerName, LastLoginTime, Gender, HostPlayerFightPower)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'0\')',
            [$charId, (string) $cluster, $name, $name, (string) $level, (string) $level, $account, $serverName, $last ? (string) $last : null, $gender ?? '0']
        );
        return 'added';
    }
}
