<?php
declare(strict_types=1);

// Pre-launch check. Run on the production server before switching traffic:
//   php bin/preflight.php
// Exit code 0 = no blockers. Never prints secrets, only whether they look set.

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/bootstrap.php';

use Sam\Core\Config;
use Sam\Core\Db;

$fail = 0;
$warn = 0;
$line = static function (string $level, string $msg) use (&$fail, &$warn): void {
    if ($level === 'FAIL') {
        $fail++;
    } elseif ($level === 'WARN') {
        $warn++;
    }
    printf("[%s] %s\n", $level, $msg);
};
$set = static fn ($v): bool => is_string($v) ? ($v !== '' && !str_contains($v, 'CHANGE_ME')) : !empty($v);

// --- PHP ---
version_compare(PHP_VERSION, '8.1.0', '>=') ? $line('OK', 'PHP ' . PHP_VERSION) : $line('FAIL', 'PHP 8.1+ required, found ' . PHP_VERSION);
foreach (['mysqli', 'mbstring', 'openssl', 'curl', 'dom', 'gd'] as $ext) {
    extension_loaded($ext) ? $line('OK', "extension $ext") : $line($ext === 'gd' ? 'WARN' : 'FAIL', "extension $ext is not loaded");
}

// --- app ---
Config::get('app.debug') ? $line('FAIL', 'app.debug must be false in production') : $line('OK', 'app.debug is off');
$url = (string) Config::get('app.url');
str_starts_with($url, 'https://') ? $line('OK', "app.url $url") : $line('FAIL', 'app.url must be the public https:// address (used in e-mail and OAuth links)');

// --- secrets ---
$set(Config::get('security.balance_secret')) ? $line('OK', 'security.balance_secret is set') : $line('FAIL', 'security.balance_secret must equal BALANCE_SECRET_KEY of the old site');
Config::get('mail.driver') === 'sendgrid' && $set(Config::get('mail.sendgrid_key'))
    ? $line('OK', 'mail via SendGrid')
    : $line('FAIL', 'mail.driver must be sendgrid with a key (log driver only writes a local file)');
if (Config::get('db.user') === 'root') {
    $line('WARN', 'db.user is root - create a dedicated user with SELECT/INSERT/UPDATE/DELETE on the game DB');
}

// --- databases ---
foreach (['db' => 'game/site DB', 'db_funpay' => 'FunPay orders DB', 'db_sam' => 'promo codes / mass mail DB (sam_db)'] as $key => $name) {
    try {
        $tables = (int) Db::get($key)->value('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()');
        $line('OK', "$name: connected, $tables tables");
    } catch (Throwable $e) {
        $line($key === 'db' ? 'FAIL' : 'WARN', "$name: " . $e->getMessage());
    }
}
try {
    $db = Db::get();
    $sample = $db->one('SELECT user_id, currency_type, balance, balance_check FROM user_balances ORDER BY id LIMIT 1');
    if ($sample) {
        $ok = hash_equals(\Sam\Repo\BalanceRepo::sign((int) $sample['user_id'], (string) $sample['currency_type'], (int) $sample['balance']), (string) $sample['balance_check']);
        $ok ? $line('OK', 'balance_secret matches existing balances') : $line('FAIL', 'balance_secret does NOT match existing balances (every balance would show "check failed")');
    }
    $events = $db->all("SELECT EVENT_NAME, STATUS FROM information_schema.events WHERE EVENT_NAME IN ('DayCaseUpdate', 'WeekCaseUpdate', 'RareCaseUpdate')");
    count($events) === 3 ? $line('OK', 'chest refill events present') : $line('WARN', 'chest refill events (DayCaseUpdate/WeekCaseUpdate/RareCaseUpdate) not visible to this DB user');
    (int) $db->value('SELECT COUNT(*) FROM user WHERE usertype = 2') > 0 ? $line('OK', 'at least one admin account') : $line('WARN', 'no admin account (usertype = 2)');
} catch (Throwable $e) {
    $line('FAIL', 'DB checks: ' . $e->getMessage());
}

// --- payments / social ---
if (Config::get('topup.paypal.enabled')) {
    $mode = Config::get('topup.paypal.mode');
    $mode === 'mock' ? $line('FAIL', 'topup.paypal.mode is mock') : $line($set(Config::get('topup.paypal.client_id')) && $set(Config::get('topup.paypal.secret')) ? 'OK' : 'FAIL', "PayPal mode $mode, keys " . ($set(Config::get('topup.paypal.secret')) ? 'set' : 'MISSING'));
}
Config::get('social.mock') ? $line('FAIL', 'social.mock must be false') : $line('OK', 'social.mock is off');
foreach (['google' => 'client_secret', 'telegram' => 'bot_token'] as $p => $k) {
    if (Config::get("social.$p.enabled")) {
        $set(Config::get("social.$p.$k")) ? $line('OK', "$p login configured") : $line('FAIL', "$p login enabled but social.$p.$k is empty");
    }
}

// --- game servers ---
foreach ((array) Config::get('iweb', []) as $cluster => $s) {
    $sock = @fsockopen((string) $s['host'], (int) $s['port'], $errno, $errstr, 3);
    if ($sock) {
        fclose($sock);
        $line('OK', "IWEB cluster $cluster {$s['host']}:{$s['port']} reachable");
    } else {
        $line('WARN', "IWEB cluster $cluster {$s['host']}:{$s['port']} not reachable: $errstr");
    }
}

// --- files ---
foreach (['storage/logs', 'storage/data', 'storage/chat', 'public/uploads/avatars', 'public/uploads/gallery'] as $dir) {
    is_writable(BASE_PATH . '/' . $dir) ? $line('OK', "$dir writable") : $line('FAIL', "$dir is not writable by PHP");
}
is_file(BASE_PATH . '/public/index.php') && !is_file(BASE_PATH . '/public/config.php') ? $line('OK', 'public/ contains no config') : $line('FAIL', 'unexpected files in public/');

printf("\n%d blocker(s), %d warning(s)\n", $fail, $warn);
exit($fail > 0 ? 1 : 0);
