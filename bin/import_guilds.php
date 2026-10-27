<?php
declare(strict_types=1);

// Builds the guilds of a server (rating tab, guild pages, guild tags) without waiting for the next hourly export,
// and says what it found. Run it as the web user, so the site can update the files later:
//   sudo -u www php bin/import_guilds.php <ServerClusterId> [listrole.csv[.gz]]
// With a role list file: takes the guild members from it (league_* columns). Without: uses the role list the site kept
// from its last role import (if any), else only the guild lists (guilds with their member count, no members until the
// next role export). Then joins the guild lists listleague / listleaguename.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use Sam\Domain\GameExports;
use Sam\Domain\Guilds;

[$_, $cluster, $file] = $argv + [null, null, null];
if (!ctype_digit((string) $cluster) || ($file !== null && !is_file($file))) {
    fwrite(STDERR, "usage: php bin/import_guilds.php <ServerClusterId> [listrole.csv[.gz]]\n");
    exit(1);
}
$cluster = (int) $cluster;
$user = function_exists('posix_geteuid') && function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '?') : get_current_user();
echo "running as: $user", $user === 'root' ? '  (!) better as the web user: sudo -u www php bin/import_guilds.php ...' : '', "\n";

$dir = dirname(GameExports::path($cluster, 'x'));
echo "exports folder: $dir\n";
foreach (['listrole', 'listleague', 'listleaguename'] as $kind) {
    $f = GameExports::path($cluster, $kind);
    echo sprintf('  %-15s %s', $kind, is_file($f) ? date('Y-m-d H:i', (int) filemtime($f)) . ', ' . number_format((int) filesize($f) / 1024, 0, '.', ' ') . ' KB' : 'missing'), "\n";
    if ($kind !== 'listrole' && is_file($f) && ($h = gzopen($f, 'rb'))) {
        for ($i = 0; $i < 2 && ($line = gzgets($h, 300)) !== false; $i++) {
            echo '      ', rtrim(mb_check_encoding($line, 'UTF-8') ? $line : mb_convert_encoding($line, 'UTF-8', 'GB18030')), "\n"; // header + first row
        }
        gzclose($h);
    }
}
$other = array_map('basename', glob($dir . '/c*-list*.txt.gz') ?: []);
echo '  all files: ', $other ? implode(' ', $other) : '(none)', "\n";

$file ??= is_file(GameExports::path($cluster, 'listrole')) ? GameExports::path($cluster, 'listrole') : null;
try {
    if ($file !== null) {
        $csv = (string) file_get_contents($file);
        $n = Guilds::importMembers($cluster, $csv);
        echo "role list $file: ", $n < 0 ? "no guild columns (league_id) - members unchanged\n" : "$n guild members\n";
        $s = \Sam\Domain\RoleStats::import($cluster, $csv);
        echo $s < 0 ? "no fight_value column: cabinet card extras unchanged\n" : "cabinet card extras: $s characters\n";
    } else {
        echo "no role list: guilds come from the guild lists only (members with the next role export)\n";
    }
    $guilds = Guilds::rebuild($cluster);
} catch (\Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
$s = Guilds::status($cluster);
$out = BASE_PATH . '/storage/data/guilds';
printf("result: %d guilds, %d members%s\nwritten to: %s (%s)\n", $guilds, $s['members'],
    $s['members_at'] ? ' (members from ' . date('Y-m-d H:i', $s['members_at']) . ')' : '', $out, is_writable($out) ? 'writable' : 'NOT writable');
if ($guilds === 0) {
    echo "nothing to show: no listleague with live guilds and no role list with league_id - check the exports above\n";
}
