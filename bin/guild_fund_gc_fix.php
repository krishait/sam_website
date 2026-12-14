<?php
declare(strict_types=1);

// «Фонд порівну»: pays the difference to accounts whose share was split between «linked» accounts (twin groups)
// in past payouts — e.g. when chained logins linked strangers into one big group (fixed: such groups no longer link).
//   php bin/guild_fund_gc_fix.php                         list: payout, guild, account, got, full share, difference
//   php bin/guild_fund_gc_fix.php --payout=12             only payout 12 (or --guild=<league id>, --user=<site id>)
//   php bin/guild_fund_gc_fix.php --min-group=6 ...       only shares split between 6+ accounts (the big, chained groups)
//   php bin/guild_fund_gc_fix.php ... --execute           credit the difference in B-Coins (common): signed balance,
//                                                         bonus ledger, notification, admin journal. Safe to run again:
//                                                         a fixed share is recorded as the full one.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use Sam\Core\Db;
use Sam\Repo\BalanceRepo;

$o = getopt('', ['payout:', 'guild:', 'user:', 'min-group:', 'execute']);
$db = Db::get();
$where = ['s.amount < p.share'];
$args = [];
foreach (['payout' => 'p.id', 'guild' => 'p.league_id', 'user' => 's.user_id'] as $k => $col) {
    if (isset($o[$k])) {
        $where[] = "$col = ?";
        $args[] = (string) $o[$k];
    }
}
$rows = $db->all('SELECT p.id AS payout, p.server_id, p.league_id, p.share, p.created_at, s.user_id, s.amount, u.username
    FROM guild_fund_gc_shares s JOIN guild_fund_gc_payouts p ON p.id = s.payout_id LEFT JOIN user u ON u.id = s.user_id
    WHERE ' . implode(' AND ', $where) . ' ORDER BY p.id, s.user_id', $args);
$minGroup = max(0, (int) ($o['min-group'] ?? 0));
if ($minGroup > 1) { // the group size is not stored: a share split k ways gave floor(share / k)
    $rows = array_values(array_filter($rows, static fn (array $r): bool => (int) $r['amount'] < intdiv((int) $r['share'], $minGroup - 1)));
}
$total = 0;
foreach ($rows as $r) {
    $diff = (int) $r['share'] - (int) $r['amount'];
    $total += $diff;
    $guild = (string) (\Sam\Domain\Guilds::find((int) $r['server_id'], (string) $r['league_id'])['name'] ?? $r['league_id']);
    printf("payout %-5d %s  %-20s  #%-6d %-20s got %6d  share %6d  +%d\n", $r['payout'], substr((string) $r['created_at'], 0, 16), $guild,
        $r['user_id'], (string) ($r['username'] ?? ''), $r['amount'], $r['share'], $diff);
}
echo count($rows) . " shares, difference in all: $total BC" . (isset($o['execute']) ? '' : ' (list only; add --execute to credit)') . "\n";
if (!isset($o['execute']) || $rows === []) {
    exit;
}
$common = \Sam\Domain\Servers::common();
$done = 0;
foreach ($rows as $r) {
    $diff = (int) $r['share'] - (int) $r['amount'];
    $ok = $db->transaction(static function (Db $db) use ($r, $diff, $common): bool {
        if ($db->exec('UPDATE guild_fund_gc_shares SET amount = ? WHERE payout_id = ? AND user_id = ? AND amount = ?',
            [(int) $r['share'], (int) $r['payout'], (int) $r['user_id'], (int) $r['amount']]) !== 1) {
            return false; // fixed meanwhile
        }
        BalanceRepo::change($db, (int) $r['user_id'], $common, $diff);
        \Sam\Domain\BonusLedger::record($db, (int) $r['user_id'], ['type' => 'bcoins', 'amount' => $diff], $common, 'GuildFundGc');
        return true;
    });
    if ($ok) {
        $done++;
        $guild = (string) (\Sam\Domain\Guilds::find((int) $r['server_id'], (string) $r['league_id'])['name'] ?? $r['league_id']);
        \Sam\Domain\Notifications::notify((int) $r['user_id'], 'success', 'gfgc.notify_fix', ['n' => $diff, 'guild' => $guild], '/cabinet/guild-rewards#fund');
    }
}
\Sam\Admin\Audit::log('guild_fund_gc_fix', null, ['shares' => $done, 'bc' => $total, 'filter' => array_diff_key($o, ['execute' => 1])]);
echo "credited: $done\n";
