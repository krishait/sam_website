<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Domain\GameRankings;
use Sam\Domain\Guilds;

/** Public top-100 by combat power, per game server (characters.ServerName). */
final class RatingController
{
    private const SORTS = ['power' => 'CAST(HostPlayerFightPower AS UNSIGNED)', 'level' => 'CAST(HostPlayerLevel AS UNSIGNED)', 'flowers' => 'CAST(HostPlayerFlowers AS UNSIGNED)'];

    public function index(Request $request): void
    {
        $db = Db::get();
        $servers = Config::get('rating.servers', []);
        if (!$servers) {
            $servers = array_column($db->all("SELECT DISTINCT ServerName FROM characters WHERE ServerName IS NOT NULL AND ServerName <> '' ORDER BY ServerName"), 'ServerName');
        }
        $server = in_array($request->query('server'), $servers, true) ? $request->query('server') : ($servers[0] ?? '');
        $sort = $request->query('sort', 'power');
        $cluster = $server === '' ? 0 : (int) $db->value('SELECT ServerClusterId FROM characters WHERE ServerName = ? LIMIT 1', [$server]);
        // Mount / equipment boards exist only for servers whose db lists arrived (GameRankings), guilds once built (Guilds).
        $boards = $cluster > 0 && GameRankings::updatedAt($cluster) > 0 ? GameRankings::BOARDS : [];
        if ($cluster > 0 && Guilds::updatedAt($cluster) > 0) {
            $boards[] = 'guilds';
        }
        if (!isset(self::SORTS[$sort]) && !in_array($sort, $boards, true)) {
            $sort = 'power';
        }

        if ($sort === 'guilds') {
            render('rating/index', [
                'title' => t('rating.title'), 'servers' => $servers, 'server' => $server, 'sort' => $sort, 'boards' => $boards,
                'rows' => self::leaderNames($cluster, Guilds::top($cluster)), 'cluster' => $cluster, 'updated' => Guilds::updatedAt($cluster),
                'territories' => Guilds::territories($cluster),
            ]);
            return;
        }

        if (!isset(self::SORTS[$sort])) {
            $rows = self::boardRows($cluster, $sort);
            render('rating/index', [
                'title' => t('rating.title'), 'servers' => $servers, 'server' => $server, 'sort' => $sort, 'boards' => $boards, 'rows' => $rows,
                'vip' => \Sam\Domain\Vip::levelsByAccount(array_column($rows, 'AccountID')), 'owners' => self::owners(array_column($rows, 'AccountID')),
                'updated' => GameRankings::updatedAt($cluster),
            ]);
            return;
        }

        $rows = $server === '' ? [] : $db->all(
            'SELECT AccountID, CharacterId, ServerClusterId, HostPlayerName, HostPlayerLevel, HostPlayerFightPower, Gender, HostPlayerCampFaction, HostPlayerFlowers, HostPlayerPKLevel
               FROM characters
              WHERE ServerName = ?
              ORDER BY ' . self::SORTS[$sort] . ' DESC, CAST(HostPlayerFightPower AS UNSIGNED) DESC
              LIMIT 100',
            [$server]
        );

        render('rating/index', [
            'title' => t('rating.title'),
            'servers' => $servers,
            'server' => $server,
            'sort' => $sort,
            'boards' => $boards,
            'rows' => $rows,
            'vip' => \Sam\Domain\Vip::levelsByAccount(array_column($rows, 'AccountID')), // account VIP next to names
            'owners' => self::owners(array_column($rows, 'AccountID')),                // names open the owner's mini profile
        ]);
    }

