<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Domain\AccountException;
use Sam\Game\Iweb;
use Sam\Security\RateLimiter;

/**
 * Admin → Game: the game servers' own ban lists, account bans (login, trade) and in-game announcements.
 * Every write goes to the audit log. Formats were checked on the Test server (see Iweb).
 */
final class GameAdmin
{
    /** Announcements per admin in 10 minutes (each server counts once). */
    private const ANNOUNCE_LIMIT = 10;

    /** Servers the site can talk to: cluster id => name. @return array<int, string> */
    public static function servers(): array
    {
        $out = [];
        foreach ((array) Config::get('servers', []) as $id => $name) {
            if (Iweb::server((int) $id) !== null) {
                $out[(int) $id] = (string) $name;
            }
        }
        return $out;
    }

    /** Servers where the account has characters (bans are per server). @return list<int> */
    private static function accountClusters(array $user): array
    {
        return array_values(array_unique(array_map(static fn ($c) => (int) $c['ServerClusterId'], GameBans::characters($user))));
    }

    /**
     * Account ban on every server with the account's characters. login: $hours (0 = forever); trade: until lifted.
     * @return list<array{name: string, server: int, status: string}>
     */
    public static function banAccount(array $user, string $kind, int $hours, string $reason): array
    {
        $seconds = $hours > 0 ? min(Iweb::BAN_MAX_SECONDS, $hours * 3600) : Iweb::BAN_MAX_SECONDS;
        $out = [];
        foreach (self::accountClusters($user) as $cluster) {
            $r = Iweb::banAccount($cluster, (string) $user['userId'], $kind, $seconds, $reason);
            $out[] = ['name' => (string) $user['username'], 'server' => $cluster, 'status' => $r['status']];
        }
        Audit::log('game_account_' . $kind . '_ban', $user, ['hours' => $kind === 'login' ? $hours : null, 'reason' => $reason, 'game' => $out]);
        return $out;
    }

    /** @return list<array{name: string, server: int, status: string}> */
    public static function unbanAccount(array $user, string $kind): array
    {
        $out = [];
        foreach (self::accountClusters($user) as $cluster) {
            $r = Iweb::unbanAccount($cluster, (string) $user['userId'], $kind);
            $out[] = ['name' => (string) $user['username'], 'server' => $cluster, 'status' => $r['status']];
        }
        Audit::log('game_account_' . $kind . '_unban', $user, ['game' => $out]);
        return $out;
    }

    /**
     * One page of a server's ban list with names from the site: characters for 'roles' (kind, time left and reason
     * asked per character, as the list itself does not tell them), site users for 'accounts'.
     * @return array{total: int, rows: list<array<string, mixed>>}|null null = server not reachable
     */
    public static function banList(int $cluster, string $what, int $page): ?array
    {
        $list = Iweb::banList($cluster, $what, $page);
        if ($list === null) {
            return null;
        }
        $ids = array_column($list['rows'], 'id');
        $names = [];
        if ($ids !== []) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            [$sql, $params] = $what === 'roles'
                ? ["SELECT c.CharacterId AS gid, c.HostPlayerName AS name, u.id AS uid, u.username FROM characters c LEFT JOIN user u ON u.userId = c.AccountID WHERE c.ServerClusterId = ? AND c.CharacterId IN ($in)", [(string) $cluster, ...$ids]]
                : ["SELECT userId AS gid, username AS name, id AS uid, username FROM user WHERE userId IN ($in)", $ids];
            foreach (Db::get()->all($sql, $params) as $r) {
                $names[(string) $r['gid']] = $r;
            }
        }
        $rows = [];
        foreach ($list['rows'] as $row) {
            $known = $names[$row['id']] ?? null;
            $out = ['id' => $row['id'], 'name' => $known['name'] ?? null, 'user_id' => isset($known['uid']) ? (int) $known['uid'] : null, 'username' => $known['username'] ?? null, 'bans' => []];
            if ($what === 'roles') {
                foreach (['login', 'talk'] as $kind) {
                    $s = Iweb::roleBan($cluster, $row['id'], $kind);
                    if ($s['active'] !== false) {
                        $out['bans'][] = ['kind' => $kind] + $s;
                    }
                }
            } else {
                foreach ($row['bans'] as $b) {
                    $trade = $b['seconds'] === Iweb::TRADE_BAN_TIME;
                    $left = $trade ? null : max(0, $b['since'] + $b['seconds'] - time());
                    $out['bans'][] = ['kind' => $trade ? 'trade' : 'login', 'active' => true, 'minutes_left' => $left === null ? null : intdiv($left, 60), 'reason' => '', 'since' => $b['since']];
                }
            }
            $rows[] = $out;
        }
        return ['total' => $list['total'], 'rows' => $rows];
    }

    /**
     * In-game announcement on one server or all ($cluster 0). Once, or repeated every $interval seconds $count times.
     * @return list<array{server: int, status: string}>
     */
    public static function announce(int $cluster, string $text, bool $loop, int $interval, int $count): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if ($text === '' || mb_strlen($text) > 200) {
            throw new AccountException('game_announce_text');
        }
        if ($loop && ($interval < 30 || $interval > 86400 || $count < 2 || $count > 500)) {
            throw new AccountException('game_announce_loop');
        }
        $clusters = $cluster === 0 ? array_keys(self::servers()) : (isset(self::servers()[$cluster]) ? [$cluster] : []);
        if ($clusters === []) {
            throw new AccountException('game_announce_server');
        }
        $limiter = new RateLimiter(self::ANNOUNCE_LIMIT, 10);
        $key = 'game_announce:' . (int) Auth::id();
        if ($limiter->tooMany($key)) {
            throw new AccountException('game_announce_rate');
        }
        $start = time();
        $out = [];
        foreach ($clusters as $c) {
            $limiter->hit($key);
            $r = $loop ? Iweb::announce($c, $text, $start, $start + $interval * ($count - 1) + 5, $interval) : Iweb::announce($c, $text);
            $out[] = ['server' => $c, 'status' => $r['status']];
        }
        Audit::log('game_announce', null, ['servers' => $out, 'text' => $text, 'loop' => $loop, 'interval' => $loop ? $interval : null, 'count' => $loop ? $count : null]);
        return $out;
    }

    /** Stops every repeating announcement on one server or all (0). @return list<array{server: int, status: string}> */
    public static function stopAnnouncements(int $cluster): array
    {
        $out = [];
        foreach ($cluster === 0 ? array_keys(self::servers()) : [$cluster] as $c) {
            $out[] = ['server' => $c, 'status' => Iweb::stopAnnouncements($c)['status']];
        }
        Audit::log('game_announce_stop', null, ['servers' => $out]);
        return $out;
    }
}
