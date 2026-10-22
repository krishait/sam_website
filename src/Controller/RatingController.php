<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\Request;
use Sam\Domain\GameRankings;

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
        $sort = array_key_exists($request->query('sort'), self::SORTS) || in_array($request->query('sort'), GameRankings::BOARDS, true) ? $request->query('sort') : 'power';
        $cluster = $server === '' ? 0 : (int) $db->value('SELECT ServerClusterId FROM characters WHERE ServerName = ? LIMIT 1', [$server]);
        // Mount / equipment boards exist only for servers whose db lists arrived (GameRankings).
        $boards = $cluster > 0 && GameRankings::updatedAt($cluster) > 0 ? GameRankings::BOARDS : [];
        if (!isset(self::SORTS[$sort]) && !in_array($sort, $boards, true)) {
            $sort = 'power';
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
