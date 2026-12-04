<?php
declare(strict_types=1);

// New servers' own B-Coins (Admin → Сервери): when a server's «new» period ends, what is left in its wallet moves into
// the common B-Coins at its merge rate (players get a bell message). Once a day is enough, crontab:
//   20 4 * * *  php /path/to/sam_v3/cron/server_wallets.php >> /path/to/sam_v3/storage/logs/cron.log 2>&1

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

foreach (\Sam\Domain\Servers::mergeDue() as $id => $r) {
    echo date('Y-m-d H:i:s') . " server $id wallet merged: {$r['accounts']} accounts, {$r['moved']} BC -> {$r['credited']} common BC" . PHP_EOL;
}
