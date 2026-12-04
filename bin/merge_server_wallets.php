<?php
declare(strict_types=1);

// One-off for the switch to one common B-Coins balance (Admin → Сервери): the B-Coins of servers 2-5 that are not new
// servers move into the common B-Coins ('coins') 1:1 (each server's merge rate). Dry run by default:
//   php bin/merge_server_wallets.php            what would move, per server and account count
//   php bin/merge_server_wallets.php --apply    move it (each account in its own transaction, re-signed, bell message,
//                                               admin log); safe to run again
// Run it after bin/update.sh has created server_settings (sql_servers.sql).

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use Sam\Core\Db;
use Sam\Domain\Servers;

if (!Servers::ready()) {
    fwrite(STDERR, "No server_settings table yet: run bin/update.sh first.\n");
    exit(2);
}
$apply = in_array('--apply', $argv, true);
$names = array_column(Servers::all(), 'name', 'id');
foreach ([2, 3, 4, 5] as $id) {
    $col = 'coins' . $id;
    $t = Db::get()->one('SELECT COUNT(*) AS n, COALESCE(SUM(balance), 0) AS sum FROM user_balances WHERE currency_type = ? AND balance > 0', [$col]);
    $name = $names[$id] ?? 'not in config';
    if ((int) $t['n'] === 0) {
        echo "$col ($name): empty\n";
        continue;
    }
    if (Servers::isNew($id)) {
        echo "$col ($name): a NEW server, its wallet stays until the end of its period ({$t['n']} accounts, {$t['sum']} BC)\n";
        continue;
    }
    if (!isset($names[$id])) {
        echo "$col (server $id is not in config 'servers'): {$t['n']} accounts, {$t['sum']} BC: add it to config first, or leave it\n";
        continue;
    }
    if (!$apply) {
        echo "$col ($name): {$t['n']} accounts, {$t['sum']} BC -> common BC at rate " . Servers::get($id)['merge_rate'] . " (dry run)\n";
        continue;
    }
    $r = Servers::merge($id, true);
    echo "$col ($name): merged {$r['accounts']} accounts, {$r['moved']} BC -> {$r['credited']} common BC\n";
}
if (!$apply) {
    echo "Dry run: nothing changed. Add --apply to move it.\n";
}
