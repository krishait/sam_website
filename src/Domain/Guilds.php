<?php
declare(strict_types=1);

namespace Sam\Domain;

/**
 * Guilds ("league" in the game DB), per server, kept like GameRankings in storage/data/guilds/:
 *
 *  - c<N>-members.json: who is in which guild, from the role list (listrole columns league_id, league_caste,
 *    league_join_time, league_contribution, league_contribution_total, plus name/level/prof/fight_value), written on
 *    every role import (RoleImport) or by bin/import_guilds.php from a role list file;
 *  - c<N>.json: guilds with names and their members, rebuilt from that and the db tool's guild lists (GameExports
 *    listleague "leagueid,leaguename,dismiss_time,chairmanid,chairmanname,membersize" and/or listleaguename
 *    "leagueid,leaguename"; columns are found by header name, GB18030 names like role names).
 *
 * Ranks (league_caste, as seen on S1-4 Lumina: one 5 per guild): 5 leader, 4 deputy, 1-3 officers, 0 members.
 * A guild with no members left (dismissed) is not listed.
 */
final class Guilds
{
    public const LEADER = 5;
    /** A member list this much shorter than the one kept looks like a broken export: the old one stays. */
    private const MAX_DROP_SHARE = 0.6;

    /**
     * Takes the guild members out of a role list (CSV with a header; gzip is unpacked) and rebuilds the guilds.
     * Without guild columns in the list nothing changes. @return int members found, -1 = no guild columns
     */
    public static function importMembers(int $cluster, string $csv): int
    {
        if (str_starts_with($csv, "\x1f\x8b")) {
            $csv = (string) @gzdecode($csv, 200_000_000);
        }
        $fh = fopen('php://temp', 'w+b');
        fwrite($fh, $csv);
        rewind($fh);
        $head = fgetcsv($fh, 0, ',', '"', '');
        $col = array_flip(is_array($head) ? array_map(static fn ($h) => strtolower(trim((string) $h)), $head) : []);
        if (!isset($col['roleid'], $col['league_id'])) {
            fclose($fh);
            return -1;
        }
        $members = [];
        while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $get = static fn (string $k): string => trim((string) ($r[$col[$k] ?? -1] ?? ''));
            $league = $get('league_id');
            $id = $get('roleid');
            if (!ctype_digit($league) || (int) $league === 0 || !preg_match('/^\d{1,20}$/', $id)
                || ((int) $get('status') & 2) === 2 || $get('delete_time') !== '') {
                continue;
            }
            $members[$id] = [
                'g' => $league, 'n' => RoleImport::name($get('name')), 'l' => (int) $get('level'), 'p' => (int) $get('prof'),
                'f' => (int) $get('fight_value'), 'c' => (int) $get('league_caste'), 'j' => self::time($get('league_join_time')),
                'w' => (int) $get('league_contribution'), 't' => (int) $get('league_contribution_total'),
            ];
        }
        fclose($fh);
        $old = self::read(self::file($cluster, '-members'));
        $had = count($old['members'] ?? []);
        if ($had >= 20 && count($members) < (1 - self::MAX_DROP_SHARE) * $had) {
            error_log(sprintf('guilds cluster %d: %d members in the list, %d kept; the old list stays', $cluster, count($members), $had));
            return count($members);
        }
        self::write(self::file($cluster, '-members'), ['at' => time(), 'members' => $members]);
        self::rebuild($cluster);
        return count($members);
    }

    /** Joins the member list with the guild lists of the db tool. Returns the number of guilds. */
    public static function rebuild(int $cluster): int
    {
        $members = self::read(self::file($cluster, '-members'))['members'] ?? [];
        $names = [];
        $info = [];
        foreach (['listleaguename', 'listleague'] as $kind) { // listleague (more columns) wins
            foreach (self::rows($cluster, $kind) as $r) {
                $id = $r['leagueid'] ?? $r['league_id'] ?? $r['id'] ?? '';
                if (!ctype_digit($id) || (int) $id === 0) {
                    continue;
                }
                $name = RoleImport::name($r['leaguename'] ?? $r['league_name'] ?? $r['name'] ?? '');
                if ($name !== '') {
                    $names[$id] = $name;
                }
                if ($kind === 'listleague') {
                    $info[$id] = ['leader' => (string) ($r['chairmanid'] ?? $r['chairman_id'] ?? ''), 'leader_name' => RoleImport::name($r['chairmanname'] ?? $r['chairman_name'] ?? ''),
                        'level' => (int) ($r['level'] ?? $r['leaguelevel'] ?? $r['league_level'] ?? 0),
                        'size' => (int) ($r['membersize'] ?? $r['member_size'] ?? $r['membercount'] ?? 0), 'dismissed' => (int) ($r['dismiss_time'] ?? 0) > 0];
                }
            }
        }
        $guilds = [];
        foreach ($members as $roleId => $m) {
            $guilds[$m['g']]['m'][(string) $roleId] = $m;
        }
        if ($members === []) {
            // No member list yet (it comes with the next role export): the guilds of the db tool's list, without members.
            foreach ($info as $id => $i) {
                if (!$i['dismissed'] && $i['size'] > 0) {
                    $guilds[$id]['m'] = [];
                }
            }
        }
        $out = [];
        foreach ($guilds as $id => $g) {
            $list = $g['m'];
            uasort($list, static fn ($a, $b) => [$b['c'], $b['f']] <=> [$a['c'], $a['f']]);
            $leaderId = (string) ($info[$id]['leader'] ?? '');
            foreach ($list as $rid => $m) {
                if ($m['c'] >= self::LEADER) {
                    $leaderId = (string) $rid; // the list is sorted by rank: the first one is the leader
                    break;
                }
            }
            $power = array_sum(array_column($list, 'f'));
            $out[(string) $id] = [
                'id' => (string) $id,
                'name' => $names[$id] ?? '',
                'leader' => $leaderId,
                'leader_name' => (string) ($list[$leaderId]['n'] ?? ($info[$id]['leader_name'] ?? '')),
                'level' => (int) ($info[$id]['level'] ?? 0),
                'count' => $list === [] ? (int) ($info[$id]['size'] ?? 0) : count($list),
                'power' => $power,
                'avg' => $list === [] ? 0 : (int) round($power / count($list)),
                'members' => $list,
                'terr' => [],
                'terr_keys' => [],
            ];
        }
        $territories = [];
        $terrFile = GameExports::path($cluster, 'listterritory');
        $owners = self::territoryOwners($cluster);
        foreach (is_file($terrFile) ? self::TERRITORIES + array_fill_keys(array_keys($owners), null) : [] as $key => $name) {
            $name ??= '#' . $key;
            $leagueId = $owners[$key] ?? '';
            $territories[] = ['key' => $key, 'name' => $name, 'owner' => isset($out[$leagueId]) ? $leagueId : '',
                'owner_name' => $leagueId === '' ? '' : ($names[$leagueId] ?? '#' . $leagueId)];
            if (isset($out[$leagueId])) {
                $out[$leagueId]['terr'][] = $name;
                $out[$leagueId]['terr_keys'][] = (int) $key;
                $held[(int) $key] = (string) $leagueId;
            }
        }
        try {
            GuildFund::noteOwners($cluster, $held ?? []); // first captures for «Фонд гільдії» (only the first capture)
        } catch (\Throwable $e) {
            error_log('guild captures cluster ' . $cluster . ': ' . $e->getMessage());
        }
        self::write(self::file($cluster), ['at' => time(), 'guilds' => $out, 'territories' => $territories,
            'territories_at' => is_file($terrFile) ? (int) filemtime($terrFile) : 0]);
        self::$cache = [];
        return count($out);
    }

    /**
     * Guild war maps (InstanceInfoConfig maps with leagueWarLine, the same 9 as ctrl's tier table): each one has its own
     * owner. Names are the game's English map names; two maps share a name, the entry level tells them apart.
     */
    public const TERRITORIES = [
        2 => 'Dragon Wasteland (20+)', 3 => 'Dragon Wasteland (50+)', 6 => 'The Wild (12+)', 8 => 'Magic Forest (40+)',
        10 => 'Moonlight Iceland (30+)', 9 => 'Purgatory Island (40+)', 52 => 'Purgatory Island (60+)',
        11 => 'Shadow Jungle (70+)', 12 => 'Eternal Frozen (60+)',
    ];

    /**
     * Owners of the guild war territories from the game DB's `commondata` table file (sent as the export kind
     * listterritory by tools/game_export_roles.sh from its offline copy). ctrl reads them as CommonData 0, key
     * 10000 + map id, a string value with the guild id in hex ("%lx"). The table file: 4 KB pages; in each page a chain
     * of records (u16 LE at +8 = offset of the next record, +10 = record length), then u32 LE key length (8), the key
     * (int64 big-endian), the value: 2 bytes, u32 LE data length, a type byte (6 = string), the data.
     * @return array<int, string> map id => guild id (decimal), only owned territories
     */
    public static function territoryOwners(int $cluster): array
    {
        $gz = @file_get_contents(GameExports::path($cluster, 'listterritory'));
        $b = $gz === false ? false : @gzdecode($gz, 50_000_000);
        if (!is_string($b) || strlen($b) < 8192) {
            return [];
        }
        $out = [];
        for ($page = 4096; $page + 4096 <= strlen($b); $page += 4096) {
            $off = 0;
            for ($guard = 0; $guard < 1000; $guard++) {
                $rec = $page + $off;
                ['next' => $next, 'len' => $len] = unpack('x8/vnext/vlen', substr($b, $rec, 12));
                if ($len < 12 || unpack('V', substr($b, $rec + 16, 4))[1] !== 8) {
                    break;
                }
                $key = unpack('J', substr($b, $rec + 20, 8))[1];
                if ($key > 10000 && $key < 11000) {
                    ['n' => $n, 't' => $type] = unpack('x2/Vn/Ct', substr($b, $rec + 28, 7));
                    $hex = substr($b, $rec + 35, min($n, 19));
                    if ($type === 6 && $n > 0 && ctype_xdigit($hex) && hexdec($hex) > 0) {
                        $out[$key - 10000] = (string) hexdec($hex);
                    }
                }
                if ($next <= $off || $next >= 4096) {
                    break;
                }
                $off = $next;
            }
        }
        ksort($out);
        return $out;
    }

    /** Territories of a server with their owners. @return array{list: list<array>, at: int} */
    public static function territories(int $cluster): array
    {
        $d = self::read(self::file($cluster));
        // The stored name was English at export time: shown in the visitor's language instead.
        $list = array_map(static fn ($t) => is_array($t) ? ['name' => self::territoryName((int) ($t['key'] ?? 0))] + $t : $t, (array) ($d['territories'] ?? []));
        return ['list' => $list, 'at' => (int) ($d['territories_at'] ?? 0)];
    }

    /**
     * Territory name in the visitor's language: lang key terr.<map id> (names from the game client's INST_NAME_<id>
     * in <lang>_xmlconf_text.txt plus the level range), else the English name of TERRITORIES.
     */
    public static function territoryName(int $key): string
    {
        $k = 'terr.' . $key;
        $name = t($k);
        return $name !== $k ? $name : (self::TERRITORIES[$key] ?? '#' . $key);
    }

    /** Guilds of a server by total power. @return list<array> */
    public static function top(int $cluster, int $limit = 100): array
    {
        $all = self::load($cluster)['guilds'];
        usort($all, static fn ($a, $b) => [$b['power'], $b['count']] <=> [$a['power'], $a['count']]);
        return array_slice(array_values($all), 0, $limit);
    }

    public static function find(int $cluster, string $id): ?array
    {
        return self::load($cluster)['guilds'][$id] ?? null;
    }

    /** The guild of a character (id, name, rank) or null. */
    public static function ofRole(int $cluster, string $roleId): ?array
    {
        $d = self::load($cluster);
        $gid = $d['roles'][$roleId] ?? null;
        $g = $gid !== null ? ($d['guilds'][$gid] ?? null) : null;
        return $g ? ['id' => $g['id'], 'name' => self::label($g), 'caste' => (int) $g['members'][$roleId]['c'], 'color' => self::color($g)] : null;
    }

    /**
     * A character's guild with its membership as of the last export: guild (id, name, territory map ids) and member
     * (l level, j join time, c rank). Null when not in a guild.
     * @return array{guild: array{id: string, name: string, terr_keys: list<int>}, member: array}|null
     */
    public static function membership(int $cluster, string $roleId): ?array
    {
        $d = self::load($cluster);
        $g = $d['guilds'][$d['roles'][$roleId] ?? ''] ?? null;
        if ($g === null) {
            return null;
        }
        return ['guild' => ['id' => $g['id'], 'name' => self::label($g), 'terr_keys' => self::terrKeys($g)],
            'member' => $g['members'][$roleId]];
    }

    /** Purgatory Island (40+ / 60+): its holders' names are red in the game. */
    private const RED_TERRITORIES = [9, 52];

    /**
     * Guild name colour as in the game: blue = no territory, red = holds Purgatory Island (wins over the rest),
     * orange = holds another territory. Used as a CSS class suffix (guild-c--blue …).
     */
    public static function color(array $g): string
    {
        $keys = self::terrKeys($g);
        return match (true) {
            (bool) array_intersect($keys, self::RED_TERRITORIES) => 'red',
            $keys !== [] => 'orange',
            default => 'blue',
        };
    }

    /**
     * Map ids of the territories a guild holds. Guild files built before terr_keys existed only have the names (terr):
     * those are mapped back, so colours and guild bonuses are right before the next rebuild.
     * @return list<int>
     */
    public static function terrKeys(array $g): array
    {
        if (isset($g['terr_keys'])) {
            return array_map('intval', $g['terr_keys']);
        }
        $byName = array_flip(self::TERRITORIES);
        return array_values(array_filter(array_map(static fn ($n) => $byName[$n] ?? null, (array) ($g['terr'] ?? [])), 'is_int'));
    }

    /** Guild name, or "#id" when no guild list arrived yet. */
    public static function label(array $g): string
    {
        return $g['name'] !== '' ? $g['name'] : '#' . $g['id'];
    }

    /** leader / deputy / officer / member (lang key suffix). */
    public static function rank(int $caste): string
    {
        return match (true) {
            $caste >= self::LEADER => 'leader',
            $caste === 4 => 'deputy',
            $caste >= 1 => 'officer',
            default => 'member',
        };
    }

    public static function updatedAt(int $cluster): int
    {
        return (int) (self::load($cluster)['at'] ?? 0);
    }

    /** For Admin → Game: guilds, members, when built. @return array{guilds: int, members: int, at: int, members_at: int} */
    public static function status(int $cluster): array
    {
        $d = self::load($cluster);
        return ['guilds' => count($d['guilds']), 'members' => count($d['roles']), 'at' => (int) $d['at'],
            'members_at' => (int) (self::read(self::file($cluster, '-members'))['at'] ?? 0)];
    }

    // ---- storage ----

    /** @var array<int, array> */
    private static array $cache = [];

    private static function load(int $cluster): array
    {
        if (!isset(self::$cache[$cluster])) {
            $d = self::read(self::file($cluster));
            $guilds = is_array($d['guilds'] ?? null) ? $d['guilds'] : [];
            $roles = [];
            foreach ($guilds as $gid => $g) {
                foreach (array_keys($g['members'] ?? []) as $rid) {
                    $roles[(string) $rid] = (string) $gid;
                }
                // Territory names in the visitor's language (the export stores the map ids; old files only names).
                if (!empty($g['terr'])) {
                    $guilds[$gid]['terr'] = array_map([self::class, 'territoryName'], self::terrKeys($g)) ?: $g['terr'];
                }
            }
            self::$cache[$cluster] = ['at' => (int) ($d['at'] ?? 0), 'guilds' => $guilds, 'roles' => $roles];
        }
        return self::$cache[$cluster];
    }

    /** Rows of a stored guild list as header => value (a list without a header is read in the documented order). */
    private static function rows(int $cluster, string $kind): \Generator
    {
        $h = @gzopen(GameExports::path($cluster, $kind), 'rb');
        if (!$h) {
            return;
        }
        $head = null;
        while (($line = gzgets($h, 1 << 16)) !== false) {
            $f = str_getcsv(rtrim($line, "\r\n"), ',', '"', '');
            if ($head === null) {
                if (!ctype_digit(trim((string) $f[0]))) {
                    $head = array_map(static fn ($x) => strtolower(trim((string) $x)), $f);
                    continue;
                }
                $head = $kind === 'listleague' ? ['leagueid', 'leaguename', 'dismiss_time', 'chairmanid', 'chairmanname', 'membersize'] : ['leagueid', 'leaguename'];
            }
            $row = [];
            foreach ($head as $i => $k) {
                $row[$k] = trim((string) ($f[$i] ?? ''));
            }
            yield $row;
        }
        gzclose($h);
    }

    private static function time(string $v): int
    {
        return ctype_digit($v) ? (int) $v : (int) (strtotime($v) ?: 0);
    }

    private static function file(int $cluster, string $suffix = ''): string
    {
        return BASE_PATH . '/storage/data/guilds/c' . $cluster . $suffix . '.json';
    }

    private static function read(string $file): array
    {
        $d = json_decode((string) @file_get_contents($file), true);
        return is_array($d) ? $d : [];
    }

    private static function write(string $file, array $data): void
    {
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE)) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            // Usually a folder made by root (bin/import_guilds.php run as root) that the web user cannot write.
            error_log('guilds: cannot write ' . $file);
            throw new \RuntimeException('cannot write ' . $file . ' (check the owner of storage/data/guilds)');
        }
    }
}
