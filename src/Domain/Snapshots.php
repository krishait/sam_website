<?php
declare(strict_types=1);

namespace Sam\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Sam\Core\Db;

/**
 * Character progress snapshots (table char_snapshots, sql_activity.sql), recorded on every role import (RoleImport) from
 * the same list: power, level, achievement points, time played, unlocked mounts, guild id and last login.
 *
 * Per character: the 'latest' row (newest values) and baselines - the first values seen in each Kyiv day and ISO week.
 * Growth over a period is "latest (or the next period's baseline, once the period is over) minus the period's baseline",
 * the base of the quests, the weekly growth contests and the guild goals. A character first seen in the middle of a period
 * starts there (its baseline is that first snapshot). Baselines older than KEEP_DAYS are removed.
 */
final class Snapshots
{
    public const TZ = 'Europe/Kyiv';
    public const FIELDS = ['power', 'level', 'ap', 'playtime', 'mounts'];
    private const KEEP_DAYS = 60;
    private const BATCH = 300;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'char_snapshots'"
        ) !== null;
    }

    /** Kyiv day key "2026-10-28" of a time (now by default). */
    public static function dayKey(?int $ts = null): string
    {
        return self::kyiv($ts)->format('Y-m-d');
    }

    /** ISO week key "2026-W44" (Monday to Sunday, Kyiv). */
    public static function weekKey(?int $ts = null): string
    {
        return self::kyiv($ts)->format('o-\WW');
    }

    public static function key(string $kind, ?int $ts = null): string
    {
        return $kind === 'week' ? self::weekKey($ts) : self::dayKey($ts);
    }

    /** Start of a period as a timestamp: Kyiv midnight of the day / Monday 00:00 of the week. */
    public static function start(string $kind, string $key): int
    {
        $tz = new DateTimeZone(self::TZ);
        if ($kind === 'week' && preg_match('/^(\d{4})-W(\d{2})$/', $key, $m)) {
            return (new DateTimeImmutable('now', $tz))->setISODate((int) $m[1], (int) $m[2], 1)->setTime(0, 0)->getTimestamp();
        }
        return (new DateTimeImmutable($key . ' 00:00', $tz))->getTimestamp();
    }

    /** Start of the next period (= end of this one). */
    public static function end(string $kind, string $key): int
    {
        $start = (new DateTimeImmutable('@' . self::start($kind, $key)))->setTimezone(new DateTimeZone(self::TZ));
        return $start->modify($kind === 'week' ? '+1 week' : '+1 day')->getTimestamp();
    }

    /**
     * Records the snapshots of one server from a role list (CSV with a header; gzip is unpacked). Never throws for a list
     * without the columns (returns -1). @return int characters recorded
     */
    public static function record(int $cluster, string $csv): int
    {
        if (!self::ready()) {
            return 0;
        }
        if (str_starts_with($csv, "\x1f\x8b")) {
            $csv = (string) @gzdecode($csv, 200_000_000);
        }
        $fh = fopen('php://temp', 'w+b');
        fwrite($fh, $csv);
        rewind($fh);
        $head = fgetcsv($fh, 0, ',', '"', '');
        $col = array_flip(is_array($head) ? array_map(static fn ($h) => strtolower(trim((string) $h)), $head) : []);
        if (!isset($col['roleid'], $col['accountid'], $col['level'])) {
            fclose($fh);
            return -1;
        }
        $now = time();
        $at = date('Y-m-d H:i:s', $now);
        $day = self::dayKey($now);
        $week = self::weekKey($now);
        $db = Db::get();
        $n = 0;
        $rows = [];
        while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            $get = static fn (string $k): string => trim((string) ($r[$col[$k] ?? -1] ?? ''));
            $id = $get('roleid');
            $account = $get('accountid');
            if (!preg_match('/^\d{1,20}$/', $id) || !preg_match('/^[\w\-]{1,64}$/', $account)
                || ((int) $get('status') & 2) === 2 || $get('delete_time') !== '') {
                continue;
            }
            $league = $get('league_id');
            $login = $get('lastlogin_time');
            $rows[] = [$id, $account, (int) $get('fight_value'), (int) $get('level'), (int) $get('achievement_point'), (int) $get('time_used'),
                (int) $get('unlock_mount_cnt'), ctype_digit($league) && (int) $league > 0 ? $league : '',
                $login === '' ? 0 : (ctype_digit($login) ? (int) $login : (int) (strtotime($login) ?: 0))];
            if (count($rows) >= self::BATCH) {
                $n += self::flush($db, $cluster, $rows, $day, $week, $at);
                $rows = [];
            }
        }
        fclose($fh);
        if ($rows) {
            $n += self::flush($db, $cluster, $rows, $day, $week, $at);
        }
        $db->exec("DELETE FROM char_snapshots WHERE kind IN ('day', 'week') AND captured_at < ?", [date('Y-m-d H:i:s', $now - self::KEEP_DAYS * 86400)]);
        return $n;
    }

    /**
     * The account's characters with their baseline of a period and their end values (latest; for a finished period the
     * next period's baseline when there is one). Characters without a baseline in the period are left out.
     * @return list<array{cluster: int, character_id: string, base: array, end: array}>
     */
    public static function forAccount(string $accountId, string $kind, string $period): array
    {
        if ($accountId === '' || !self::ready()) {
            return [];
        }
        $rows = Db::get()->all(
            "SELECT b.cluster, b.character_id, b.power, b.level, b.ap, b.playtime, b.mounts, b.league_id, b.last_login, b.captured_at,
                    l.power AS l_power, l.level AS l_level, l.ap AS l_ap, l.playtime AS l_playtime, l.mounts AS l_mounts,
                    l.league_id AS l_league_id, l.last_login AS l_last_login, l.captured_at AS l_captured_at
               FROM char_snapshots b
               JOIN char_snapshots l ON l.cluster = b.cluster AND l.kind = 'latest' AND l.period = '' AND l.character_id = b.character_id
              WHERE b.account_id = ? AND b.kind = ? AND b.period = ?",
            [$accountId, $kind, $period]
        );
        return array_map(static fn ($r) => self::pair($r), $rows);
    }

    /**
     * Every character of a server with its baseline and end values for a period (contests, guild goals). For a finished
     * period the end is the next period's baseline when the character has one, else its latest values.
     * @return list<array{cluster: int, character_id: string, account_id: string, base: array, end: array}>
     */
    public static function forCluster(int $cluster, string $kind, string $period): array
    {
        if (!self::ready()) {
            return [];
        }
        $over = self::end($kind, $period) <= time();
        $next = $over ? self::key($kind, self::end($kind, $period)) : '';
        $rows = Db::get()->all(
            "SELECT b.cluster, b.character_id, b.account_id, b.power, b.level, b.ap, b.playtime, b.mounts, b.league_id, b.last_login, b.captured_at,
                    COALESCE(n.power, l.power) AS l_power, COALESCE(n.level, l.level) AS l_level, COALESCE(n.ap, l.ap) AS l_ap,
                    COALESCE(n.playtime, l.playtime) AS l_playtime, COALESCE(n.mounts, l.mounts) AS l_mounts,
                    COALESCE(n.league_id, l.league_id) AS l_league_id, COALESCE(n.last_login, l.last_login) AS l_last_login,
                    COALESCE(n.captured_at, l.captured_at) AS l_captured_at
               FROM char_snapshots b
               JOIN char_snapshots l ON l.cluster = b.cluster AND l.kind = 'latest' AND l.period = '' AND l.character_id = b.character_id
               LEFT JOIN char_snapshots n ON n.cluster = b.cluster AND n.kind = b.kind AND n.period = ? AND n.character_id = b.character_id
              WHERE b.cluster = ? AND b.kind = ? AND b.period = ?",
            [$next, $cluster, $kind, $period]
        );
        return array_map(static fn ($r) => self::pair($r) + ['account_id' => (string) $r['account_id']], $rows);
    }

    /** Growth of one field between the baseline and the end values (never negative). */
    public static function gain(array $pair, string $field): int
    {
        return max(0, (int) ($pair['end'][$field] ?? 0) - (int) ($pair['base'][$field] ?? 0));
    }

    /**
     * Days of a week on which one of the account's characters was in the game, from the last-login times kept in the
     * week's day baselines and the latest values (one snapshot an hour, so every day with a login is seen).
     */
    public static function loginDays(string $accountId, string $week): int
    {
        if ($accountId === '' || !self::ready()) {
            return 0;
        }
        $start = self::start('week', $week);
        $end = self::end('week', $week);
        $times = array_map('intval', array_column(Db::get()->all(
            "SELECT last_login FROM char_snapshots WHERE account_id = ? AND last_login >= ? AND last_login < ?
                AND ((kind = 'day' AND captured_at >= ?) OR kind = 'latest')",
            [$accountId, $start, $end, date('Y-m-d H:i:s', $start)]
        ), 'last_login'));
        return count(array_unique(array_map(static fn ($t) => self::dayKey($t), $times)));
    }

    private static function pair(array $r): array
    {
        $base = $end = [];
        foreach ([...self::FIELDS, 'league_id', 'last_login', 'captured_at'] as $f) {
            $base[$f] = $r[$f];
            $end[$f] = $r['l_' . $f];
        }
        return ['cluster' => (int) $r['cluster'], 'character_id' => (string) $r['character_id'], 'base' => $base, 'end' => $end];
    }

    /** One batch: latest rows replaced, day / week baselines inserted only the first time in the period. */
    private static function flush(Db $db, int $cluster, array $rows, string $day, string $week, string $at): int
    {
        $values = [];
        $params = [];
        foreach ($rows as $r) {
            foreach ([['latest', ''], ['day', $day], ['week', $week]] as [$kind, $period]) {
                $values[] = '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                array_push($params, $cluster, $kind, $period, $r[0], $r[1], $r[2], $r[3], $r[4], $r[5], $r[6], $r[7], $r[8], $at);
            }
        }
        // kind = 'latest' takes the new values; a day / week baseline keeps the first ones (IF on the kind of the row).
        $keep = static fn (string $f): string => "$f = IF(kind = 'latest', VALUES($f), $f)";
        $db->exec(
            'INSERT INTO char_snapshots (cluster, kind, period, character_id, account_id, power, level, ap, playtime, mounts, league_id, last_login, captured_at)
             VALUES ' . implode(', ', $values) . '
             ON DUPLICATE KEY UPDATE ' . implode(', ', array_map($keep, ['account_id', 'power', 'level', 'ap', 'playtime', 'mounts', 'league_id', 'last_login', 'captured_at'])),
            $params
        );
        return count($rows);
    }

    private static function kyiv(?int $ts): DateTimeImmutable
    {
        return (new DateTimeImmutable('@' . ($ts ?? time())))->setTimezone(new DateTimeZone(self::TZ));
    }
}
