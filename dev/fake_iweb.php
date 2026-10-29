<?php
declare(strict_types=1);

/*
 * Local stand-in for the game server's IWEB port, for testing item delivery.
 *   php dev/fake_iweb.php [port=21899]
 *
 * Speaks the same framing as the real server (uint32 LE length + XML) and logs every
 * command to storage/logs/fake_iweb.log. Behaviour by playerid:
 *   ends with 999 -> mailbox full after 2 letters
 *   ends with 666 -> rejected
 *   ends with 777 -> the first letter is accepted, then no answer at all (timeout / dropped connection)
 *   ends with 888 -> only the first "true", the final answer never comes (uncertain)
 *   anything else -> accepted ("true", then the final "true", like the real server)
 * GetChar answers from the local site database (ends with 555 or unknown -> "no record", a role lost with a restore).
 */

$port = (int) ($argv[1] ?? 21899);
$log = dirname(__DIR__) . '/storage/logs/fake_iweb.log';
$server = stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "Cannot listen on $port: $errstr\n");
    exit(1);
}
echo "Fake IWEB listening on 127.0.0.1:$port\n";

$letters = [];
$bans = [];
while ($conn = @stream_socket_accept($server, -1)) {
    $head = fread($conn, 4);
    if (strlen($head) !== 4) {
        fclose($conn);
        continue;
    }
    $len = unpack('V', $head)[1];
    $xml = '';
    while (strlen($xml) < $len && !feof($conn)) {
        $xml .= fread($conn, $len - strlen($xml));
    }

    $doc = @simplexml_load_string($xml);
    $attrs = [];
    if ($doc !== false) {
        foreach ($doc->attributes() as $k => $v) {
            $attrs[$k] = (string) $v;
        }
    }
    $player = $attrs['playerid'] ?? '';
    $letters[$player] = ($letters[$player] ?? 0) + 1;

    $cmd = $attrs['cmd_data'] ?? '';
    // Bans, answered like the real server (checked on the Test server): forbidtime in seconds, lasttime in minutes.
    $banKind = ['AddForbidTalk' => 't', 'DelForbidTalk' => 't', 'GetRoleForbidChat' => 't', 'AddForbidLogin' => 'l', 'DelForbidLogin' => 'l', 'GetRoleForbidLogin' => 'l'][$cmd] ?? null;
    if ($cmd === 'AllLineRoleNum') {
        // Same spacing as the real reply (checked on the Test server).
        $reply = '<cmd_command cmd_data = "AllLineRoleNum" return="true" rolecount= "' . random_int(5, 60) . '" />';
    } elseif (in_array($cmd, ['AddForbidAccount', 'DelForbidAccount', 'AddForbidAccountTrade', 'DelForbidAccountTrade'], true)) {
        $key = (str_contains($cmd, 'Trade') ? 'trade' : 'acc') . ($attrs['account'] ?? '');
        if (str_starts_with($cmd, 'Add')) {
            $bans[$key] = ['until' => time() + (str_contains($cmd, 'Trade') ? 100000000 : (int) ($attrs['forbidtime'] ?? 0)), 'desc' => '', 'time' => str_contains($cmd, 'Trade') ? 100000000 : (int) ($attrs['forbidtime'] ?? 0), 'at' => time()];
        } else {
            unset($bans[$key]);
        }
        $reply = '<cmd_command cmd_data="' . $cmd . '" return="true" />';
    } elseif ($cmd === 'QueryForbidRoles' || $cmd === 'QueryForbidAccounts') {
        // Same broken quoting as the real server (checked on Test); one page holds everything here.
        $roles = $cmd === 'QueryForbidRoles';
        $byId = [];
        foreach ($bans as $k => $b) {
            if ($b['until'] <= time() || ($roles ? !preg_match('/^[tl]\d+$/', $k) : !preg_match('/^(acc|trade)/', $k))) {
                continue;
            }
            $byId[preg_replace('/^(trade|acc|t|l)/', '', $k)][] = 'type="" time="' . ($b['time'] ?? 0) . '" create_time="' . ($b['at'] ?? time()) . '" reason="x" real_reason="x';
        }
        $rows = '';
        if ((int) ($attrs['page'] ?? 0) === 0) {
            foreach ($byId as $id => $list) {
                $rows .= ($roles ? 'roleid="' : 'accountid="') . $id . 'count="' . count($list) . implode(' | ', $list) . ' | ||';
            }
        }
        $reply = '<cmd_command cmd_data="' . $cmd . '" return="true"' . ($roles ? ' page="' . (int) ($attrs['page'] ?? 0) . '"' : '') . ' total="' . count($byId) . '" desc="' . $rows . '"/>';
    } elseif (in_array($cmd, ['Bull', 'LoopBull', 'StopLoopBull'], true)) {
        $ok = $cmd === 'StopLoopBull' || ($cmd === 'Bull' ? isset($attrs['text']) : isset($attrs['text'], $attrs['starttime'], $attrs['endtime'], $attrs['interval']));
        $reply = $ok ? '<cmd_command cmd_data="' . $cmd . '" return="true" />' : null;
    } elseif ($cmd === 'LineInfo') {
        // Test answers lines 1..5; here 1..3, line 3 closed.
        $line = (int) ($attrs['line'] ?? 0);
        $reply = $line >= 1 && $line <= 3
            ? '<cmd_command cmd_data = "LineInfo" return="true" rolecount= "' . ($line === 3 ? 0 : random_int(0, 30)) . '" forbid= "' . ($line === 3 ? '是' : '否') . '" />'
            : '<cmd_command cmd_data="LineInfo" return="false" desc="invalid line" />';
    } elseif ($cmd === 'GetChar') {
        // From the local site database (so a delivery's ownership check passes for the local test characters);
        // a role id ending with 555 or not in the database: "no record", like a role lost with a database restore.
        $c = null;
        $id = (string) ($attrs['charid'] ?? '');
        if (!str_ends_with($id, '555')) {
            require_once dirname(__DIR__) . '/bootstrap.php';
            $c = \Sam\Core\Db::get()->one('SELECT CharacterId, HostPlayerName, HostPlayerLevel, AccountID FROM characters WHERE CharacterId = ? LIMIT 1', [$id]);
        }
        $reply = $c === null ? '<cmd_command cmd_data="GetChar" return="false" desc="未找到相关记录" />'
            : '<cmd_command cmd_data="GetChar" return="true" accountid="' . htmlspecialchars((string) $c['AccountID'], ENT_QUOTES | ENT_XML1) . '" name="'
                . htmlspecialchars((string) $c['HostPlayerName'], ENT_QUOTES | ENT_XML1) . '" level="' . (int) $c['HostPlayerLevel'] . '" isdel="否" />';
    } elseif ($cmd === 'GetAccCharList') {
        // Not simulated: "no record", so the site keeps its local test characters.
        $reply = '<cmd_command cmd_data="' . $cmd . '" return="false" desc="未找到相关记录" />';
    } elseif ($banKind !== null) {
        $key = $banKind . ($attrs['roleid'] ?? '');
        if (str_starts_with($cmd, 'Add')) {
            $bans[$key] = ['until' => time() + (int) ($attrs['forbidtime'] ?? 0), 'desc' => $attrs['desc'] ?? '', 'time' => (int) ($attrs['forbidtime'] ?? 0), 'at' => time()];
            $reply = '<cmd_command cmd_data="' . $cmd . '" return="true" />';
        } elseif (str_starts_with($cmd, 'Del')) {
            unset($bans[$key]);
            $reply = '<cmd_command cmd_data="' . $cmd . '" return="true" />';
        } elseif (isset($bans[$key]) && $bans[$key]['until'] > time()) {
            $reply = '<cmd_command cmd_data="' . $cmd . '" return="true" begintime="' . date('Y-m-d H:i:s') . '" lasttime="' . intdiv($bans[$key]['until'] - time(), 60) . '" desc="' . htmlspecialchars($bans[$key]['desc'], ENT_QUOTES | ENT_XML1) . '"/>';
        } else {
            $reply = '<cmd_command cmd_data="' . $cmd . '" return="false" desc="未找到相关记录" />';
        }
    } elseif ($doc === false) {
        $reply = '<cmd_command cmd_data="?" return="false" desc="bad xml" />';
    } elseif (str_ends_with($player, '666')) {
        $reply = '<cmd_command cmd_data="MailToPlayer" return="false" desc="no such player" />';
    } elseif (str_ends_with($player, '777') && $letters[$player] > 1) {
        $reply = null;
    } elseif (str_ends_with($player, '999') && $letters[$player] > 2) {
        // Like the real server (checked on Test 29.10): "true" (ctrl took the letter), ~110 ms later the result.
        $reply = ['<cmd_command cmd_data="MailToPlayer" return="true" />', '<cmd_command cmd_data="MailToPlayer" return="false" desc="mbox full" />'];
    } else {
        $reply = ['<cmd_command cmd_data="MailToPlayer" return="true" />', '<cmd_command cmd_data="MailToPlayer" return="true" />'];
    }
    if (str_ends_with($player, '888')) { // the final answer never comes (connection stays open): uncertain
        $reply = ['<cmd_command cmd_data="MailToPlayer" return="true" />'];
    }

    file_put_contents($log, date('H:i:s') . ' ' . json_encode(['xml' => $xml, 'attrs' => $attrs, 'reply' => $reply], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
    foreach ($reply === null ? [] : (array) $reply as $i => $packet) { // null: like the real server on a malformed command, no answer
        if ($i > 0) {
            usleep(110_000);
        }
        fwrite($conn, pack('V', strlen($packet)) . $packet);
    }
    if (str_ends_with($player, '888')) {
        sleep(6); // keeps the connection open without the final answer
    }
    fclose($conn);
}
