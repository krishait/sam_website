<?php
declare(strict_types=1);

// Builds the guilds of a server (rating tab, guild pages, guild tags) without waiting for the next hourly export.
//   php bin/import_guilds.php <ServerClusterId> [listrole.csv[.gz]]
// With a role list file: takes the guild members from it (league_* columns), then joins the stored guild lists.
// Without: rebuilds from what is stored (members of the last role import + listleague / listleaguename exports).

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
if ($file !== null) {
    $n = Guilds::importMembers($cluster, (string) file_get_contents($file));
    echo $n < 0 ? "the file has no guild columns (league_id): nothing changed\n" : "guild members in the file: $n\n";
}
$guilds = Guilds::rebuild($cluster);
$s = Guilds::status($cluster);
printf("cluster %d: %d guilds, %d members%s; guild lists: %s\n", $cluster, $guilds, $s['members'],
    $s['members_at'] ? ' (members from ' . date('Y-m-d H:i', $s['members_at']) . ')' : ' (no members yet: they come with the next role export, or pass a listrole file)',
    implode(', ', array_map(static fn ($k) => $k . (is_file(GameExports::path($cluster, $k)) ? ' ' . date('Y-m-d H:i', (int) filemtime(GameExports::path($cluster, $k))) : ' missing'), ['listleague', 'listleaguename'])));
