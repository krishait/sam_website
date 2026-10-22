<?php
declare(strict_types=1);

// Players online for the home page: asks every game server (IWEB AllLineRoleNum, read-only) and keeps the counts
// and today's peak in storage/cache/online.json. Run every 5 minutes, crontab:
//   */5 * * * *  php /path/to/sam_v3/cron/online.php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

$parts = [];
foreach (\Sam\Domain\Online::sample() as $id => $n) {
    $parts[] = $id . '=' . ($n ?? 'no answer');
}
echo date('Y-m-d H:i:s') . ' online: ' . implode(', ', $parts) . PHP_EOL;
