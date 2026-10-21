<?php
declare(strict_types=1);

// Imports a game role list into the site's `characters` table (when the site can read the file directly).
//   php bin/import_roles.php <ServerClusterId> <listrole.csv[.gz]>
// The file comes from the game server: ./db gamesys.conf listrole > listrole.csv (see tools/game_export_roles.sh).

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

[$_, $cluster, $file] = $argv + [null, null, null];
if (!ctype_digit((string) $cluster) || !is_file((string) $file)) {
    fwrite(STDERR, "usage: php bin/import_roles.php <ServerClusterId> <listrole.csv[.gz]>\n");
    exit(1);
}
$t = microtime(true);
$r = \Sam\Domain\RoleImport::import((int) $cluster, (string) file_get_contents($file));
printf("%s cluster %d: rows %d, imported %d, deleted in game %d, removed from site %d, skipped %d%s, %.1f s\n",
    date('Y-m-d H:i:s'), $cluster, $r['rows'], $r['imported'], $r['deleted_in_game'], $r['removed'], $r['skipped'],
    $r['removal_skipped'] ? ' (file looks incomplete: nothing removed)' : '', microtime(true) - $t);
if (!empty($r['backup'])) {
    echo "removed rows saved to storage/data/removed_characters/{$r['backup']}\n";
}
