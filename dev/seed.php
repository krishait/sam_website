<?php
declare(strict_types=1);

/*
 * Creates (or resets) a test account in the LOCAL dev database with sample balances,
 * cases and two characters. Refuses to run unless db.name ends with "_dev".
 *
 *   php dev/seed.php <username> <password>
 */

require dirname(__DIR__) . '/bootstrap.php';

use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Repo\BalanceRepo;

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
if (!str_ends_with((string) Config::get('db.name'), '_dev')) {
    fwrite(STDERR, "Refusing to seed: db.name must end with _dev (this is not a dev database).\n");
    exit(1);
}

[$_, $username, $password] = $argv + [null, 'tester', null];
if ($password === null || strlen($password) < 8) {
    fwrite(STDERR, "Usage: php dev/seed.php <username> <password (8+ chars)>\n");
    exit(1);
}

$db = Db::get();
$db->exec('DELETE FROM user WHERE username = ?', [$username]);
$accountId = uniqid();
$db->exec(
    "INSERT INTO user (userId, username, password, email, verified, usertype, lang, premium, premium_until, bonus_svr, trn_date)
     VALUES (?, ?, ?, ?, 1, 1, 'uk', 1, DATE_ADD(NOW(), INTERVAL 20 DAY), 1, DATE_SUB(NOW(), INTERVAL 40 DAY))",
    [$accountId, $username, Auth::hashPassword($password), $username . '@example.test']
);
$id = $db->lastId();

foreach (['goldcoins' => 1250, 'coins' => 3480, 'coins2' => 0, 'coins3' => 0, 'coins4' => 0, 'coins5' => 120] as $currency => $balance) {
    $db->exec(
        'INSERT INTO user_balances (user_id, currency_type, balance, balance_check) VALUES (?, ?, ?, ?)',
        [$id, $currency, $balance, BalanceRepo::sign($id, $currency, $balance)]
    );
}

foreach (['daily' => 2, 'weekly' => 1, 'premium' => 5] as $type => $count) {
    $db->exec('INSERT INTO user_case_status (user_id, case_type, available_count) VALUES (?, ?, ?)', [$id, $type, $count]);
}
$db->exec("INSERT INTO user_case_status (user_id, case_type, available_count, last_opened_at) VALUES (?, 'vip_weekly', 0, DATE_SUB(NOW(), INTERVAL 3 DAY))", [$id]);

$db->exec("INSERT INTO payments (user_id, username, amount, action, created_at) VALUES (?, ?, 650, 'add', NOW())", [$id, $username]);

$chars = [
    ['Ardent', '72', '1584200', 'EU S4 Elysium', '1'],
    ['Lumina', '41', '402115', 'S5 Sanctuary', '5'],
];
foreach ($chars as [$name, $level, $power, $server, $cluster]) {
    $db->exec(
        'INSERT INTO characters (CharacterId, HostPlayerName, CharacterName, HostPlayerLevel, Level, HostPlayerFightPower,
                                 ServerName, ServerClusterId, AccountID, AccountName, LastLoginTime)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [(string) random_int(100000000, 999999999), $name, $name, $level, $level, $power, $server, $cluster, $accountId, $username, (string) (time() - 3600 * random_int(1, 48))]
    );
}

echo "Test account ready: $username (id $id)\n";
