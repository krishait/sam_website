<?php
declare(strict_types=1);

namespace Sam\Domain;

/**
 * Extra per-character values from the role list (listrole) for the owner's cabinet cards, kept in
 * storage/data/role_stats/c<N>.json on every role import (RoleImport) like Guilds' member list:
 * achievement_point, cur_title, the combat power parts (equip/skill/mount/wing/servant_fight_value), unlocked mounts and
 * wings (unlock_mount_cnt, unlock_wing_cnt), servant_summon_cnt, gold (money) and bound diamonds (bind_cash), pk_value,
 * time_used (seconds played), create_time. Diamonds (cash) are only in listroleitem (GameRankings).
 */
final class RoleStats
{
    private const MAP = ['ap' => 'achievement_point', 'ti' => 'cur_title', 'fe' => 'equip_fight_value', 'fs' => 'skill_fight_value',
        'fm' => 'mount_fight_value', 'fw' => 'wing_fight_value', 'fp' => 'servant_fight_value', 'um' => 'unlock_mount_cnt',
        'uw' => 'unlock_wing_cnt', 'sv' => 'servant_summon_cnt', 'mo' => 'money', 'bc' => 'bind_cash', 'pk' => 'pk_value', 'tu' => 'time_used'];
    /** A list this much shorter than the kept one looks like a broken export: the old one stays. */
    private const MAX_DROP_SHARE = 0.6;

    /** @return int roles stored, -1 = not a role list with these columns */
    public static function import(int $cluster, string $csv): int
    {
        if (str_starts_with($csv, "\x1f\x8b")) {
            $csv = (string) @gzdecode($csv, 200_000_000);
        }
        $fh = fopen('php://temp', 'w+b');
        fwrite($fh, $csv);
        rewind($fh);
        $head = fgetcsv($fh, 0, ',', '"', '');
        $col = array_flip(is_array($head) ? array_map(static fn ($h) => strtolower(trim((string) $h)), $head) : []);
        if (!isset($col['roleid'], $col['fight_value'])) {
            fclose($fh);
            return -1;
        }
        $roles = [];
        while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $id = trim((string) ($r[$col['roleid']] ?? ''));
            if (!preg_match('/^\d{1,20}$/', $id) || ((int) ($r[$col['status'] ?? -1] ?? 0) & 2) === 2) {
                continue;
            }
            $row = [];
            foreach (self::MAP as $short => $name) {
                $v = (int) ($r[$col[$name] ?? -1] ?? 0);
                if ($v !== 0) {
                    $row[$short] = $v;
                }
            }
            $created = trim((string) ($r[$col['create_time'] ?? -1] ?? ''));
            if ($created !== '' && ($ts = strtotime($created))) {
                $row['ct'] = $ts;
            }
            $roles[$id] = $row;
        }
        fclose($fh);
        $file = self::file($cluster);
        $had = count((array) (json_decode((string) @file_get_contents($file), true)['roles'] ?? []));
        if ($had >= 20 && count($roles) < (1 - self::MAX_DROP_SHARE) * $had) {
            error_log(sprintf('role stats cluster %d: %d roles in the list, %d kept; the old list stays', $cluster, count($roles), $had));
            return count($roles);
        }
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode(['at' => time(), 'roles' => $roles])) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            error_log('role stats: cannot write ' . $file);
        }
        self::$cache = [];
        return count($roles);
    }

    /** @return array<string, int> short keys of MAP + ct; [] when unknown */
    public static function forRole(int $cluster, string $roleId): array
    {
        if (!isset(self::$cache[$cluster])) {
            $d = json_decode((string) @file_get_contents(self::file($cluster)), true);
            self::$cache[$cluster] = ['at' => (int) ($d['at'] ?? 0), 'roles' => (array) ($d['roles'] ?? [])];
        }
        return (array) (self::$cache[$cluster]['roles'][$roleId] ?? []);
    }

    public static function updatedAt(int $cluster): int
    {
        self::forRole($cluster, '');
        return self::$cache[$cluster]['at'];
    }

    /** @var array<int, array{at: int, roles: array}> */
    private static array $cache = [];

    private static function file(int $cluster): string
    {
        return BASE_PATH . '/storage/data/role_stats/c' . $cluster . '.json';
    }
}