    /** GET /guild/{server}/{id}: a guild with its members (from the last role export). */
    public function guild(Request $request, string $server, string $id): void
    {
        $g = ctype_digit($server) && ctype_digit($id) ? Guilds::find((int) $server, $id) : null;
        if ($g === null) {
            throw new HttpException(404);
        }
        $cluster = (int) $server;
        $ids = array_map('strval', array_keys($g['members']));
        $chars = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach (Db::get()->all('SELECT CharacterId, AccountID, HostPlayerName, Gender FROM characters WHERE ServerClusterId = ? AND CharacterId IN ('
                . implode(',', array_fill(0, count($chunk), '?')) . ')', [(string) $cluster, ...$chunk]) as $c) {
                $chars[(string) $c['CharacterId']] = $c;
            }
        }
        if ($g['leader'] !== '' && isset($chars[$g['leader']])) {
            $g['leader_name'] = char_name($chars[$g['leader']]);
        }
        render('rating/guild', [
            'title' => Guilds::label($g), 'g' => $g, 'cluster' => $cluster, 'chars' => $chars,
            'serverName' => (string) (Config::get('servers.' . $cluster) ?? '#' . $cluster),
            'owners' => self::owners(array_column($chars, 'AccountID')), 'updated' => Guilds::updatedAt($cluster),
            'treasury' => \Sam\Domain\GuildTreasury::enabled() ? \Sam\Domain\GuildTreasury::lots($cluster, (string) $g['id']) : null,
        ]);
    }

    /** Leaders' names as the site knows them (the game's list leaves names it cannot convert empty). */
    private static function leaderNames(int $cluster, array $rows): array
    {
        $ids = array_values(array_filter(array_column($rows, 'leader')));
        if ($ids === []) {
            return $rows;
        }
        $names = [];
        foreach (Db::get()->all('SELECT CharacterId, HostPlayerName, CharacterName FROM characters WHERE ServerClusterId = ? AND CharacterId IN ('
            . implode(',', array_fill(0, count($ids), '?')) . ')', [(string) $cluster, ...$ids]) as $c) {
            $names[(string) $c['CharacterId']] = char_name($c);
        }
        foreach ($rows as &$r) {
            $r['leader_name'] = $names[$r['leader']] ?? $r['leader_name'];
        }
        unset($r);
        return $rows;
    }

    /**
     * Mount / equipment board: GameRankings' order (ties broken by combat power) with the characters' names from the
     * site; a character the site does not know yet is shown as #id.
     * @return list<array<string, mixed>>
     */
    private static function boardRows(int $cluster, string $board): array
    {
        $top = GameRankings::top($cluster, $board, 300);
        if ($top === []) {
            return [];
        }
        $chars = [];
        foreach (Db::get()->all(
            'SELECT AccountID, CharacterId, ServerClusterId, HostPlayerName, HostPlayerLevel, HostPlayerFightPower, Gender, HostPlayerCampFaction
               FROM characters WHERE ServerClusterId = ? AND CharacterId IN (' . implode(',', array_fill(0, count($top), '?')) . ')',
            [(string) $cluster, ...array_column($top, 'id')]
        ) as $c) {
            $chars[(string) $c['CharacterId']] = $c;
        }
        $rows = array_map(static fn ($t) => $t + ($chars[$t['id']] ?? ['AccountID' => '', 'CharacterId' => $t['id'], 'ServerClusterId' => $cluster, 'HostPlayerName' => '', 'HostPlayerLevel' => '', 'HostPlayerFightPower' => 0, 'Gender' => '0', 'HostPlayerCampFaction' => '']), $top);
        usort($rows, static fn ($a, $b) => [$b['score'], (int) $b['HostPlayerFightPower']] <=> [$a['score'], (int) $a['HostPlayerFightPower']]);
        return array_slice($rows, 0, 100);
    }

    /** @return array<string, int> characters.AccountID => user.id, one query for the whole page */
    private static function owners(array $accountIds): array
    {
        $accountIds = array_values(array_unique(array_filter(array_map('strval', $accountIds))));
        if ($accountIds === []) {
            return [];
        }
        $out = [];
        foreach (Db::get()->all('SELECT id, userId FROM user WHERE userId IN (' . implode(',', array_fill(0, count($accountIds), '?')) . ')', $accountIds) as $u) {
            $out[(string) $u['userId']] = (int) $u['id'];
        }
        return $out;
    }
}
