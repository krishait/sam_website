<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;

/**
 * Extra lists from the game's `db` tool (mounts, runes, gems, items...), sent by tools/game_export_roles.sh next to
 * the character list (EXTRA setting there). They are kept as they come, gzipped, one latest file per server and
 * kind, and shown in admin → Game (size, time, first lines). Mounts and the equipped items (listrolemount, listrolegem) feed GameRankings.
 */
final class GameExports
{
    public const KINDS = ['listrolemount', 'listrolerune', 'listrolegem', 'listroleitem', 'listroleequipsoul', 'listroleproperty'];
    private const MAX_BYTES = 200 * 1024 * 1024; // unpacked

    public static function store(int $cluster, string $kind, string $gz): int
    {
        // The lists the site knows, and any other list of the db tool (listleague, listleaguename, ...): kept as they
        // are for Admin → Game until the site uses them. The name only ever becomes part of a file name in game_exports/.
        if ($cluster < 1 || !(in_array($kind, self::KINDS, true) || preg_match('/^list[a-z_]{2,40}$/', $kind))) {
            throw new RuntimeException('bad cluster or kind');
        }
        $text = @gzdecode($gz, self::MAX_BYTES);
        if ($text === false) {
            throw new RuntimeException('body is not gzip (or bigger than 200 MB unpacked)');
        }
        $file = self::path($cluster, $kind);
        if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0775, true)) {
            throw new RuntimeException('cannot create ' . dirname($file));
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $gz) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException('cannot write ' . $file);
        }
        if (in_array($kind, ['listrolemount', 'listrolegem', 'listroleitem', 'listroleequipsoul'], true)) {
            GameRankings::rebuild($cluster);
        }
        if (in_array($kind, ['listleague', 'listleaguename', 'listterritory'], true)) {
            try {
                Guilds::rebuild($cluster); // guild names (members come with the role list)
            } catch (\Throwable $e) {
                error_log('guilds rebuild cluster ' . $cluster . ': ' . $e->getMessage()); // the list itself is stored
            }
            if ($kind === 'listterritory') {
                Predictions::resolveDue(); // the first territory export after a guild war resolves its predictions
            }
        }
        return substr_count($text, "\n");
    }

    /** @return list<array{cluster: int, kind: string, at: int, bytes: int, head: list<string>}> */
    public static function all(int $headLines = 12): array
    {
        $out = [];
        foreach (glob(dirname(self::path(1, 'x')) . '/c*-*.txt.gz') ?: [] as $f) {
            if (!preg_match('/c(\d+)-(\w+)\.txt\.gz$/', $f, $m)) {
                continue;
            }
            $head = [];
            $h = @gzopen($f, 'rb');
            while ($h && $m[2] !== 'listterritory' && count($head) < $headLines && ($line = gzgets($h, 2000)) !== false) { // listterritory: a binary table file
                $head[] = rtrim(mb_convert_encoding($line, 'UTF-8', 'UTF-8'));
            }
            if ($h) {
                gzclose($h);
            }
            $out[] = ['cluster' => (int) $m[1], 'kind' => $m[2], 'at' => (int) filemtime($f), 'bytes' => (int) filesize($f), 'head' => $head];
        }
        usort($out, static fn ($a, $b) => [$a['cluster'], $a['kind']] <=> [$b['cluster'], $b['kind']]);
        return $out;
    }

    public static function path(int $cluster, string $kind): string
    {
        return BASE_PATH . '/storage/data/game_exports/c' . $cluster . '-' . $kind . '.txt.gz';
    }
}
