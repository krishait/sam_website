<?php
declare(strict_types=1);

// Inventory «Відправити вибране»: sends the queued stacks (Domain/SendQueue.php). Every minute, crontab:
//   * * * * *  php /path/to/sam_v3/cron/send_queue.php >> /path/to/sam_v3/storage/logs/cron.log 2>&1
// The site also starts it right after a player queues items, so the cron is the safety net (closed tab, restart).

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

$n = \Sam\Domain\SendQueue::process(55);
if ($n > 0) {
    echo date('Y-m-d H:i:s') . " send queue: $n rows sent" . PHP_EOL;
}
