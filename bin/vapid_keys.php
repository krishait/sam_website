<?php
declare(strict_types=1);

// Makes the key pair for web push (VAPID) once. Run on the server, then paste the printed block into
// config/config.php, inside the returned array (never into git):   php bin/vapid_keys.php
// Changing the keys later means every player has to turn push on again.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

$k = \Sam\Domain\WebPush::newKeys();
$url = (string) (\Sam\Core\Config::get('app.url') ?: 'https://snmo.fun');
// One line per value (the PEM with \n inside a double-quoted string): safe to paste in any editor.
echo "Paste this inside the array of config/config.php; the line before it must end with a comma:\n\n";
echo "    'push' => [\n";
echo "        'public_key' => '" . $k['public_key'] . "',\n";
echo "        'private_key' => \"" . str_replace("\n", '\n', trim($k['private_key'])) . "\",\n";
echo "        'subject' => '" . $url . "',\n";
echo "    ],\n";
