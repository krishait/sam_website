<?php
declare(strict_types=1);

namespace Sam\Game;

use Sam\Core\Config;

/**
 * Client for the game server's IWEB port (MailToPlayer etc.).
 *
 * Wire format (confirmed from the old site's logs):
 *   request  = uint32 little-endian length + XML
 *   response = uint32 little-endian length + XML, e.g. <cmd_command cmd_data="MailToPlayer" return="true" />
 *
 * Every value is validated and XML-escaped here, so nothing a player sends can add
 * attributes to the command (the old site pasted the character id straight into the XML).
 */
final class Iweb
{
    public const OK = 'ok';
    public const MAILBOX_FULL = 'mbox_full';
    public const REJECTED = 'rejected';
    public const UNREACHABLE = 'unreachable';
    /**
     * The command was sent but no (readable) answer came back: timeout, dropped connection, garbled reply. The game may
     * or may not have done it, so a mail with items must not be treated as failed (nor as delivered): an admin checks it.
     */
    public const NO_ANSWER = 'no_answer';

    /** @return array{host: string, port: int}|null */
    public static function server(int $clusterId): ?array
    {
        $s = Config::get('iweb.' . $clusterId);
        return is_array($s) && !empty($s['host']) && !empty($s['port']) ? ['host' => (string) $s['host'], 'port' => (int) $s['port']] : null;
    }

    /**
     * Sends one in-game mail with an item attached.
     * @return array{status: string, raw: string}
     */
    public static function mailItem(int $clusterId, string $playerId, string $itemId, int $count, string $title, string $text): array
    {
        if (!preg_match('/^\d{1,20}$/', $playerId)) {
            throw new \InvalidArgumentException('Bad player id');
        }
        if (!preg_match('/^\d{1,10}$/', $itemId)) {
            throw new \InvalidArgumentException('Bad item id');
        }
        if ($count < 1 || $count > 1_000_000) {
            throw new \InvalidArgumentException('Bad item count');
        }

        $xml = self::command('MailToPlayer', [
            'title' => $title,
            'context' => $text,
            'playerid' => $playerId,
            'itemid' => $itemId,
            'itemnum' => (string) $count,
        ]);
        return self::send($clusterId, $xml, true);
    }

    /**
     * In-game mail with any attachments (promo codes, mass mail):
     * itemid/itemnum, exp, money (gold), bindcash (bound diamonds), cash (diamonds), attachvipexp.
     * Every number is validated; the attribute order matches what the old site sent.
     * @param array<string, int|string> $attach
     * @return array{status: string, raw: string}
     */
    public static function mail(int $clusterId, string $playerId, string $title, string $text, array $attach): array
    {
        if (!preg_match('/^\d{1,20}$/', $playerId)) {
            throw new \InvalidArgumentException('Bad player id');
        }
        $itemId = (string) ($attach['itemid'] ?? '-1');
        if (!preg_match('/^(-1|\d{1,10})$/', $itemId)) {
            throw new \InvalidArgumentException('Bad item id');
        }
        $num = static function (string $key, int $max) use ($attach): string {
            $v = $attach[$key] ?? 0;
            if (!is_int($v) && !(is_string($v) && ctype_digit($v))) {
                throw new \InvalidArgumentException("Bad $key");
            }
            if ((int) $v < 0 || (int) $v > $max) {
                throw new \InvalidArgumentException("$key out of range");
            }
            return (string) (int) $v;
        };
        $xml = self::command('MailToPlayer', [
            'title' => $title,
            'context' => $text,
            'playerid' => $playerId,
            'itemid' => $itemId,
            'itemnum' => $itemId === '-1' ? '0' : $num('itemnum', 1_000_000),
            'exp' => $num('exp', 2_000_000_000),
            'money' => $num('money', 2_000_000_000),
            'bindcash' => $num('bindcash', 100_000_000),
            'cash' => $num('cash', 100_000_000),
            'reputation_id' => '0',
            'reputation' => '0',
            'attachvipexp' => $num('attachvipexp', 100_000_000),
        ]);
        return self::send($clusterId, $xml, true);
    }

