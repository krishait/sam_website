<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Repo\GameItems;

/**
 * Mount and equipment data from the game's `db` lists (GameExports), boiled down per character into
 * storage/data/game_rankings/c<cluster>.json, rebuilt each time a list arrives. Formats as seen on S1-4 Lumina:
 *
 * listrolemount - header "zoneid,roleid,account,last_login_time,num,mount_tid,mount_level,dmg_level,def_level,
 *   hp_level,hit_level,miss_level,crit_rate_level,impaire_crit_rate_level,pierce_level", one row per mount; the
 *   header has roleid and account swapped (column 2 is the account, column 3 the role id). num = mounts the role has.
 *   Mount names come from MOUNT_CONFIG in data_base.bytes (GameItems::mountName).
 * listrolegem - "roleid,accountid,serverid,create_time,last_login_time" then 10 x "equip_id,gem_id1..gem_id4": the
 *   equipped items (item ids, see GameItems) and their gems. Roles without data come out as a short row glued to
 *   "role(N) no bag data"; those are skipped. On Lumina no character has a gem, so there is no gem ranking.
 * listroleitem - see rebuild(): only cash_add (diamonds credited to the role) is used. The game's own VIP level is in
 *   none of the lists, and IWEB QueryChargeAndVipLevel answers "no record" for every account, so it is not shown.
 */
final class GameRankings
{
    public const BOARDS = ['mounts', 'equip'];

