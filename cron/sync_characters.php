<?php
declare(strict_types=1);

// Refreshes the characters of accounts that used the site in the last 14 days from the game servers
// (IWEB GetAccCharList / GetChar, read-only): the game client no longer sends this data itself.
//   */30 * * * *  php /path/to/sam_v3/cron/sync_characters.php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

$r = \Sam\Domain\CharacterSync::syncActive();
echo date('Y-m-d H:i:s') . " characters: accounts {$r['accounts']}, added {$r['added']}, updated {$r['updated']}, removed {$r['removed']}, server answers missing {$r['failed']}" . PHP_EOL;
