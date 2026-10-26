<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Game\Iweb;

/**
 * Bans inside the game. The site's user.ban / user.chatban only stop the site and game login (samapi/Login.php);
 * the game server applies its own bans per character: 'login' (AddForbidLogin) and 'talk' (AddForbidTalk).
 */
final class GameBans
{
    /** Characters of the account on servers the site can talk to. @return list<array{CharacterId: string, HostPlayerName: string, ServerClusterId: string}> */
    public static function characters(array $user): array
    {
        $clusters = array_map('strval', array_keys((array) Config::get('iweb', [])));
        if ($clusters === [] || (string) ($user['userId'] ?? '') === '') {
            return [];
        }
        $in = implode(',', array_fill(0, count($clusters), '?'));
        return Db::get()->all(
            "SELECT CharacterId, HostPlayerName, ServerClusterId FROM characters WHERE AccountID = ? AND ServerClusterId IN ($in) ORDER BY ServerClusterId, HostPlayerName",
            [(string) $user['userId'], ...$clusters]
        );
    }

    /** Seconds until $until ('Y-m-d H:i:s'), or "forever" (10 years) for null. */
    public static function seconds(?string $until): int
    {
        if ($until === null) {
            return Iweb::BAN_MAX_SECONDS;
        }
        return max(60, min(Iweb::BAN_MAX_SECONDS, (int) strtotime($until) - time()));
    }

    /** @return list<array{name: string, server: int, status: string}> */
    public static function apply(array $user, string $kind, ?string $until, string $reason): array
    {
        $out = [];
        foreach (self::characters($user) as $c) {
            $r = Iweb::banRole((int) $c['ServerClusterId'], (string) $c['CharacterId'], $kind, self::seconds($until), $reason);
            $out[] = ['name' => (string) $c['HostPlayerName'], 'server' => (int) $c['ServerClusterId'], 'status' => $r['status']];
        }
        return $out;
    }

    /** @return list<array{name: string, server: int, status: string}> */
    public static function lift(array $user, string $kind): array
    {
        $out = [];
        foreach (self::characters($user) as $c) {
            $r = Iweb::unbanRole((int) $c['ServerClusterId'], (string) $c['CharacterId'], $kind);
            // "No record" from the game means the character was not banned there: that is fine for an unban.
            $out[] = ['name' => (string) $c['HostPlayerName'], 'server' => (int) $c['ServerClusterId'], 'status' => in_array($r['status'], [Iweb::UNREACHABLE, Iweb::NO_ANSWER], true) ? $r['status'] : Iweb::OK];
        }
        return $out;
    }

    /** Live state of every character, both kinds. @return list<array{name: string, id: string, server: int, talk: array, login: array}> */
    public static function status(array $user): array
    {
        $out = [];
        foreach (self::characters($user) as $c) {
            $cluster = (int) $c['ServerClusterId'];
            $out[] = [
                'name' => (string) $c['HostPlayerName'],
                'id' => (string) $c['CharacterId'],
                'server' => $cluster,
                'talk' => Iweb::roleBan($cluster, (string) $c['CharacterId'], 'talk'),
                'login' => Iweb::roleBan($cluster, (string) $c['CharacterId'], 'login'),
            ];
        }
        return $out;
    }

    /**
     * Cron: every account banned on the site (also by the old admin) gets the game ban on characters that miss it,
     * e.g. characters created after the ban. Returns the number of bans placed.
     */
    public static function sync(int $limit = 500): int
    {
        $placed = 0;
        $users = Db::get()->all(
            'SELECT id, userId, username, ban, ban_until, chatban, chatban_until, message FROM user
              WHERE (ban = 1 AND (ban_until IS NULL OR ban_until > NOW())) OR (chatban = 1 AND (chatban_until IS NULL OR chatban_until > NOW()))
              LIMIT ' . $limit
        );
        foreach ($users as $u) {
            $kinds = [];
            if ((int) $u['ban'] === 1 && ($u['ban_until'] === null || strtotime((string) $u['ban_until']) > time())) {
                $kinds['login'] = $u['ban_until'];
            }
            if ((int) $u['chatban'] === 1 && ($u['chatban_until'] === null || strtotime((string) $u['chatban_until']) > time())) {
                $kinds['talk'] = $u['chatban_until'];
            }
            foreach (self::characters($u) as $c) {
                foreach ($kinds as $kind => $until) {
                    $state = Iweb::roleBan((int) $c['ServerClusterId'], (string) $c['CharacterId'], $kind);
                    if ($state['active'] === false) {
                        $reason = $kind === 'login' ? (string) ($u['message'] ?? '') : (string) Db::get()->value(
                            "SELECT message FROM ban_history WHERE userId = ? AND banType = 'chat' AND action = 'chatban' ORDER BY id DESC LIMIT 1", [(string) $u['userId']]);
                        $r = Iweb::banRole((int) $c['ServerClusterId'], (string) $c['CharacterId'], $kind, self::seconds($until), $reason);
                        $placed += $r['status'] === Iweb::OK ? 1 : 0;
                    }
                }
            }
        }
        return $placed;
    }
}
