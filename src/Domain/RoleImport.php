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

    /**
     * @param string $csv CSV text (gzip is unpacked)
     * @return array{rows: int, imported: int, deleted_in_game: int, removed: int, skipped: int, removal_skipped: bool}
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
        $serverName = (string) ($servers[$cluster] ?? ('#' . $cluster));
        $hasProf = self::hasColumn('Profession');

        $stats = ['rows' => 0, 'imported' => 0, 'deleted_in_game' => 0, 'removed' => 0, 'skipped' => 0, 'removal_skipped' => false];
        $alive = [];
        $deleted = [];
        $batch = [];
        $db = Db::get();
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

        // Deleted in the game: gone from the site too.
        foreach (array_chunk($deleted, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            $stats['removed'] += $db->exec("DELETE FROM characters WHERE ServerClusterId = ? AND CharacterId IN ($in)", [(string) $cluster, ...$chunk]);
        }
        // Not in the list at all: removed only if the file looks complete (a cut-off export must not wipe the table).
        $existing = array_column($db->all('SELECT CharacterId FROM characters WHERE ServerClusterId = ?', [(string) $cluster]), 'CharacterId');
        $missing = array_values(array_filter($existing, static fn ($id) => !isset($alive[(string) $id])));
        if ($missing && count($alive) >= 0.5 * count($existing)) {
            foreach (array_chunk($missing, 500) as $chunk) {
                $in = implode(',', array_fill(0, count($chunk), '?'));
                $stats['removed'] += $db->exec("DELETE FROM characters WHERE ServerClusterId = ? AND CharacterId IN ($in)", [(string) $cluster, ...$chunk]);
            }
        } elseif ($missing) {
            $stats['removal_skipped'] = true;
        }
        return $stats;
    }

    /** Character names are GB18030 in the game DB (also for Cyrillic); plain UTF-8 is kept as it is. */
    public static function name(string $raw): string
    {
        $name = mb_check_encoding($raw, 'UTF-8') ? $raw : (string) @mb_convert_encoding($raw, 'UTF-8', 'GB18030');
        return mb_substr(preg_replace('/\p{C}/u', '', $name) ?? '', 0, 60);
    }

    private static function flush(Db $db, array $rows, bool $hasProf): int
    {
        $cols = 'CharacterId, ServerClusterId, HostPlayerName, CharacterName, HostPlayerLevel, Level, HostPlayerFightPower, CharacterBattleVallue,
            Gender, LastLoginTime, CreateTime, AccountID, ServerName' . ($hasProf ? ', Profession' : '');
        $n = $hasProf ? 14 : 13;
        $place = '(' . implode(',', array_fill(0, $n, '?')) . ')';
        $update = 'HostPlayerName = VALUES(HostPlayerName), CharacterName = VALUES(HostPlayerName), HostPlayerLevel = VALUES(HostPlayerLevel),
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
