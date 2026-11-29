<?php
declare(strict_types=1);

// Balances whose check (sha256 of "user id:currency:balance:security.balance_secret", the same as the old site) does
// not match: «Помилка перевірки балансу». The secret and the check are never changed here.
//
//   php bin/balance_resign.php --check-all                         list every broken row (read only)
//   php bin/balance_resign.php --user=123                          show that account's balances, broken ones marked
//   php bin/balance_resign.php --user=123 --currency=coins         what a repair would write (dry run): the stored value
//   php bin/balance_resign.php --user=123 --currency=coins --value=500   ... or the value you give
//   add --apply to write it (value + fresh check, in one transaction; logged to storage/logs/admin.log as CLI)
//
// The same repair is on the admin player page (Адмінка → Гравці → гравець → Баланси → «Відновити підпис»).

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use Sam\Core\Db;
use Sam\Repo\BalanceRepo;

$opt = getopt('', ['check-all', 'user:', 'currency:', 'value:', 'apply']);
if (isset($opt['check-all'])) {
    $bad = BalanceRepo::invalidRows();
    if ($bad === []) {
        echo "All balances pass the check.\n";
        exit(0);
    }
    foreach ($bad as $r) {
        $name = (string) (Db::get()->value('SELECT username FROM user WHERE id = ?', [$r['user_id']]) ?? '?');
        printf("user %d (%s)  %-10s stored balance %d  CHECK FAILS\n", $r['user_id'], $name, $r['currency'], $r['balance']);
    }
    echo count($bad) . " broken row(s). Repair one: php bin/balance_resign.php --user=ID --currency=X [--value=N] --apply\n";
    exit(1);
}

$userId = (int) ($opt['user'] ?? 0);
$user = $userId > 0 ? Db::get()->one('SELECT id, username FROM user WHERE id = ?', [$userId]) : null;
if ($user === null) {
    fwrite(STDERR, "Usage: --check-all | --user=ID [--currency=X [--value=N] [--apply]]\n");
    exit(2);
}
echo "Account #{$user['id']} {$user['username']}\n";
foreach (BalanceRepo::forUser($userId) as $cur => $b) {
    printf("  %-10s %12d  %s\n", $cur, $b['balance'], $b['valid'] ? 'ok' : 'CHECK FAILS');
}
if (!isset($opt['currency'])) {
    exit(0);
}
$currency = (string) $opt['currency'];
if (!in_array($currency, BalanceRepo::CURRENCIES, true)) {
    fwrite(STDERR, "Unknown currency. One of: " . implode(', ', BalanceRepo::CURRENCIES) . "\n");
    exit(2);
}
$stored = BalanceRepo::forUser($userId)[$currency];
$value = isset($opt['value']) ? (int) $opt['value'] : $stored['balance'];
if ($value < 0) {
    fwrite(STDERR, "The value cannot be negative.\n");
    exit(2);
}
echo "\n$currency: stored {$stored['balance']} (" . ($stored['valid'] ? 'check ok' : 'check fails') . ") -> will write $value with a fresh check\n";
if (!isset($opt['apply'])) {
    echo "Dry run: nothing written. Add --apply to write it.\n";
    exit(0);
}
$r = Db::get()->transaction(static fn (Db $db): array => BalanceRepo::repair($db, $userId, $currency, $value));
\Sam\Admin\Audit::log('balance_repair', ['id' => (int) $user['id'], 'username' => (string) $user['username']],
    ['currency' => $currency, 'old' => $r['old'], 'old_check_ok' => $r['old_valid'], 'new' => $value, 'reason' => 'CLI bin/balance_resign.php']);
echo "Written. $currency = $value, check ok: " . (BalanceRepo::forUser($userId)[$currency]['valid'] ? 'yes' : 'NO') . "\n";
