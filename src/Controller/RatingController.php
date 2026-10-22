<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\Request;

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
        $sort = array_key_exists($request->query('sort'), self::SORTS) ? $request->query('sort') : 'power';

        $rows = $server === '' ? [] : $db->all(
            'SELECT AccountID, CharacterId, ServerClusterId, HostPlayerName, HostPlayerLevel, HostPlayerFightPower, Gender, HostPlayerCampFaction, HostPlayerFlowers, HostPlayerPKLevel
               FROM characters
              WHERE ServerName = ? AND HostPlayerName IS NOT NULL AND HostPlayerName <> \'\'
              ORDER BY ' . self::SORTS[$sort] . ' DESC, CAST(HostPlayerFightPower AS UNSIGNED) DESC
              LIMIT 100',
            [$server]
        );

        render('rating/index', [
            'title' => t('rating.title'),
            'servers' => $servers,
            'server' => $server,
            'sort' => $sort,
            'rows' => $rows,
            'vip' => \Sam\Domain\Vip::levelsByAccount(array_column($rows, 'AccountID')), // account VIP next to names
            'owners' => self::owners(array_column($rows, 'AccountID')),                // names open the owner's mini profile
        ]);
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
