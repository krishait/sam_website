<?php
declare(strict_types=1);

// New server launch (Admin → Новий сервер): after the launch time tells every pre-registered account (site notification,
// and an email when the campaign has «email» ticked). Small batches, so it can run often. Crontab, every 5 minutes:
//   */5 * * * *  php /path/to/sam_v3/cron/launch.php
// Without cron the home page still sends the site notifications in small batches (not the emails).

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

set_time_limit(280);
$r = \Sam\Domain\ServerLaunch::notifyDue((int) ($argv[1] ?? 2000), true);
echo date('Y-m-d H:i:s') . ' launch: notified ' . $r['notified'] . ', emailed ' . $r['emailed'] . PHP_EOL;
