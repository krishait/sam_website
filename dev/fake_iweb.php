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
 *   anything else -> accepted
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

    if ($doc === false) {
        $reply = '<cmd_command cmd_data="?" return="false" desc="bad xml" />';
    } elseif (str_ends_with($player, '666')) {
        $reply = '<cmd_command cmd_data="MailToPlayer" return="false" desc="no such player" />';
    } elseif (str_ends_with($player, '999') && $letters[$player] > 2) {
        $reply = '<cmd_command cmd_data="MailToPlayer" return="false" desc="mbox full" />';
    } else {
        $reply = '<cmd_command cmd_data="MailToPlayer" return="true" />';
    }

    file_put_contents($log, date('H:i:s') . ' ' . json_encode(['xml' => $xml, 'attrs' => $attrs, 'reply' => $reply], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
    fwrite($conn, pack('V', strlen($reply)) . $reply);
    fclose($conn);
}
