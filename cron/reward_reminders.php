<?php
declare(strict_types=1);

// «Нагорода згорить»: reminds accounts seen on the site lately of rewards that end soon (quests, guild bonuses,
// guild fund). Run every hour, crontab:
//   15 * * * *  php /path/to/sam_v3/cron/reward_reminders.php >> /path/to/sam_v3/storage/logs/cron.log 2>&1

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

$r = \Sam\Domain\RewardReminders::runAll();
echo date('Y-m-d H:i:s') . " reward reminders: {$r['users']} accounts checked, {$r['reminded']} rewards reminded" . PHP_EOL;
