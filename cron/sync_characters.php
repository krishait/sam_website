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

// Names the hourly role export could not convert (fancy Unicode), from the game itself.
$n = \Sam\Domain\CharacterSync::fillMissingNames();
echo date('Y-m-d H:i:s') . " characters: names filled from the game $n" . PHP_EOL;

// G-Coins put into guild funds: pays out the periods that ended (Domain/GuildFundGc).
try {
    $n = \Sam\Domain\GuildFundGc::settle();
    echo date('Y-m-d H:i:s') . " guild fund G-Coins: payouts $n" . PHP_EOL;
} catch (\Throwable $e) {
    \Sam\Core\ErrorHandler::log($e);
    echo date('Y-m-d H:i:s') . ' guild fund G-Coins: ' . $e->getMessage() . PHP_EOL;
}
