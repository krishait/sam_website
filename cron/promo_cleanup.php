<?php
declare(strict_types=1);

// Deletes used-up personal BNS- promo codes (one-time top-up / review bonuses); gift_logs keeps the history.
// The site removes a BNS- code at once when it is activated on the site; this catches codes used in the game.
//   0 4 * * *  php /path/to/sam_v3/cron/promo_cleanup.php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

echo date('Y-m-d H:i:s') . ' used BNS- codes deleted: ' . \Sam\Domain\Promo::purgeUsedPersonal() . PHP_EOL;
