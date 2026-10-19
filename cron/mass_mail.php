<?php
declare(strict_types=1);

// Sends queued in-game mass mail (created in the admin panel).
// Outside public/. Crontab, every minute (each run works up to ~50 s, a second copy exits at once):
//   * * * * *  php /path/to/sam_v3/cron/mass_mail.php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

set_time_limit(120);
echo date('Y-m-d H:i:s') . ' ' . \Sam\Admin\MassMail::work((int) ($argv[1] ?? 50)) . PHP_EOL;