    /** Reads the stored lists of one server and writes the per-character summary. Returns the number of characters. */
    public static function rebuild(int $cluster): int
    {
        $roles = [];
        foreach (self::lines($cluster, 'listrolemount') as $i => $line) {
            $f = explode(',', $line);
            if ($i === 0 || count($f) < 15 || !ctype_digit($f[2])) {
                continue;
            }
            $id = $f[2];
            $level = (int) $f[6];
            $attrs = array_sum(array_map('intval', array_slice($f, 7, 8)));
            $m = $roles[$id]['m'] ?? [0, 0, 0, 0, 0];
            // [count, best level, total level, total attribute levels, mount_tid of the best one]
            $roles[$id]['m'] = [$m[0] + 1, max($m[1], $level), $m[2] + $level, $m[3] + $attrs, $level > $m[1] ? (int) $f[5] : (int) $m[4]];
        }
        foreach (self::lines($cluster, 'listrolegem') as $i => $line) {
            $f = explode(',', $line);
            if ($i === 0 || count($f) < 55 || !ctype_digit($f[0])) {
                continue;
            }
            $equip = [];
            $gems = [];
            for ($slot = 0; $slot < 10; $slot++) {
                $base = 5 + $slot * 5;
                if ((int) $f[$base] > 0) {
                    $equip[] = (int) $f[$base];
                }
                for ($g = 1; $g <= 4; $g++) {
                    if ((int) $f[$base + $g] > 0) {
                        $gems[] = (int) $f[$base + $g];
                    }
                }
            }
            if ($equip !== [] || $gems !== []) {
                $roles[$f[0]]['e'] = $equip;
                $roles[$f[0]]['g'] = $gems;
            }
        }
        // listroleequipsoul: the same five head columns, then 10 x "equip_id,equipsoul_id,equipsoul_stars,
        // equipsoul_location,equipsoul_level" in the same slot order as listrolegem. equipsoul_id is an item
        // (type equip_soul). There is no enhancement level in any list.
        foreach (self::lines($cluster, 'listroleequipsoul') as $i => $line) {
            $f = explode(',', $line);
            if ($i === 0 || count($f) < 55 || !ctype_digit($f[0])) {
                continue;
            }
            $slots = [];
            for ($slot = 0; $slot < 10; $slot++) {
                $base = 5 + $slot * 5;
                if ((int) $f[$base] > 0) {
                    $slots[] = [(int) $f[$base], (int) $f[$base + 1], (int) $f[$base + 2], (int) $f[$base + 4]];
                }
            }
            if ($slots !== []) {
                $roles[$f[0]]['s'] = $slots;
                $roles[$f[0]]['e'] ??= array_column($slots, 0);
            }
        }
        // listroleitem: "roleid,accountid,lastlogin_time,prof,level,cash_add,cash,bind_cash,money,fight_value" then the
        // bags after ':'. cash_add = diamonds ever credited to the role (top-ups); shown to the owner and staff only.
        foreach (self::lines($cluster, 'listroleitem') as $i => $line) {
            $f = explode(',', $line, 11);
            if ($i === 0 || count($f) < 10 || !ctype_digit($f[0])) {
                continue;
            }
            if ((int) $f[5] > 0) {
                $roles[$f[0]]['c'] = (int) $f[5];
            }
            // cash (diamonds), bind_cash, money (gold) at export time: the owner's cabinet cards only.
            if ((int) $f[6] > 0 || (int) $f[7] > 0 || (int) $f[8] > 0) {
                $roles[$f[0]]['w'] = [(int) $f[6], (int) $f[7], (int) $f[8]];
            }
        }
        $file = self::file($cluster);
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode(['at' => time(), 'roles' => $roles])) !== false) {
            @rename($tmp, $file);
        }
        self::$cache = [];
        return count($roles);
    }

    /**
     * Top characters of one server: 'mounts' by total mount level (then count), 'equip' by equipment score
     * (sum of item quality 0-7 over the equipped items, then their number).
     * @return list<array{id: string, score: int, mounts: ?array, equip: list<array>}>
     */
    public static function top(int $cluster, string $board, int $limit = 100): array
    {
        $rows = [];
        foreach (self::load($cluster)['roles'] as $id => $r) {
            if ($board === 'mounts' && isset($r['m'])) {
                $rows[] = ['id' => (string) $id, 'score' => (int) $r['m'][2], 'tie' => (int) $r['m'][0]];
            } elseif ($board === 'equip' && !empty($r['e'])) {
                $rows[] = ['id' => (string) $id, 'score' => self::equipScore($r), 'tie' => count($r['e'])];
            }
        }
        usort($rows, static fn ($a, $b) => [$b['score'], $b['tie']] <=> [$a['score'], $a['tie']]);
        return array_map(static fn ($r) => ['id' => $r['id'], 'score' => $r['score']] + self::forRole($cluster, $r['id']), array_slice($rows, 0, $limit));
    }

    /** @return array{mounts: ?array{count: int, best: int, total: int, attrs: int, best_name: ?string}, equip: list<array>, gems: list<array>, charged: int} charged: private */
    public static function forRole(int $cluster, string $roleId): array
    {
        $r = self::load($cluster)['roles'][$roleId] ?? [];
        $items = static fn (array $ids): array => array_values(array_filter(array_map(static fn ($id) => GameItems::find((int) $id) ?? ['id' => (int) $id, 'name' => '#' . $id, 'icon' => '', 'rarity' => 'common', 'stats' => null], $ids)));
        return [
            'mounts' => isset($r['m']) ? ['count' => $r['m'][0], 'best' => $r['m'][1], 'total' => $r['m'][2], 'attrs' => $r['m'][3],
                'best_name' => GameItems::mountName((int) ($r['m'][4] ?? 0))] : null,
            'equip' => self::withSouls($items($r['e'] ?? []), $r['s'] ?? []),
            'gems' => $items($r['g'] ?? []),
            'charged' => (int) ($r['c'] ?? 0),
            'wallet' => isset($r['w']) ? ['cash' => $r['w'][0], 'bind_cash' => $r['w'][1], 'money' => $r['w'][2]] : null,
        ];
    }

    /** When the data of a server was built (0 = never). */
    public static function updatedAt(int $cluster): int
    {
        return (int) (self::load($cluster)['at'] ?? 0);
    }

    /** Equipment score: item quality x 10 + soul stars x 3 + soul levels, over the equipped items. */
    private static function equipScore(array $r): int
    {
        $all = GameItems::all();
        $score = array_sum(array_map(static fn ($id) => 10 * (int) ($all[$id]['q'] ?? 0), $r['e'] ?? []));
        foreach ($r['s'] ?? [] as [, $soul, $stars, $level]) {
            $score += $soul > 0 ? 3 * $stars + $level : 0;
        }
        return $score;
    }

    /** Puts each slot's soul (name, stars, level) on the equipped item it belongs to. */
    private static function withSouls(array $items, array $slots): array
    {
        foreach ($items as $i => $it) {
            [$equipId, $soul, $stars, $level] = $slots[$i] ?? [0, 0, 0, 0];
            $items[$i]['soul'] = $soul > 0 && $equipId === (int) $it['id']
                ? ['name' => (GameItems::find($soul)['name'] ?? '#' . $soul), 'stars' => $stars, 'level' => $level] : null;
        }
        return $items;
    }

    /** @var array<int, array> */
    private static array $cache = [];

    private static function load(int $cluster): array
    {
        if (!isset(self::$cache[$cluster])) {
            $d = json_decode((string) @file_get_contents(self::file($cluster)), true);
            self::$cache[$cluster] = is_array($d) && is_array($d['roles'] ?? null) ? $d : ['at' => 0, 'roles' => []];
        }
        return self::$cache[$cluster];
    }

    /** Lines of a stored list (gzip, as received). @return \Generator<int, string> */
    private static function lines(int $cluster, string $kind): \Generator
    {
        $h = @gzopen(GameExports::path($cluster, $kind), 'rb');
        if (!$h) {
            return;
        }
        $i = 0;
        while (($line = gzgets($h, 1 << 20)) !== false) {
            yield $i++ => rtrim($line, "\r\n");
        }
        gzclose($h);
    }

    private static function file(int $cluster): string
    {
        return BASE_PATH . '/storage/data/game_rankings/c' . $cluster . '.json';
    }
}
