<?php
declare(strict_types=1);

namespace Sam\Admin;

use DateTimeImmutable;
use DateTimeZone;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Domain\AccountException;
use Sam\Domain\Promo;
use Sam\Game\Iweb;
use Sam\Repo\GameItems;

/**
 * After a game server's database is restored from a backup, everything the site mailed to its characters since the
 * backup is gone in the game. This lists those mails again (inventory / VIP deliveries and admin sends from
 * transaction_logs + its history, currency from the admin mail audit log, promo codes from gift_logs - the site's and
 * the game client's (game/samapi/Getcode.php writes the same table) -, mass mail from mass_mail_log) and re-sends the ones
 * the admin ticks. In-game purchases paid with site coins (game/samapi/Buybin.php -> billnotable, credited by the bill
 * daemon through the game's billing port) are charged again with the same billno, plus the daemon's bonus letter.
 *
 * Every letter is claimed in resend_log (unique key + letter number) before it goes out, so a double click, two
 * admins or a retry never send it twice. A letter the game did not answer stays "uncertain" and is not retried here.
 * Characters that are not on the site any more, or were created after the cutoff (gone with the restore), are listed
 * as missing and skipped.
 */
final class Resend
{
    /** Letters per click: the rest stays ticked-able for the next click (each IWEB letter is its own connection). */
    public const MAX_LETTERS_PER_RUN = 200;
    private const RETRYABLE = [Iweb::MAILBOX_FULL, Iweb::REJECTED, Iweb::UNREACHABLE];

    /**
     * Other cluster ids game/samapi sends to the same game server (Getcode / the bill daemon map 3 to Lumina's host).
     * Their rows are listed with the server's own but not ticked in advance.
     */
    private const ALIASES = [1 => [3]];

    /** The bill daemon's bonus letter per in-game pack (game/samapi/daemon_bill_sender.php, titles from its lang.php). */
    private const BUY_BONUS = [
        'com.longtugame.jymf.d1' => ['money' => 50000, 'cash' => 60, 'bindcash' => 600, 'attachvipexp' => 60, 'name' => '60'],
        'com.longtugame.jymf.d2' => ['money' => 150000, 'cash' => 320, 'bindcash' => 3200, 'attachvipexp' => 320, 'name' => '320'],
        'com.longtugame.jymf.d3' => ['money' => 250000, 'cash' => 1000, 'bindcash' => 10000, 'attachvipexp' => 1000, 'name' => '1000'],
        'com.longtugame.jymf.d4' => ['money' => 350000, 'cash' => 2110, 'bindcash' => 21100, 'attachvipexp' => 2110, 'name' => '2100'],
        'com.longtugame.jymf.d5' => ['money' => 450000, 'cash' => 3600, 'bindcash' => 36000, 'attachvipexp' => 3600, 'name' => '3600'],
        'com.longtugame.jymf.d6' => ['money' => 550000, 'cash' => 7500, 'bindcash' => 75000, 'attachvipexp' => 7500, 'name' => '7500'],
        'com.longtugame.jymf.z1' => ['money' => 1000000, 'name' => 'week'],
        'com.longtugame.jymf.y1' => ['money' => 2500000, 'name' => 'month'],
    ];
    private const BUY_BONUS_TITLE = [
        'uk' => ['Бонус за поповнення :n', 'Бонус за покупку тижневої карти', 'Бонус за покупку місячної карти'],
        'ru' => ['Бонус за пополнение :n', 'Бонус за покупку недельной карты', 'Бонус за покупку месячной карты'],
        'en' => ['Bonus for replenishment :n', 'Bonus for purchasing a weekly card', 'Bonus for purchasing a monthly card'],
    ];
    /** Price sent to the billing port when the bill has 0 (PvP servers), as the daemon does. */
    private const BUY_PRICE = [
        'com.longtugame.jymf.d1' => 1, 'com.longtugame.jymf.d2' => 5, 'com.longtugame.jymf.d3' => 15, 'com.longtugame.jymf.d4' => 30,
        'com.longtugame.jymf.d5' => 50, 'com.longtugame.jymf.d6' => 100, 'com.longtugame.jymf.z1' => 2, 'com.longtugame.jymf.y1' => 8,
        'com.uegame.sam.e1' => 2, 'com.uegame.sam.e2' => 5, 'com.uegame.sam.e3' => 10,
    ];

