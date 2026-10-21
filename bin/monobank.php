<?php
declare(strict_types=1);

// Monobank setup helper (needs topup.monobank.token in config.php):
//   php bin/monobank.php jars                    - your jars with their ids (copy the id into topup.monobank.jar_id)
//   php bin/monobank.php webhook https://…/api/monobank/webhook   - make Monobank call the site on new payments
//   php bin/monobank.php webhook ""              - switch the webhook off
//   php bin/monobank.php check                   - which jar the site reads (resolves the link once)
//   php bin/monobank.php code <user id>          - the payment code a player sees

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use Sam\Domain\Monobank;

[$_, $cmd, $arg] = $argv + [null, '', null];
try {
    switch ($cmd) {
        case 'jars':
            foreach (Monobank::jars() as $j) {
                $send = preg_replace('~^jar/~', '', (string) ($j['sendId'] ?? ''));
                printf("id %s  sendId %s  %-30s  balance %.2f  link https://send.monobank.ua/jar/%s\n", $j['id'] ?? '?', $send, $j['title'] ?? '', ((int) ($j['balance'] ?? 0)) / 100, $send);
            }
            break;
        case 'check':
            // Which jar the site will read (resolves the link / jar_id once and remembers it).
            echo 'jar id: ', Monobank::jarId(), "\n";
            break;
        case 'webhook':
            Monobank::setWebhook((string) $arg);
            echo $arg ? "webhook set to $arg\n" : "webhook removed\n";
            break;
        case 'code':
            echo Monobank::codeFor((int) $arg), "\n";
            break;
        default:
            fwrite(STDERR, "usage: php bin/monobank.php jars | check | webhook <url> | code <user id>\n");
            exit(1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