    /**
     * Characters of a game account (read-only). The reply lists "角色ID:<id> 角色名称:<name> 角色等级:<level>" lines.
     * @return list<array{id: string, name: string, level: int}>|null null when the server could not be asked
     */
    public static function accountCharacters(int $clusterId, string $accountId): ?array
    {
        if (!preg_match('/^[\w\-]{1,64}$/', $accountId)) {
            throw new \InvalidArgumentException('Bad account id');
        }
        $r = self::send($clusterId, self::command('GetAccCharList', ['account_id' => $accountId]));
        if ($r['status'] !== self::OK) {
            // No list (no characters on this server, or an error): "unknown", so nothing is removed on the site.
            return null;
        }
        preg_match('/desc="([^"]*)"/', $r['raw'], $m);
        $desc = html_entity_decode($m[1] ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8');
        preg_match_all('/角色ID:(\d+)\s+角色名称:(.*?)\s+角色等级:(\d+)/u', $desc, $rows, PREG_SET_ORDER);
        return array_map(static fn ($row) => ['id' => $row[1], 'name' => trim($row[2]), 'level' => (int) $row[3]], $rows);
    }

    /**
     * One character by id (read-only): accountid, name, level, sex, profession, isdel, lastlogintime, ...
     * @return array<string, string>|null null when unknown or the server could not be asked
     */
    public static function character(int $clusterId, string $charId): ?array
    {
        return self::lookup($clusterId, $charId)['info'];
    }

    /**
     * GetChar with the three outcomes told apart: 'found' (info has accountid, isdel, ...), 'missing' (the game answered
     * that there is no such role, e.g. lost with a database restore) and 'unknown' (no answer / unreachable / garbled).
     * @return array{state: string, info: array<string, string>|null}
     */
    public static function lookup(int $clusterId, string $charId): array
    {
        if (!preg_match('/^\d{1,20}$/', $charId)) {
            throw new \InvalidArgumentException('Bad character id');
        }
        $r = self::send($clusterId, self::command('GetChar', ['charid' => $charId]));
        if ($r['status'] === self::REJECTED && str_contains($r['raw'], 'return="false"')) {
            return ['state' => 'missing', 'info' => null];
        }
        if ($r['status'] !== self::OK) {
            return ['state' => 'unknown', 'info' => null];
        }
        preg_match_all('/(\w+)\s*=\s*"([^"]*)"/u', $r['raw'], $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as [, $k, $v]) {
            $out[$k] = html_entity_decode($v, ENT_QUOTES | ENT_XML1, 'UTF-8');
        }
        return isset($out['accountid']) ? ['state' => 'found', 'info' => $out] : ['state' => 'unknown', 'info' => null];
    }

    /**
     * Characters online right now on all lines of a server (read-only AllLineRoleNum, reply rolecount="N").
     * The game has no command that lists who is online, only this number.
     * @return int|null null when the server could not be asked
     */
    public static function onlineCount(int $clusterId): ?int
    {
        $r = self::send($clusterId, self::command('AllLineRoleNum', []));
        if ($r['status'] !== self::OK || !preg_match('/rolecount\s*=\s*"(\d+)"/', $r['raw'], $m)) {
            return null;
        }
        return (int) $m[1];
    }

    /**
     * One line of a server (LineInfo line="N", read-only; checked on Test: lines start at 1, a line past the last one
     * answers return="false" desc="invalid line"; forbid is "是" when the line is closed, "否" when open).
     * @return array{n: int, closed: bool}|false|null false = no such line, null = server not reachable
     */
    public static function lineInfo(int $clusterId, int $line): array|false|null
    {
        $r = self::send($clusterId, self::command('LineInfo', ['line' => (string) $line]));
        if ($r['status'] === self::OK && preg_match('/rolecount\s*=\s*"(\d+)"/', $r['raw'], $m)) {
            preg_match('/forbid\s*=\s*"([^"]*)"/u', $r['raw'], $f);
            return ['n' => (int) $m[1], 'closed' => ($f[1] ?? '') === '是'];
        }
        return $r['status'] === self::REJECTED ? false : null;
    }

    /**
     * Account bans (checked on Test with Himura2's account): login = AddForbidAccount account forbidtime (seconds) desc,
     * trade = AddForbidAccountTrade account, which ignores any duration and lasts until DelForbidAccountTrade.
     * @return array{status: string, raw: string}
     */
    public static function banAccount(int $clusterId, string $accountId, string $kind, int $seconds, string $reason): array
    {
        if (!preg_match('/^[0-9a-z]{1,40}$/i', $accountId) || !in_array($kind, ['login', 'trade'], true)
            || ($kind === 'login' && ($seconds < 1 || $seconds > self::BAN_MAX_SECONDS))) {
            throw new \InvalidArgumentException('Bad ban request');
        }
        $attrs = ['account' => $accountId];
        if ($kind === 'login') {
            $attrs += ['forbidtime' => (string) $seconds, 'desc' => mb_substr($reason !== '' ? $reason : '-', 0, 100), 'notifytouser' => '1'];
        }
        return self::send($clusterId, self::command($kind === 'login' ? 'AddForbidAccount' : 'AddForbidAccountTrade', $attrs));
    }

    /** @return array{status: string, raw: string} */
    public static function unbanAccount(int $clusterId, string $accountId, string $kind): array
    {
        if (!preg_match('/^[0-9a-z]{1,40}$/i', $accountId) || !in_array($kind, ['login', 'trade'], true)) {
            throw new \InvalidArgumentException('Bad ban request');
        }
        return self::send($clusterId, self::command($kind === 'login' ? 'DelForbidAccount' : 'DelForbidAccountTrade', ['account' => $accountId]));
    }

    /** Duration the game reports for a trade ban (it has no end). */
    public const TRADE_BAN_TIME = 100000000;

    /**
     * One page (from 0) of the game's ban list: QueryForbidRoles / QueryForbidAccounts page="N". The rows come inside
     * desc with broken quoting, e.g. (Test): roleid="65536count="2type="" time="300" create_time="1792655297"
     * reason="..." real_reason="... | type="" time="600" ... | ||. type is always empty and reason is garbled, so
     * only the id, the duration (seconds) and the start are taken; the ban kind and reason come from GetRoleForbid*.
     * total = number of banned roles / accounts.
     * @return array{total: int, rows: list<array{id: string, bans: list<array{seconds: int, since: int}>}>}|null
     */
    public static function banList(int $clusterId, string $what, int $page): ?array
    {
        $cmd = ['roles' => 'QueryForbidRoles', 'accounts' => 'QueryForbidAccounts'][$what] ?? null;
        if ($cmd === null || $page < 0) {
            throw new \InvalidArgumentException('Bad ban list request');
        }
        $r = self::send($clusterId, self::command($cmd, ['page' => (string) $page]));
        if ($r['status'] !== self::OK) {
            return null;
        }
        preg_match('/total="(\d+)"/', $r['raw'], $t);
        $rows = [];
        $idKey = $what === 'roles' ? 'roleid' : 'accountid';
        foreach (preg_split('/' . $idKey . '="/', $r['raw']) ?: [] as $i => $chunk) {
            if ($i === 0 || !preg_match('/^([0-9A-Za-z]{1,40})count="/', $chunk, $id)) {
                continue;
            }
            preg_match_all('/\btime="(\d+)"\s+create_time="(\d+)"/', $chunk, $m, PREG_SET_ORDER);
            $rows[] = ['id' => $id[1], 'bans' => array_map(static fn ($x) => ['seconds' => (int) $x[1], 'since' => (int) $x[2]], $m)];
        }
        return ['total' => (int) ($t[1] ?? 0), 'rows' => $rows];
    }

    /**
     * Game announcements (checked on Test): Bull text="..." shows once; LoopBull text starttime endtime (unix seconds)
     * interval (seconds) repeats; StopLoopBull stops every repeating one (it takes no id).
     * @return array{status: string, raw: string}
     */
    public static function announce(int $clusterId, string $text, ?int $start = null, ?int $end = null, int $interval = 0): array
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) > 200) {
            throw new \InvalidArgumentException('Bad announcement');
        }
        if ($start === null) {
            return self::send($clusterId, self::command('Bull', ['text' => $text]));
        }
        if ($end === null || $end <= $start || $interval < 10) {
            throw new \InvalidArgumentException('Bad announcement');
        }
        return self::send($clusterId, self::command('LoopBull', ['text' => $text, 'starttime' => (string) $start, 'endtime' => (string) $end, 'interval' => (string) $interval]));
    }

    /** @return array{status: string, raw: string} */
    public static function stopAnnouncements(int $clusterId): array
    {
        return self::send($clusterId, self::command('StopLoopBull', []));
    }

    /** Ban kinds of the game server: chat (AddForbidTalk) and character login (AddForbidLogin). */
    public const BAN_COMMANDS = ['talk' => ['AddForbidTalk', 'DelForbidTalk', 'GetRoleForbidChat'], 'login' => ['AddForbidLogin', 'DelForbidLogin', 'GetRoleForbidLogin']];
    public const BAN_MAX_SECONDS = 315_360_000; // "forever" = 10 years

    /**
     * Bans one character in the game (stored by the game server, applied at once, lifted by itself after $seconds).
     * @return array{status: string, raw: string}
     */
    public static function banRole(int $clusterId, string $roleId, string $kind, int $seconds, string $reason): array
    {
        if (!preg_match('/^\d{1,20}$/', $roleId) || !isset(self::BAN_COMMANDS[$kind]) || $seconds < 1 || $seconds > self::BAN_MAX_SECONDS) {
            throw new \InvalidArgumentException('Bad ban request');
        }
        return self::send($clusterId, self::command(self::BAN_COMMANDS[$kind][0], [
            'roleid' => $roleId,
            'forbidtime' => (string) $seconds,
            'desc' => mb_substr($reason !== '' ? $reason : '-', 0, 100),
            'notifytouser' => '1',
        ]));
    }

    /** @return array{status: string, raw: string} */
    public static function unbanRole(int $clusterId, string $roleId, string $kind): array
    {
        if (!preg_match('/^\d{1,20}$/', $roleId) || !isset(self::BAN_COMMANDS[$kind])) {
            throw new \InvalidArgumentException('Bad ban request');
        }
        return self::send($clusterId, self::command(self::BAN_COMMANDS[$kind][1], ['roleid' => $roleId]));
    }

    /**
     * Ban state of a character in the game. active=null when the server could not be asked.
     * @return array{active: ?bool, minutes_left: ?int, reason: string, status: string}
     */
    public static function roleBan(int $clusterId, string $roleId, string $kind): array
    {
        if (!preg_match('/^\d{1,20}$/', $roleId) || !isset(self::BAN_COMMANDS[$kind])) {
            throw new \InvalidArgumentException('Bad ban request');
        }
        $r = self::send($clusterId, self::command(self::BAN_COMMANDS[$kind][2], ['roleid' => $roleId]));
        if ($r['status'] === self::OK) {
            preg_match('/lasttime="(\d+)"/', $r['raw'], $left);
            preg_match('/desc="([^"]*)"/', $r['raw'], $desc);
            return ['active' => true, 'minutes_left' => isset($left[1]) ? (int) $left[1] : null, 'reason' => html_entity_decode($desc[1] ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8'), 'status' => $r['status']];
        }
        // A "no record" answer (未找到相关记录) means: not banned.
        return ['active' => $r['status'] === self::REJECTED ? false : null, 'minutes_left' => null, 'reason' => '', 'status' => $r['status']];
    }

    /** Builds <root cmd_data="..." a="..."></root> with every value escaped. */
    public static function command(string $cmd, array $attributes): string
    {
        $xml = '<root cmd_data="' . self::attr($cmd) . '"';
        foreach ($attributes as $name => $value) {
            if (!preg_match('/^[a-z_]+$/', (string) $name)) {
                throw new \InvalidArgumentException("Bad attribute name $name");
            }
            $xml .= ' ' . $name . '="' . self::attr((string) $value) . '"';
        }
        return $xml . '></root>';
    }

    private static function attr(string $value): string
    {
        // Control characters have no place in a mail and could confuse the game parser.
        $value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value) ?? '';
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * $mail: MailToPlayer answers twice on the same connection (checked on Test 29.10): first return="true" as soon as
     * ctrl takes the letter, ~0.1 s later the result - return="true" when the letter is in the mailbox, return="false"
     * desc="mbox full" when the mailbox is full (200 letters, empty ones count; the letter is then lost). Only the second
     * answer decides: it is awaited for iweb_timeouts.mail_result seconds after the first, and none = NO_ANSWER (the
     * letter may or may not be there: uncertain, for an admin), never "ok".
     * @return array{status: string, raw: string}
     */
    private static function send(int $clusterId, string $xml, bool $mail = false): array
    {
        $server = self::server($clusterId);
        if ($server === null) {
            return ['status' => self::UNREACHABLE, 'raw' => "no IWEB server configured for cluster $clusterId"];
        }

        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client(
            "tcp://{$server['host']}:{$server['port']}",
            $errno,
            $errstr,
            (float) Config::get('iweb_timeouts.connect', 3)
        );
        if ($sock === false) {
            return ['status' => self::UNREACHABLE, 'raw' => "connect failed: $errstr ($errno)"];
        }

        try {
            stream_set_timeout($sock, (int) Config::get('iweb_timeouts.read', 10));
            $packet = pack('V', strlen($xml)) . $xml;
            if (@fwrite($sock, $packet) !== strlen($packet)) {
                return ['status' => self::UNREACHABLE, 'raw' => 'write failed'];
            }

            $head = self::readExactly($sock, 4);
            if ($head === null) {
                return ['status' => self::NO_ANSWER, 'raw' => 'no response'];
            }
            $len = unpack('V', $head)[1];
            if ($len < 1 || $len > 65536) {
                return ['status' => self::NO_ANSWER, 'raw' => 'bad response length ' . $len];
            }
            $body = self::readExactly($sock, $len);
            if ($body === null) {
                return ['status' => self::NO_ANSWER, 'raw' => 'answer cut off'];
            }
            $raw = $body;
            if ($mail && str_contains($body, 'return="true"')) {
                $wait = max(0.5, (float) Config::get('iweb_timeouts.mail_result', 5));
                stream_set_timeout($sock, (int) $wait, (int) (($wait - (int) $wait) * 1_000_000));
                $head = self::readExactly($sock, 4);
                $len = $head === null ? 0 : unpack('V', $head)[1];
                $result = $len >= 1 && $len <= 65536 ? self::readExactly($sock, $len) : null;
                if ($result === null) {
                    return ['status' => self::NO_ANSWER, 'raw' => $raw . ' (no final answer)'];
                }
                $body = $result; // the game's final word on this letter
                $raw .= ' ' . $result;
            }
        } finally {
            fclose($sock);
        }

        if (str_contains($body, 'return="true"')) {
            return ['status' => self::OK, 'raw' => $raw];
        }
        if (str_contains($body, 'mbox full')) {
            return ['status' => self::MAILBOX_FULL, 'raw' => $raw];
        }
        return ['status' => self::REJECTED, 'raw' => $raw];
    }

    /** @param resource $sock */
    private static function readExactly($sock, int $bytes): ?string
    {
        $buf = '';
        while (strlen($buf) < $bytes) {
            $chunk = fread($sock, $bytes - strlen($buf));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($sock);
                if ($meta['timed_out'] || $meta['eof'] || $chunk === false) {
                    return null;
                }
                continue;
            }
            $buf .= $chunk;
        }
        return $buf;
    }
}