    /** Kyiv wall time from the form ("2026-10-25T23:30") -> the moment, also as the DB's local time (app.timezone). */
    public static function cutoff(string $kyiv): ?DateTimeImmutable
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim($kyiv), new DateTimeZone('Europe/Kyiv'));
        return $d ?: null;
    }

    public static function dbTime(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    }

    public static function tableReady(): bool
    {
        try {
            Db::get()->value('SELECT 1 FROM resend_log LIMIT 1');
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Everything mailed to the cluster's characters since $since, newest last.
     * @return list<array{key: string, source: string, at: string, user: string, character: string, name: string,
     *   missing: bool, warn: string, what: string, letters: list<array{title: string, text: string, attach: array}>, state: string}>
     */
    public static function plan(int $cluster, DateTimeImmutable $since): array
    {
        $from = self::dbTime($since);
        $rows = array_merge(
            self::deliveries($cluster, $from, 'transaction_logs', 'tl'),
            self::deliveries($cluster, $from, 'transaction_logs_history', 'tlh'),
            self::adminCurrency($cluster, $since),
            self::promos($cluster, $from),
            self::massMail($cluster, $from),
            self::purchases($cluster, $from, 'billnotable'),
            self::purchases($cluster, $from, 'billnotable_history'),
        );
        $rows = array_values(array_column($rows, null, 'key')); // a bill the daemon just moved to the history is listed once
        $chars = self::characters($cluster, array_values(array_unique(array_column($rows, 'character'))));
        $states = self::states(array_column($rows, 'key'));
        $handled = DeliveryActions::handled(array_column($rows, 'key')); // re-sent / returned on the player page
        foreach ($rows as &$r) {
            $c = $chars[$r['character']] ?? null;
            $r['name'] = $r['name'] !== '' ? $r['name'] : (string) ($c['HostPlayerName'] ?? '');
            $created = $c ? self::time((string) $c['CreateTime']) : null;
            $r['missing'] = $c === null || ($created !== null && $created >= $since->getTimestamp());
            $r['state'] = isset($handled[$r['key']]) ? 'done' : self::state($states[$r['key']] ?? [], count($r['letters']));
        }
        unset($r);
        usort($rows, static fn ($a, $b) => [$a['at'], $a['key']] <=> [$b['at'], $b['key']]);
        return $rows;
    }

    /**
     * Sends the ticked rows (keys from plan()). Stops a row at its first failed letter and the run after
     * MAX_LETTERS_PER_RUN letters.
     * @param list<string> $keys
     * @return array{rows: int, sent: int, failed: int, uncertain: int, skipped: int, more: bool}
     */
    public static function send(int $cluster, DateTimeImmutable $since, array $keys, string $admin): array
    {
        if (Iweb::server($cluster) === null) {
            throw new AccountException('send_server');
        }
        $want = array_flip($keys);
        $out = ['rows' => 0, 'sent' => 0, 'failed' => 0, 'uncertain' => 0, 'skipped' => 0, 'more' => false];
        $db = Db::get();
        foreach (self::plan($cluster, $since) as $r) {
            if (!isset($want[$r['key']])) {
                continue;
            }
            if ($r['missing'] || in_array($r['state'], ['done', 'uncertain'], true)) {
                $out['skipped']++;
                continue;
            }
            if ($out['sent'] + $out['failed'] >= self::MAX_LETTERS_PER_RUN) {
                $out['more'] = true;
                break;
            }
            $out['rows']++;
            foreach ($r['letters'] as $n => $l) {
                if (!self::claim($r['key'], $n, $cluster, $r['character'], $admin)) {
                    continue; // already sent (or in flight / uncertain) - never twice
                }
                try {
                    $res = isset($l['charge']) ? self::charge($cluster, $l['charge'])
                        : Iweb::mail($cluster, $r['character'], $l['title'], $l['text'], $l['attach']);
                } catch (\InvalidArgumentException $e) {
                    $res = ['status' => Iweb::REJECTED, 'raw' => $e->getMessage()];
                } catch (\Throwable $e) {
                    $res = ['status' => Iweb::NO_ANSWER, 'raw' => $e->getMessage()];
                }
                $db->exec(
                    'UPDATE resend_log SET status = ?, response = ?, updated_at = NOW() WHERE rkey = ? AND letter = ?',
                    [$res['status'], mb_substr((string) $res['raw'], 0, 255), $r['key'], $n]
                );
                if ($res['status'] === Iweb::OK) {
                    $out['sent']++;
                    continue;
                }
                $res['status'] === Iweb::NO_ANSWER ? $out['uncertain']++ : $out['failed']++;
                if ($res['status'] === Iweb::UNREACHABLE) {
                    $out['more'] = true;
                    break 2; // the game (or its billing port) is down: the rest would only wait for timeouts
                }
                break;
            }
        }
        Audit::log('resend', null, ['server' => $cluster, 'since' => $since->format(DATE_ATOM), 'picked' => count($keys)] + $out);
        return $out;
    }

    // ---- sources ----

    /** Inventory / VIP deliveries and admin item sends that reached the game (quantity = what was delivered). */
    private static function deliveries(int $cluster, string $from, string $table, string $prefix): array
    {
        try {
            $list = Db::get()->all(
                "SELECT t.id, t.transaction_date, t.user_id, t.character_id, t.item_id, t.item_ingame_id, t.quantity, t.action_type, t.server_response,
                        u.username, s.max_stack
                   FROM $table t LEFT JOIN user u ON u.id = t.user_id LEFT JOIN shop_items s ON s.id = t.item_id
                  WHERE t.transaction_date >= ? AND t.action_type IN ('send_to_char', 'admin_recovery', 'direct_pvp_send')
                    AND t.quantity > 0 AND t.character_id REGEXP '^[0-9]{1,20}$' AND t.item_ingame_id REGEXP '^[0-9]{1,10}$'
                    AND COALESCE(t.server_response, '') <> 'pending'
                  ORDER BY t.id",
                [$from]
            );
        } catch (\Throwable) {
            return []; // no history table on this site
        }
        $clusters = self::clustersOf(array_column($list, 'character_id'));
        $out = [];
        foreach ($list as $t) {
            $note = (string) $t['server_response'];
            $unc = ShopAdmin::parseUncertain($note);
            $on = $clusters[(string) $t['character_id']] ?? [];
            if ($unc !== null ? $unc['server'] !== $cluster : ($on !== [] && !in_array($cluster, $on, true))) {
                continue; // another server's character
            }
            $warn = $unc !== null ? 'uncertain' : (count($on) > 1 ? 'several_servers' : '');
            $game = GameItems::find((int) $t['item_ingame_id']);
            $stack = max(1, (int) ($t['max_stack'] ?? 0) ?: (int) ($game['stack'] ?? 0) ?: (int) $t['quantity']);
            $title = (string) Config::get('shop.mail_title', 'Sword and Magic');
            $text = (string) Config::get('resend.mail_text', 'Restored delivery');
            $letters = [];
            for ($left = (int) $t['quantity']; $left > 0; $left -= $stack) {
                $letters[] = ['title' => $title, 'text' => $text, 'attach' => ['itemid' => (string) $t['item_ingame_id'], 'itemnum' => min($left, $stack)]];
            }
            $out[] = self::row($prefix . ':' . $t['id'], $t['action_type'] === 'admin_recovery' ? 'admin_mail' : 'delivery', (string) $t['transaction_date'],
                (string) ($t['username'] ?? ('#' . $t['user_id'])), (string) $t['character_id'], '', $warn,
                ($game['name'] ?? '#' . $t['item_ingame_id']) . ' ×' . (int) $t['quantity'], $letters);
        }
        return $out;
    }

    /** Gold / diamonds of Admin → Send to character: only in the audit log (its items are in transaction_logs). */
    private static function adminCurrency(int $cluster, DateTimeImmutable $since): array
    {
        $file = Audit::file();
        $out = [];
        $h = is_file($file) ? @fopen($file, 'rb') : false;
        while ($h && ($line = fgets($h)) !== false) {
            if (!str_contains($line, '"mail_send"')) {
                continue;
            }
            $a = json_decode($line, true);
            $d = is_array($a) ? (array) ($a['details'] ?? []) : [];
            $cur = array_intersect_key((array) ($d['currency'] ?? []), ['money' => 1, 'cash' => 1, 'bindcash' => 1]);
            $at = strtotime((string) ($a['at'] ?? ''));
            if (($a['action'] ?? '') !== 'mail_send' || (int) ($d['server'] ?? 0) !== $cluster || !array_filter($cur) || $at === false
                || $at < $since->getTimestamp() || (int) ($d['sent'] ?? 0) < 1 || !preg_match('/^\d{1,20}$/', (string) ($d['character'] ?? ''))) {
                continue;
            }
            $what = implode(', ', array_map(static fn ($k, $v) => $k . ' ' . (int) $v, array_keys(array_filter($cur)), array_filter($cur)));
            $out[] = self::row('audit:' . substr(sha1(rtrim($line)), 0, 20), 'admin_mail', date('Y-m-d H:i:s', $at), (string) ($a['target']['username'] ?? ''),
                (string) $d['character'], (string) ($d['name'] ?? ''), '', $what,
                [['title' => mb_substr((string) ($d['title'] ?? 'Sword and Magic'), 0, 60), 'text' => (string) Config::get('resend.mail_text', 'Restored delivery'),
                  'attach' => ['itemid' => '-1'] + array_map('intval', $cur)]]);
        }
        if ($h) {
            fclose($h);
        }
        return $out;
    }

    private static function promos(int $cluster, string $from): array
    {
        try {
            $list = Promo::db()->all(
                "SELECT l.*, c.title, c.content FROM gift_logs l LEFT JOIN gift_code c ON c.card_num = l.card_num
                  WHERE l.serverid IN (" . implode(',', self::clusterIds($cluster)) . ") AND l.time >= ? AND l.roleid > 0 ORDER BY l.LogID",
                [$from]
            );
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($list as $g) {
            $item = trim((string) $g['itemid']);
            $hasItem = preg_match('/^\d{1,10}$/', $item) && (int) $g['count'] > 0;
            $attach = ['itemid' => $hasItem ? $item : '-1', 'itemnum' => $hasItem ? (int) $g['count'] : 0, 'exp' => max(0, (int) $g['exp']),
                'money' => max(0, (int) $g['gold']), 'bindcash' => max(0, (int) $g['bdiamond']), 'cash' => max(0, (int) $g['ydiamond']),
                'attachvipexp' => max(0, (int) $g['vipexp'])];
            $what = $g['card_num'] . ($hasItem ? ': #' . $item . ' ×' . (int) $g['count'] : ':')
                . implode('', array_map(static fn ($k) => $attach[$k] > 0 ? " $k " . $attach[$k] : '', ['exp', 'money', 'cash', 'bindcash', 'attachvipexp']));
            $out[] = self::row('gift:' . $g['LogID'], 'promo', (string) $g['time'], (string) $g['userid'], (string) $g['roleid'], '',
                str_starts_with((string) $g['ip'], Promo::UNCERTAIN) ? 'uncertain' : ((int) $g['serverid'] !== $cluster ? 'alias' : ''), $what,
                [['title' => mb_substr((string) ($g['title'] ?: 'Sword and Magic'), 0, 60), 'text' => (string) ($g['content'] ?: 'Promo code'), 'attach' => $attach]]);
        }
        return $out;
    }

    /** Every letter of a mass mail that reached a player since the cutoff, rebuilt from the job's payload. */
    private static function massMail(int $cluster, string $from): array
    {
        try {
            $db = Db::get('db_sam');
            $jobs = $db->all(
                'SELECT DISTINCT j.id, j.payload FROM mass_mail_jobs j JOIN mass_mail_log l ON l.job_id = j.id WHERE j.server_id = ? AND l.timestamp >= ?',
                [$cluster, $from]
            );
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($jobs as $job) {
            $p = json_decode((string) $job['payload'], true) ?: [];
            $currency = ['exp' => (int) ($p['exp'] ?? 0), 'money' => (int) ($p['gold'] ?? 0), 'bindcash' => (int) ($p['bdiamond'] ?? 0),
                'cash' => (int) ($p['ydiamond'] ?? 0), 'attachvipexp' => (int) ($p['vipexp'] ?? 0)];
            $letters = [];
            foreach ($p['items'] ?? [] as $i => $item) { // the same letters as MassMail::batch
                $letters[] = ['itemid' => (string) $item['id'], 'itemnum' => (int) $item['num']] + ($i === 0 ? $currency : []);
            }
            $letters = $letters ?: [['itemid' => '-1'] + $currency];
            // The n-th log row of a player in this job is letter start_at + n (a failed letter ends the player's rows).
            $seen = [];
            foreach ($db->all('SELECT id, player_id, status, timestamp FROM mass_mail_log WHERE job_id = ? ORDER BY id', [(int) $job['id']]) as $l) {
                $pid = (string) $l['player_id'];
                $n = (int) ($p['start_at'][$pid] ?? 0) + ($seen[$pid] = ($seen[$pid] ?? -1) + 1);
                if ($l['status'] !== 'success' || (string) $l['timestamp'] < $from || !isset($letters[$n])) {
                    continue;
                }
                $a = $letters[$n];
                $what = mb_substr((string) ($p['title'] ?? ''), 0, 40) . ($a['itemid'] !== '-1' ? ' · #' . $a['itemid'] . ' ×' . $a['itemnum'] : '');
                $out[] = self::row('mm:' . $l['id'], 'mass_mail', (string) $l['timestamp'], '', $pid, '', '', $what,
                    [['title' => (string) ($p['title'] ?? ''), 'text' => (string) ($p['body'] ?? ''), 'attach' => $a]]);
            }
        }
        return $out;
    }

    /**
     * In-game purchases paid with site coins (game/samapi/Buybin.php): the coins were taken from the site balance and the
     * bill daemon credited the pack through the game's billing port (status 1), so the restore took the pack back.
     * Re-sent the same way with the same billno (the game answers 5 "already done" if it still has it), plus the daemon's
     * bonus letter when it went out then. Bills still pending (status 0) are the daemon's own job and are not listed.
     */
    private static function purchases(int $cluster, string $from, string $table): array
    {
        try {
            $list = Db::get()->all(
                "SELECT b.id, b.billno, b.uid, b.playerid, b.cpsid, b.goodsid, b.money, b.created_at, b.bonus_sent, u.username, u.lang
                   FROM $table b LEFT JOIN user u ON u.userId = b.uid
                  WHERE b.created_at >= ? AND b.status = 1 AND b.money IS NOT NULL
                    AND b.cpsid IN ('" . implode("','", self::clusterIds($cluster)) . "') AND b.playerid REGEXP '^[0-9]{1,20}$'
                  ORDER BY b.id",
                [$from]
            );
        } catch (\Throwable) {
            return []; // no such table on this site
        }
        $out = [];
        foreach ($list as $b) {
            $goods = (string) $b['goodsid'];
            $money = (int) $b['money'] ?: (self::BUY_PRICE[$goods] ?? 1);
            $letters = [['title' => '', 'text' => '', 'attach' => [], 'charge' => [
                'gameid' => 0, 'channelid' => 0, 'serverid' => (int) $b['cpsid'], 'playerid' => (string) $b['playerid'],
                'uid' => (string) $b['uid'], 'billno' => (string) $b['billno'], 'goodsid' => $goods, 'money' => $money, 'payext' => 1,
            ]]];
            $bonus = self::BUY_BONUS[$goods] ?? null;
            if ($bonus !== null && (int) $b['bonus_sent'] === 1) {
                $titles = self::BUY_BONUS_TITLE[(string) $b['lang']] ?? self::BUY_BONUS_TITLE['en'];
                $title = str_replace(':n', $bonus['name'], $titles[['week' => 1, 'month' => 2][$bonus['name']] ?? 0]);
                $letters[] = ['title' => $title, 'text' => $title, 'attach' => ['itemid' => '-1'] + array_diff_key($bonus, ['name' => 1])];
            }
            // Keyed by the billno, not the row id: the daemon moves week-old bills to billnotable_history.
            $bill = strtolower((string) $b['billno']);
            $out[] = self::row('bill:' . substr(ctype_xdigit($bill) ? $bill : sha1($bill), 0, 20), 'ingame_buy', (string) $b['created_at'], (string) ($b['username'] ?? $b['uid']),
                (string) $b['playerid'], '', (int) $b['cpsid'] !== $cluster ? 'alias' : '',
                $goods . ' · ' . $money . ' G' . (count($letters) > 1 ? ' + bonus' : ''), $letters);
        }
        return $out;
    }

    /**
     * Credits a bill again through the game's billing port, like the bill daemon (code 100 = done, 5 = the game already
     * has this billno). The billno makes it safe to repeat, so no connection / no answer is "unreachable" (can be sent again).
     * @return array{status: string, raw: string}
     */
    private static function charge(int $cluster, array $post): array
    {
        $url = (string) Config::get('resend.charge_url.' . $cluster, '');
        if ($url === '' && ($s = Iweb::server($cluster)) !== null) {
            $url = 'http://' . $s['host'] . ':10002/longtu/chargenotify';
        }
        if ($url === '') {
            return ['status' => Iweb::REJECTED, 'raw' => 'no billing url'];
        }
        // curl, like the bill daemon: a short connect timeout (a stream's 'timeout' does not cover connecting).
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post), CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 10]);
            $body = curl_exec($ch);
            $body = is_string($body) && curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 ? $body : false;
            curl_close($ch);
        } else {
            $body = @file_get_contents($url, false, stream_context_create(['http' => ['method' => 'POST', 'timeout' => 10,
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => http_build_query($post)]]));
        }
        $code = $body === false ? null : (json_decode($body, true)['code'] ?? null);
        $status = in_array((string) $code, ['100', '5'], true) ? Iweb::OK : ($code === null ? Iweb::UNREACHABLE : Iweb::REJECTED);
        return ['status' => $status, 'raw' => 'billing: ' . ($body === false ? 'no connection' : $body)];
    }

    // ---- helpers ----

    /** @return list<int> */
    private static function clusterIds(int $cluster): array
    {
        return [$cluster, ...(self::ALIASES[$cluster] ?? [])];
    }

    private static function row(string $key, string $source, string $at, string $user, string $char, string $name, string $warn, string $what, array $letters): array
    {
        return ['key' => $key, 'source' => $source, 'at' => $at, 'user' => $user, 'character' => $char, 'name' => $name,
            'missing' => false, 'warn' => $warn, 'what' => $what, 'letters' => $letters, 'state' => ''];
    }

    /** @return array<string, list<int>> servers each character id is on */
    private static function clustersOf(array $ids): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('strval', $ids))), 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach (Db::get()->all("SELECT CharacterId, ServerClusterId FROM characters WHERE CharacterId IN ($in)", $chunk) as $c) {
                $out[(string) $c['CharacterId']][] = (int) $c['ServerClusterId'];
            }
        }
        return $out;
    }

    /** @return array<string, array<string, mixed>> */
    private static function characters(int $cluster, array $ids): array
    {
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach (Db::get()->all("SELECT CharacterId, HostPlayerName, CreateTime FROM characters WHERE ServerClusterId = ? AND CharacterId IN ($in)", [(string) $cluster, ...$chunk]) as $c) {
                $out[(string) $c['CharacterId']] = $c;
            }
        }
        return $out;
    }

    /** CreateTime is a unix time from the role export, or a date string from older syncs. */
    private static function time(string $v): ?int
    {
        if ($v === '' || $v === '0') {
            return null;
        }
        return ctype_digit($v) ? (int) $v : (strtotime($v) ?: null);
    }

    /** @return array<string, array<int, string>> key => letter => status */
    private static function states(array $keys): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($keys)), 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach (Db::get()->all("SELECT rkey, letter, status FROM resend_log WHERE rkey IN ($in)", $chunk) as $s) {
                $out[(string) $s['rkey']][(int) $s['letter']] = (string) $s['status'];
            }
        }
        return $out;
    }

    /** '' = not sent yet, done, uncertain (no answer / in flight: check in the game), failed (can be sent again), partial. */
    private static function state(array $letters, int $total): string
    {
        if ($letters === []) {
            return '';
        }
        if (array_intersect($letters, [Iweb::NO_ANSWER, 'sending'])) {
            return 'uncertain';
        }
        if (array_intersect($letters, self::RETRYABLE)) {
            return 'failed';
        }
        return count(array_filter($letters, static fn ($s) => $s === Iweb::OK)) >= $total ? 'done' : 'partial';
    }

    /** Takes one letter for this run: a new row, or a failed one again. False = sent, in flight or uncertain already. */
    private static function claim(string $key, int $letter, int $cluster, string $char, string $admin): bool
    {
        $db = Db::get();
        if ($db->exec(
            "INSERT IGNORE INTO resend_log (rkey, letter, cluster, character_id, status, admin, created_at, updated_at) VALUES (?, ?, ?, ?, 'sending', ?, NOW(), NOW())",
            [$key, $letter, $cluster, $char, $admin]
        ) === 1) {
            return true;
        }
        $in = implode(',', array_fill(0, count(self::RETRYABLE), '?'));
        return $db->exec(
            "UPDATE resend_log SET status = 'sending', admin = ?, updated_at = NOW() WHERE rkey = ? AND letter = ? AND status IN ($in)",
            [$admin, $key, $letter, ...self::RETRYABLE]
        ) === 1;
    }
}
