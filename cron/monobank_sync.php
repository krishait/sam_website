<?php
declare(strict_types=1);

// Monobank jar top-ups: reads the jar statement and credits payments that carry a player's code (see Domain/Monobank).
// The webhook and the player's "Check" button do the same at once; this is the safety net.
//   */2 * * * *  php /path/to/sam_v3/cron/monobank_sync.php >> /path/to/sam_v3/storage/logs/cron.log 2>&1

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

if (!\Sam\Domain\Monobank::enabled()) {
    exit; // switched off or not configured: nothing to do, nothing to log
}
$r = \Sam\Domain\Monobank::sync();
if ($r['credited'] > 0 || $r['unmatched'] > 0) {
    echo date('Y-m-d H:i:s') . " monobank: credited {$r['credited']}, without a valid code {$r['unmatched']}" . PHP_EOL;
}
