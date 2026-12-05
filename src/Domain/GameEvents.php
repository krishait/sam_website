<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Config;
use Sam\Core\Db;

/**
 * Live data from the game, forwarded by hestia (SDK hestia_v2 -push-url) between the hourly role exports.
 *
 *  - {"k":"role", "cluster", "t", "opt", "account", "roleid", "name", "level", "prof", "gender"}
 *      opt 2 = the character entered the game (login), opt 0 = level up. Updates the character's level and, on a
 *      login, LastLoginTime; a character the site does not know yet (created after the last export) is added.
 *  - {"k":"cash", "cluster", "t", "account", "total", "vip"}
 *      total topazes ever recharged on that server + VIP level (game_account_vip, sql_game_events.sql).
 *
 * The export stays the source of truth: it overwrites these values every hour, removes deleted characters and
 * fills everything hestia never sees (fight power, guilds). Events for servers not in config 'servers' are ignored.
 */
final class GameEvents
{
    private const MAX_EVENTS = 5000;

    /** @return array{received: int, roles: int, logins: int, cash: int, skipped: int} */
    public static function ingest(array $events): array
    {
        if (count($events) > self::MAX_EVENTS) {
            throw new RuntimeException('too many events');
        }
        $servers = (array) Config::get('servers', []);
        $db = Db::get();
        $hasProf = self::hasColumn('characters', 'Profession');
        $hasVip = self::hasTable('game_account_vip');
        $stats = ['received' => count($events), 'roles' => 0, 'logins' => 0, 'cash' => 0, 'skipped' => 0];
        $roles = [];
        $cash = [];
        $logins = [];
        $now = time();
        foreach ($events as $e) {
            if (!is_array($e)) {
                $stats['skipped']++;
                continue;
            }
            $cluster = (int) ($e['cluster'] ?? 0);
            $account = trim((string) ($e['account'] ?? ''));
            $t = (int) ($e['t'] ?? 0);
            if ($t <= 0 || $t > $now + 300) {
                $t = $now;
            }
            if (!isset($servers[$cluster]) || !preg_match('/^[\w\-]{1,64}$/', $account)) {
                $stats['skipped']++;
                continue;
            }
            if (($e['k'] ?? '') === 'role') {
                $id = (string) ($e['roleid'] ?? '');
                if (!preg_match('/^\d{1,20}$/', $id) || $id === '0') {
                    $stats['skipped']++;
                    continue;
                }
                $login = (int) ($e['opt'] ?? -1) === 2;
                $key = $cluster . ':' . $id;
                $prev = $roles[$key] ?? null;
                // Several events of one character in a batch: the newest level, the newest login.
                $roles[$key] = [
                    'id' => $id, 'cluster' => $cluster, 'account' => $account,
                    'name' => RoleImport::name((string) ($e['name'] ?? '')),
                    'level' => max(0, min(1000, (int) ($e['level'] ?? 0))),
                    'prof' => max(0, min(255, (int) ($e['prof'] ?? 0))),
                    'gender' => (int) ($e['gender'] ?? 0) === 1 ? '1' : '0',
                    'login' => $login ? $t : ($prev['login'] ?? null),
                ];
                if ($login) {
                    $logins[$account] = max($logins[$account] ?? 0, $t);
                    $stats['logins']++;
                }
            } elseif (($e['k'] ?? '') === 'cash') {
                $cash[$cluster . ':' . $account] = [$cluster, $account, max(0, (int) ($e['total'] ?? 0)), max(0, min(1000, (int) ($e['vip'] ?? 0))), $t];
            } else {
                $stats['skipped']++;
            }
        }

        if ($logins) {
            try {
                Comeback::record($logins); // before the characters update: a return is measured from the previous login
            } catch (\Throwable $e) {
                error_log('game events comeback: ' . $e->getMessage());
            }
        }
        $before = self::levelsBefore($db, $roles); // for the level bonuses: the rise over what the site knew
        foreach (array_chunk(array_values($roles), 200) as $chunk) {
            $stats['roles'] += self::upsertRoles($db, $chunk, $servers, $hasProf);
            $byCluster = [];
            foreach ($chunk as $r) {
                $byCluster[$r['cluster']][] = $r;
            }
            foreach ($byCluster as $cl => $rs) {
                try {
                    Snapshots::live((int) $cl, $rs); // quests on game logins and levels count at once
                } catch (\Throwable $e) {
                    error_log('game events snapshots: ' . $e->getMessage());
                }
            }
        }
        try {
            self::autoMain($roles);
        } catch (\Throwable $e) {
            error_log('game events main character: ' . $e->getMessage());
        }
        try {
            GameProgress::handle($roles, $before, $now); // battle pass XP for playing, «Шлях героя»
        } catch (\Throwable $e) {
            error_log('game events progress: ' . $e->getMessage());
        }
        if ($cash && $hasVip) {
            foreach (array_chunk(array_values($cash), 200) as $chunk) {
                $db->exec(
                    'INSERT INTO game_account_vip (cluster_id, account_id, total_cash, vip_level, updated_at) VALUES '
                    . implode(',', array_fill(0, count($chunk), '(?, ?, ?, ?, ?)'))
                    . ' ON DUPLICATE KEY UPDATE total_cash = IF(VALUES(updated_at) >= updated_at, VALUES(total_cash), total_cash),
                        vip_level = IF(VALUES(updated_at) >= updated_at, VALUES(vip_level), vip_level), updated_at = GREATEST(updated_at, VALUES(updated_at))',
                    array_merge(...$chunk)
                );
                $stats['cash'] += count($chunk);
            }
        }
        self::recordPush($stats);
        return $stats;
    }

