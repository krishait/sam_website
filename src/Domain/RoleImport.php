<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Config;
use Sam\Core\Db;

/**
 * Imports the game DB's role list (`./db gamesys.conf listrole`, CSV with a header line) into `characters`,
 * so every character is up to date even if its owner never opens the site.
 *
 * Columns used: roleid, accountid, name (GB18030 in the game DB), gender, status (bit 2 = deleted),
 * create_time, delete_time, lastlogin_time, prof, level, fight_value.
 */
final class RoleImport
{
    private const REQUIRED = ['roleid', 'accountid', 'name', 'level'];
    private const MAX_BYTES = 200_000_000;
    private const BATCH = 200;
    /** More missing rows than this share of the cluster's site rows looks like a wrong or partial export: nothing is removed. */
    private const MAX_REMOVE_SHARE = 0.4;

    /**
     * @param string $csv CSV text (gzip is unpacked)
     * @return array{rows: int, imported: int, deleted_in_game: int, removed: int, skipped: int, removal_skipped: bool, backup?: string}
     */
    public static function import(int $cluster, string $csv): array
    {
        $servers = (array) Config::get('servers', []);
        if ($cluster < 1 || $cluster > 1000) {
            throw new RuntimeException('bad cluster');
        }
        if (str_starts_with($csv, "\x1f\x8b")) {
            $csv = (string) @gzdecode($csv, self::MAX_BYTES);
        }
        if ($csv === '' || strlen($csv) > self::MAX_BYTES) {
            throw new RuntimeException('empty or too large');
        }
        $fh = fopen('php://temp', 'w+b');
        fwrite($fh, $csv);
        rewind($fh);
        $head = fgetcsv($fh, 0, ',', '"', '');
        $head = is_array($head) ? array_map(static fn ($h) => strtolower(trim((string) $h)), $head) : [];
        if (array_diff(self::REQUIRED, $head) !== []) {
            throw new RuntimeException('not a listrole file (header: ' . implode(',', array_slice($head, 0, 6)) . ')');
        }
        $col = array_flip($head);
        $db = Db::get();
        // A list much shorter than what the site has is a broken export (the db tool crashed on a bad copy): nothing changes.
        $rows = substr_count(rtrim($csv, "\r\n"), "\n");
        $onSite = (int) $db->value('SELECT COUNT(*) FROM characters WHERE ServerClusterId = ?', [(string) $cluster]);
        if ($onSite >= 20 && $rows < (1 - self::MAX_REMOVE_SHARE) * $onSite) {
            error_log(sprintf('roles import cluster %d refused: %d rows in the file, %d on the site', $cluster, $rows, $onSite));
            throw new RuntimeException(sprintf('looks cut off: %d roles in the file, %d on the site; nothing changed', $rows, $onSite));
        }
        $serverName = (string) ($servers[$cluster] ?? ('#' . $cluster));
        $hasProf = self::hasColumn('Profession');

        $stats = ['rows' => 0, 'imported' => 0, 'deleted_in_game' => 0, 'removed' => 0, 'skipped' => 0, 'removal_skipped' => false];
        $alive = [];
        $lastByAccount = [];
        $deleted = [];
        $batch = [];
        while (($r = fgetcsv($fh, 0, ',', '"', '')) !== false) {
            if (count($r) < count($head)) {
                $stats['skipped']++;
                continue;
            }
            $stats['rows']++;
            $get = static fn (string $k): string => trim((string) ($r[$col[$k] ?? -1] ?? ''));
            $id = $get('roleid');
            $account = $get('accountid');
            if (!preg_match('/^\d{1,20}$/', $id) || !preg_match('/^[\w\-]{1,64}$/', $account)) {
                $stats['skipped']++;
                continue;
            }
            $status = (int) $get('status');
            if (($status & 2) === 2 || $get('delete_time') !== '') {
                $deleted[] = $id;
                $stats['deleted_in_game']++;
                continue;
            }
            $alive[$id] = true;
            $last = $get('lastlogin_time') !== '' ? strtotime($get('lastlogin_time')) : false;
            $lastByAccount[$account] = max($lastByAccount[$account] ?? 0, (int) $last);
            $created = $get('create_time') !== '' ? strtotime($get('create_time')) : false;
            $name = self::name($get('name'));
            $level = (string) (int) $get('level');
            $power = (string) (int) $get('fight_value');
            $row = [
                $id, (string) $cluster, $name, $name, $level, $level, $power, $power,
                $get('gender') === '1' ? '1' : '0', $last ? (string) $last : null, $created ? (string) $created : null, $account, $serverName,
            ];
            if ($hasProf) {
                $row[] = (int) $get('prof');
            }
            $batch[] = $row;
            if (count($batch) >= self::BATCH) {
                $stats['imported'] += self::flush($db, $batch, $hasProf);
                $batch = [];
            }
        }
        fclose($fh);
        if ($batch) {
            $stats['imported'] += self::flush($db, $batch, $hasProf);
        }

        // Removal only ever touches rows of THIS cluster (key is CharacterId + ServerClusterId), and only when the
        // file looks complete: a cut-off export must not wipe the table. Every removed row is saved first as an
        // INSERT IGNORE file in storage/data/removed_characters/, so it can be put back with one SQL import.
        $existing = array_column($db->all('SELECT CharacterId FROM characters WHERE ServerClusterId = ?', [(string) $cluster]), 'CharacterId');
        $missing = array_values(array_filter($existing, static fn ($id) => !isset($alive[(string) $id])));
        $remove = $deleted;
        if ($missing) {
            if (count($alive) >= 0.5 * count($existing) && count($missing) <= self::MAX_REMOVE_SHARE * count($existing)) {
                $remove = array_merge($remove, $missing);
            } else {
                $stats['removal_skipped'] = true;
            }
        }
        $remove = array_values(array_unique(array_map('strval', $remove)));
        if ($remove) {
            $stats['backup'] = self::backupRows($db, $cluster, $remove);
            foreach (array_chunk($remove, 500) as $chunk) {
                $in = implode(',', array_fill(0, count($chunk), '?'));
                $stats['removed'] += $db->exec("DELETE FROM characters WHERE ServerClusterId = ? AND CharacterId IN ($in)", [(string) $cluster, ...$chunk]);
            }
        }
        try {
            $stats['guild_members'] = Guilds::importMembers($cluster, $csv); // the same list has the guild columns
        } catch (\Throwable $e) {
            error_log('guilds import cluster ' . $cluster . ': ' . $e->getMessage()); // never fails the role import
        }
        try {
            $stats['role_stats'] = RoleStats::import($cluster, $csv); // and the cabinet cards' extra values
        } catch (\Throwable $e) {
            error_log('role stats import cluster ' . $cluster . ': ' . $e->getMessage());
        }
        try {
            $stats['snapshots'] = Snapshots::record($cluster, $csv); // progress for quests, contests and guild goals
            Contests::freezeDue(); // the first import of a new week freezes last week's contest results
            RatingRewards::freezeDue(); // and last week's rating standings (rating rewards)
        } catch (\Throwable $e) {
            error_log('snapshots cluster ' . $cluster . ': ' . $e->getMessage());
        }
        try {
            Comeback::record($lastByAccount); // a login after a long break is a return (welcome-back gift)
        } catch (\Throwable $e) {
            error_log('comeback cluster ' . $cluster . ': ' . $e->getMessage());
        }
        Predictions::resolveDue(); // the first import after a guild war resolves its predictions (never throws)
        return $stats;
    }

