<?php
declare(strict_types=1);

// Sends the letters about unread chat messages (Domain\ChatMail): only to accounts that turned them on in the settings,
// only when the message is still unread a few minutes later, at most one per conversation per 30 minutes.
// Outside public/. Crontab, every minute:
//   * * * * *  php /path/to/sam_v3/cron/chat_mail.php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

set_time_limit(120);
echo date('Y-m-d H:i:s') . ' ' . \Sam\Domain\ChatMail::work((int) ($argv[1] ?? 100)) . PHP_EOL;