    private static function pushFile(): string
    {
        return BASE_PATH . '/storage/cache/hestia_push.json';
    }

    /** Last batch time and today's totals (storage/cache/hestia_push.json) for the admin: is hestia still sending? */
    private static function recordPush(array $stats): void
    {
        try {
            $fh = @fopen(self::pushFile(), 'c+');
            if ($fh === false || !flock($fh, LOCK_EX)) {
                return;
            }
            $old = json_decode((string) stream_get_contents($fh), true);
            $day = date('Y-m-d');
            $today = is_array($old) && ($old['day'] ?? '') === $day ? (array) $old['today'] : [];
            foreach (['received', 'roles', 'logins', 'cash'] as $k) {
                $today[$k] = (int) ($today[$k] ?? 0) + (int) $stats[$k];
            }
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, (string) json_encode(['at' => time(), 'day' => $day, 'last' => $stats, 'today' => $today, 'batches' => (int) ($old['batches'] ?? 0) + 1]));
            flock($fh, LOCK_UN);
            fclose($fh);
        } catch (\Throwable $e) {
            // the stats are only for the admin: never fail the push for them
        }
    }

    /** @return ?array{at: int, day: string, last: array, today: array, batches: int} null: nothing received yet */
    public static function lastPush(): ?array
    {
        $j = is_file(self::pushFile()) ? json_decode((string) @file_get_contents(self::pushFile()), true) : null;
        if (!is_array($j) || !isset($j['at'])) {
            return null;
        }
        if (($j['day'] ?? '') !== date('Y-m-d')) {
            $j['today'] = [];
        }
        return $j;
    }

    /** Total recharged topazes and VIP level per server for one site account (user.userId). @return list<array{cluster_id: int, total_cash: int, vip_level: int, updated_at: int}> */
    public static function vipFor(string $accountId): array
    {
        if ($accountId === '' || !self::hasTable('game_account_vip')) {
            return [];
        }
        return array_map(static fn ($r) => array_map('intval', $r), Db::get()->all(
            'SELECT cluster_id, total_cash, vip_level, updated_at FROM game_account_vip WHERE account_id = ? ORDER BY cluster_id',
            [$accountId]
        ));
    }

    /** Levels the site had before this batch: "<cluster>:<id>" => level (characters it never saw are missing). */
    private static function levelsBefore(Db $db, array $roles): array
    {
        $out = [];
        foreach (array_chunk(array_values($roles), 300) as $chunk) {
            $where = implode(' OR ', array_fill(0, count($chunk), '(ServerClusterId = ? AND CharacterId = ?)'));
            $params = [];
            foreach ($chunk as $r) {
                array_push($params, (string) $r['cluster'], $r['id']);
            }
            foreach ($db->all("SELECT ServerClusterId, CharacterId, GREATEST(CAST(HostPlayerLevel AS UNSIGNED), CAST(Level AS UNSIGNED)) AS lvl FROM characters WHERE $where", $params) as $c) {
                $out[(int) $c['ServerClusterId'] . ':' . $c['CharacterId']] = (int) $c['lvl'];
            }
        }
        return $out;
    }

    /**
     * A site account without a main character gets the character it just entered the game with (the newest login of
     * the batch): rewards then go to it by mail instead of waiting in «Не доставлені». Never replaces a choice.
     */
    private static function autoMain(array $roles): void
    {
        $newest = [];
        foreach ($roles as $r) {
            if ($r['login'] !== null && ($newest[$r['account']]['login'] ?? 0) < $r['login']) {
                $newest[$r['account']] = $r;
            }
        }
        if ($newest === [] || !\Sam\Repo\MainCharacter::ready()) {
            return;
        }
        $in = implode(',', array_fill(0, count($newest), '?'));
        $users = Db::get()->all(
            "SELECT u.id, u.userId FROM user u LEFT JOIN user_prefs p ON p.user_id = u.id
              WHERE u.userId IN ($in) AND (p.main_char IS NULL OR p.main_char = '')",
            array_map('strval', array_keys($newest))
        );
        foreach ($users as $u) {
            $r = $newest[(string) $u['userId']] ?? null;
            $c = $r !== null ? \Sam\Repo\MainCharacter::set($u, $r['cluster'] . ':' . $r['id']) : null;
            if ($c !== null) {
                Notifications::notify((int) $u['id'], 'info', 'mainchar.auto_set',
                    ['name' => char_name($c), 'server' => (string) ($c['ServerName'] ?: '#' . $c['ServerClusterId'])], '/cabinet/characters');
            }
        }
    }

    private static function upsertRoles(Db $db, array $rows, array $servers, bool $hasProf): int
    {
        $cols = 'CharacterId, ServerClusterId, HostPlayerName, CharacterName, HostPlayerLevel, Level, HostPlayerFightPower, CharacterBattleVallue,
            Gender, LastLoginTime, AccountID, ServerName' . ($hasProf ? ', Profession' : '');
        $n = $hasProf ? 13 : 12;
        $params = [];
        foreach ($rows as $r) {
            $row = [$r['id'], (string) $r['cluster'], $r['name'], $r['name'], (string) $r['level'], (string) $r['level'], '0', '0',
                $r['gender'], $r['login'] !== null ? (string) $r['login'] : null, $r['account'], (string) $servers[$r['cluster']]];
            if ($hasProf) {
                $row[] = $r['prof'];
            }
            array_push($params, ...$row);
        }
        // Fight power, gender, account and server of a known character stay as the export wrote them; a level never
        // goes down (an older event after a newer export), a login only moves LastLoginTime forward.
        $update = 'HostPlayerName = IF(VALUES(HostPlayerName) = \'\', HostPlayerName, VALUES(HostPlayerName)),
            CharacterName = IF(VALUES(HostPlayerName) = \'\', CharacterName, VALUES(HostPlayerName)),
            HostPlayerLevel = GREATEST(CAST(HostPlayerLevel AS UNSIGNED), CAST(VALUES(HostPlayerLevel) AS UNSIGNED)),
            Level = GREATEST(CAST(Level AS UNSIGNED), CAST(VALUES(Level) AS UNSIGNED)),
            LastLoginTime = IF(VALUES(LastLoginTime) IS NOT NULL AND (LastLoginTime IS NULL OR LastLoginTime NOT REGEXP \'^[0-9]{9,10}$\'
                OR CAST(VALUES(LastLoginTime) AS UNSIGNED) > CAST(LastLoginTime AS UNSIGNED)), VALUES(LastLoginTime), LastLoginTime)';
        $place = '(' . implode(',', array_fill(0, $n, '?')) . ')';
        $db->exec("INSERT INTO characters ($cols) VALUES " . implode(',', array_fill(0, count($rows), $place)) . " ON DUPLICATE KEY UPDATE $update", $params);
        return count($rows);
    }

    private static function hasColumn(string $table, string $name): bool
    {
        return Db::get()->value(
            'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $name]
        ) !== null;
    }

    private static function hasTable(string $name): bool
    {
        static $cache = [];
        return $cache[$name] ??= Db::get()->value(
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$name]
        ) !== null;
    }
}