    /** Saves the rows about to be removed as INSERT IGNORE statements; returns the file name ('' if none matched). */
    private static function backupRows(Db $db, int $cluster, array $ids): string
    {
        $dir = BASE_PATH . '/storage/data/removed_characters';
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new RuntimeException('cannot create ' . $dir);
        }
        $sql = '';
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach ($db->all("SELECT * FROM characters WHERE ServerClusterId = ? AND CharacterId IN ($in)", [(string) $cluster, ...$chunk]) as $row) {
                unset($row['Password']); // legacy plaintext column: never copied anywhere
                $vals = array_map(static fn ($v) => $v === null ? 'NULL'
                    : "'" . strtr((string) $v, ['\\' => '\\\\', "'" => "\\'", "\0" => '\\0', "\n" => '\\n', "\r" => '\\r', "\x1a" => '\\Z']) . "'", $row);
                $sql .= 'INSERT IGNORE INTO characters (`' . implode('`,`', array_keys($row)) . '`) VALUES (' . implode(',', $vals) . ");\n";
            }
        }
        if ($sql === '') {
            return '';
        }
        $file = 'cluster' . $cluster . '-' . date('Ymd-His') . '.sql';
        if (file_put_contents($dir . '/' . $file, "SET NAMES utf8mb4;\n" . $sql, LOCK_EX) === false) {
            throw new RuntimeException('cannot write backup ' . $file);
        }
        return $file;
    }

    /**
     * Character names are GB18030 in the game DB (also for Cyrillic); plain UTF-8 is kept as it is. Only control
     * characters are dropped: "fancy font" names are often made of private-use characters (\p{Co}), which the
     * game shows with its own font, so they must stay (the old \p{C} filter emptied such names).
     */
    public static function name(string $raw): string
    {
        $name = mb_check_encoding($raw, 'UTF-8') ? $raw : (string) @mb_convert_encoding($raw, 'UTF-8', 'GB18030');
        return mb_substr(trim(preg_replace('/[\p{Cc}\p{Cs}]/u', '', $name) ?? ''), 0, 60);
    }

    private static function flush(Db $db, array $rows, bool $hasProf): int
    {
        $cols = 'CharacterId, ServerClusterId, HostPlayerName, CharacterName, HostPlayerLevel, Level, HostPlayerFightPower, CharacterBattleVallue,
            Gender, LastLoginTime, CreateTime, AccountID, ServerName' . ($hasProf ? ', Profession' : '');
        $n = $hasProf ? 14 : 13;
        $place = '(' . implode(',', array_fill(0, $n, '?')) . ')';
        // An empty name from the export (one the db tool could not convert) never replaces a known one.
        $update = 'HostPlayerName = IF(VALUES(HostPlayerName) = \'\', HostPlayerName, VALUES(HostPlayerName)),
            CharacterName = IF(VALUES(HostPlayerName) = \'\', CharacterName, VALUES(HostPlayerName)), HostPlayerLevel = VALUES(HostPlayerLevel),
            Level = VALUES(HostPlayerLevel), HostPlayerFightPower = VALUES(HostPlayerFightPower), CharacterBattleVallue = VALUES(HostPlayerFightPower),
            Gender = VALUES(Gender), LastLoginTime = COALESCE(VALUES(LastLoginTime), LastLoginTime), CreateTime = COALESCE(VALUES(CreateTime), CreateTime),
            AccountID = VALUES(AccountID), ServerName = VALUES(ServerName)' . ($hasProf ? ', Profession = VALUES(Profession)' : '');
        $db->exec(
            "INSERT INTO characters ($cols) VALUES " . implode(',', array_fill(0, count($rows), $place)) . " ON DUPLICATE KEY UPDATE $update",
            array_merge(...$rows)
        );
        return count($rows);
    }

    private static function hasColumn(string $name): bool
    {
        return Db::get()->value(
            'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['characters', $name]
        ) !== null;
    }
}
