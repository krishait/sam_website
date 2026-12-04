<?php
declare(strict_types=1);

// Legacy B-Coins (coins2..coins5 of old servers, or any currency that is not G-Coins, the common B-Coins or a new
// server's wallet): list, clear (backed up to legacy_balances, then 0) or restore. Same as Admin → Сервери.
//   php bin/clear_legacy_balances.php                                 read only: legacy currencies and backups
//   php bin/clear_legacy_balances.php --currency=coins5               what clearing would do (dry run)
//   php bin/clear_legacy_balances.php --currency=coins5 --apply       back up and set to 0
//   php bin/clear_legacy_balances.php --currency=coins5 --restore [--apply]   write the backup back
// G-Coins and the common B-Coins are never touched.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use Sam\Domain\LegacyBalances;
use Sam\Domain\Servers;

$opt = getopt('', ['currency:', 'apply', 'restore']);
$cur = (string) ($opt['currency'] ?? '');
$apply = isset($opt['apply']);
$fmt = static fn (int $n): string => number_format($n, 0, '.', ' ');

echo 'Common B-Coins: ' . Servers::common() . ' (never touched); new servers\' wallets: ' . (implode(', ', array_slice(Servers::activeColumns(), 1)) ?: 'none') . "\n";
if (!LegacyBalances::ready()) {
    echo "Table legacy_balances is missing: run sql_servers_legacy.sql (bin/update.sh does it).\n";
}
$current = LegacyBalances::current();
$backups = LegacyBalances::backups();
echo "\nLegacy balances (not shown, not spent):\n";
foreach ($current as $c => $t) {
    printf("  %-10s %6d accounts %16s BC\n", $c, $t['accounts'], $fmt($t['sum']));
}
if ($current === []) {
    echo "  none\n";
}
echo "Backups (can be restored):\n";
foreach ($backups as $c => $t) {
    printf("  %-10s %6d accounts %16s BC   cleared %s\n", $c, $t['accounts'], $fmt($t['sum']), $t['cleared_at']);
}
if ($backups === []) {
    echo "  none\n";
}
if ($cur === '') {
    exit(0);
}
echo "\n";
if (isset($opt['restore'])) {
    if (!isset($backups[$cur])) {
        fwrite(STDERR, "$cur: no backup to restore.\n");
        exit(1);
    }
    if (!$apply) {
        echo "$cur: would restore {$backups[$cur]['accounts']} accounts, {$fmt($backups[$cur]['sum'])} BC (dry run). Add --apply.\n";
        exit(0);
    }
    $r = LegacyBalances::restore($cur, 'cli');
    echo "$cur: restored {$r['accounts']} accounts, {$fmt($r['sum'])} BC; skipped (balance no longer 0): {$r['skipped']}\n";
    exit(0);
}
if (!LegacyBalances::isLegacy($cur)) {
    fwrite(STDERR, "$cur is G-Coins, the common B-Coins or a new server's wallet: never cleared.\n");
    exit(1);
}
if (!isset($current[$cur])) {
    echo "$cur: nothing to clear.\n";
    exit(0);
}
if (!$apply) {
    echo "$cur: would back up and set to 0: {$current[$cur]['accounts']} accounts, {$fmt($current[$cur]['sum'])} BC (dry run). Add --apply.\n";
    exit(0);
}
if (!LegacyBalances::ready()) {
    exit(1);
}
$r = LegacyBalances::clear($cur, 'cli');
echo "$cur: cleared {$r['accounts']} accounts, {$fmt($r['sum'])} BC (backed up to legacy_balances).\n";
