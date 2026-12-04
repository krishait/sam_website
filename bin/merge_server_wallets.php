<?php
declare(strict_types=1);

// B-Coins currencies at a glance, and an explicit merge of one into the common B-Coins (Admin → Сервери).
//   php bin/merge_server_wallets.php                         read only: every currency, accounts, sum, what it is
//   php bin/merge_server_wallets.php --include=srv:7         what merging it would do (dry run)
//   php bin/merge_server_wallets.php --include=srv:7 --apply merge it (its server's rate, else 1:1; re-signed, bell, admin log)
// Nothing is merged without --include. A new server's wallet is merged by cron/server_wallets.php when its period ends.
// Legacy balances (coins2..coins5 of old servers) are not merged: see bin/clear_legacy_balances.php.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use Sam\Core\Db;
use Sam\Domain\LegacyBalances;
use Sam\Domain\Servers;
use Sam\Repo\BalanceRepo;

$opt = getopt('', ['include:', 'apply']);
$include = isset($opt['include']) ? (array) $opt['include'] : [];
$apply = isset($opt['apply']);
$common = Servers::common();
echo "Common B-Coins: $common\n\n";
foreach (Db::get()->all("SELECT currency_type AS c, COUNT(*) AS n, COALESCE(SUM(balance), 0) AS sum FROM user_balances WHERE balance > 0 AND currency_type <> 'goldcoins' GROUP BY currency_type ORDER BY currency_type") as $t) {
    $c = (string) $t['c'];
    $sid = Servers::walletServer($c);
    $what = match (true) {
        $c === $common => 'the common balance',
        in_array($c, Servers::activeColumns(), true) => 'wallet of NEW server ' . $sid . ' ' . (Servers::get($sid)['name'] ?? ''),
        default => 'legacy: not used, not merged',
    };
    printf("%-10s %6d accounts %16s BC   %s\n", $c, (int) $t['n'], number_format((int) $t['sum'], 0, '.', ' '), $what);
}
foreach ($include as $col) {
    echo "\n$col: ";
    if ($col === $common || $col === 'goldcoins' || !BalanceRepo::valid($col) || LegacyBalances::isLegacy($col) && Servers::walletServer($col) === null) {
        echo "not merged (the common balance, G-Coins, unknown, or a legacy balance: use bin/clear_legacy_balances.php).\n";
        continue;
    }
    $s = Servers::get((int) Servers::walletServer($col));
    if (!$apply) {
        echo "would move into $common at " . ($s['merge_rate'] ?? 1) . " (dry run). Add --apply to do it.\n";
        continue;
    }
    $r = Servers::mergeColumn($col, $s !== null ? (float) $s['merge_rate'] : 1.0, $s !== null ? $s['name'] : $col);
    \Sam\Admin\Audit::log('server_merge', null, ['column' => $col, 'into' => $common, 'by' => 'bin/merge_server_wallets.php'] + $r);
    echo "moved {$r['accounts']} accounts, {$r['moved']} BC -> {$r['credited']} $common\n";
}
