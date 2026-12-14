<?php
declare(strict_types=1);

// «Фонд порівну»: pays the difference of past payouts to accounts the admin marked «не твін» (Admin → Бонуси гільдій →
// Фонд порівну → Пов'язані акаунти → «Не твін»): their share was split with linked accounts, they get the full share.
// Only marked accounts are ever listed or paid.
//   php bin/guild_fund_gc_fix.php                          list: payout, guild, account, got, full share, difference
//   php bin/guild_fund_gc_fix.php --user=109               only this account (also --payout=ID, --guild=<league id>)
//   php bin/guild_fund_gc_fix.php --user=109 --full --execute   credit the difference in B-Coins (common): signed
//                                                          balance, bonus ledger, notification, admin journal.
//                                                          Safe to run again: a fixed share is recorded as the full one.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use Sam\Core\Db;
use Sam\Repo\BalanceRepo;

$o = getopt('', ['payout:', 'guild:', 'user:', 'full', 'execute']);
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
$free = \Sam\Domain\GuildFundGc::notTwins();
$rows = array_values(array_filter($rows, static fn (array $r): bool => isset($free[(int) $r['user_id']])));
foreach ($rows as &$r) {
    $r['should'] = (int) $r['share'];
}
unset($r);
if (isset($o['execute']) && !isset($o['full'])) {
    fwrite(STDERR, "Add --full to confirm: the marked accounts get the full share.\n");
    exit(1);
}
$total = 0;
foreach ($rows as $r) {
    $diff = (int) $r['should'] - (int) $r['amount'];
    $total += $diff;
    $guild = (string) (\Sam\Domain\Guilds::find((int) $r['server_id'], (string) $r['league_id'])['name'] ?? $r['league_id']);
    printf("payout %-5d %s  %-20s  #%-6d %-20s got %6d  should %6d  (share %d)  +%d\n", $r['payout'], substr((string) $r['created_at'], 0, 16), $guild,
        $r['user_id'], (string) ($r['username'] ?? ''), $r['amount'], $r['should'], $r['share'], $diff);
}
echo count($rows) . " shares of accounts marked «не твін» (" . count($free) . " marked), difference in all: $total BC" . (isset($o['execute']) ? '' : ' (list only; add --execute to credit)') . "\n";
if (!isset($o['execute']) || $rows === []) {
    exit;
}
$common = \Sam\Domain\Servers::common();
$done = 0;
foreach ($rows as $r) {
    $diff = (int) $r['should'] - (int) $r['amount'];
    $ok = $db->transaction(static function (Db $db) use ($r, $diff, $common): bool {
        if ($db->exec('UPDATE guild_fund_gc_shares SET amount = ? WHERE payout_id = ? AND user_id = ? AND amount = ?',
            [(int) $r['should'], (int) $r['payout'], (int) $r['user_id'], (int) $r['amount']]) !== 1) {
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
