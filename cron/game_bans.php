<?php
declare(strict_types=1);

// Puts the game-side bans on characters of accounts banned on the site that do not have them yet
// (characters created after the ban, bans given in the old admin). Run every 10 minutes, crontab:
//   */10 * * * *  php /path/to/sam_v3/cron/game_bans.php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

$n = \Sam\Admin\GameBans::sync();
echo date('Y-m-d H:i:s') . ' game bans placed: ' . $n . PHP_EOL;
