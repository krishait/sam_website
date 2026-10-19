<?php
declare(strict_types=1);

// Finishes expired giveaways and starts the next one.
// Outside public/, so it cannot be opened from a browser. Run every few minutes, crontab:
//   */5 * * * *  php /path/to/sam_v3/cron/giveaway.php
// (The top-up page also triggers this; the atomic status switch makes double runs harmless.)

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

$r = \Sam\Domain\Giveaway::processDue();
echo date('Y-m-d H:i:s') . ' ' . ($r ?? 'nothing due') . PHP_EOL;
