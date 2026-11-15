<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Core\Db;

/**
 * Admin → Огляд: who was most active on the site in the last 24 hours and which accounts look abnormal. Read only: it
 * counts rows the site already writes (logins, item operations, reward claims, balance operations, votes and stakes,
 * chat and comments); tables that are not created yet are skipped. Kept 5 minutes in storage/cache (a few scans of the
 * logs per page view would be too much on a busy day); «Оновити» recounts.
 *
 * Rules (thresholds below, all over the last 24 hours unless said otherwise):
 *  - burst: BURST or more actions (items, claims, balance, votes; not logins or chat) inside one minute, or CHAT_BURST
 *    chat messages / comments inside one minute;
 *  - shared IP: an IP that logged in to IP_ACCOUNTS or more accounts in the last IP_DAYS days;
 *  - repeated: the same item operation (action + item) REPEAT times or more, or the same balance operation (action +
 *    amount) PAY_REPEAT times or more;
 *  - mass sends: SENDS or more sends of items to characters, or to SEND_CHARS or more different characters.
 */
final class ActivityWatch
{
    public const BURST = 20;
    public const CHAT_BURST = 15;
    public const IP_ACCOUNTS = 3;
    public const IP_DAYS = 7;
    public const REPEAT = 30;
    public const PAY_REPEAT = 10;
    public const SENDS = 30;
    public const SEND_CHARS = 5;
    private const TTL = 300;

    /**
     * Event sources: kind => [table, user column, time column, extra condition]. Several tables may share a kind.
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    private const SOURCES = [
        ['login', 'login_history', 'user_id', 'login_time', ''],
        ['items', 'transaction_logs', 'user_id', 'transaction_date', "action_type NOT IN ('admin_penalty', 'admin_recovery')"],
        ['claims', 'quest_claims', 'user_id', 'claimed_at', ''],
        ['claims', 'vip_reward_claims', 'user_id', 'claimed_at', ''],
        ['claims', 'bp_claims', 'user_id', 'claimed_at', ''],
        ['claims', 'checkin_days', 'user_id', 'created_at', ''],
        ['claims', 'checkin_bonus', 'user_id', 'claimed_at', ''],
        ['claims', 'comeback_claims', 'user_id', 'claimed_at', ''],
        ['claims', 'referral_claims', 'user_id', 'claimed_at', ''],
        ['claims', 'guild_goal_claims', 'user_id', 'claimed_at', ''],
        ['claims', 'guild_reward_claims', 'user_id', 'claimed_at', ''],
        ['claims', 'mentorship_claims', 'user_id', 'claimed_at', ''],
        ['claims', 'site_event_opens', 'user_id', 'created_at', ''],
        ['balance', 'payments', 'user_id', 'created_at', "action NOT LIKE 'admin%'"],
        ['votes', 'predictions', 'user_id', 'created_at', ''],
        ['votes', 'election_votes', 'user_id', 'created_at', ''],
        ['votes', 'art_votes', 'user_id', 'created_at', ''],
        ['chat', 'messages', 'sender_id', '`timestamp`', ''],
        ['chat', 'comments', 'user_id', 'created_at', ''],
    ];
    public const KINDS = ['login', 'items', 'claims', 'balance', 'votes', 'chat'];

    /** @return array{at: int, top: list<array>, flags: list<array>} */
    public static function report(bool $fresh = false): array
    {
        $file = BASE_PATH . '/storage/cache/activity_watch.json';
        if (!$fresh) {
            $d = json_decode((string) @file_get_contents($file), true);
            if (is_array($d) && (int) ($d['at'] ?? 0) > time() - self::TTL) {
                return $d;
            }
        }
        $d = ['at' => time(), 'top' => self::top(), 'flags' => self::flags()];
        @file_put_contents($file, json_encode($d, JSON_UNESCAPED_UNICODE), LOCK_EX);
        return $d;
    }

    /** The 10 accounts with the most actions in the last 24 hours, with the count per kind. */
    public static function top(int $limit = 10): array
    {
        $union = self::union(self::KINDS);
        if ($union === null) {
            return [];
        }
        $per = [];
        foreach (Db::get()->all("SELECT u, k, COUNT(*) AS n FROM ($union[0]) x WHERE u > 0 GROUP BY u, k", $union[1]) as $r) {
            $per[(int) $r['u']][$r['k']] = (int) $r['n'];
        }
        uasort($per, static fn ($a, $b) => array_sum($b) <=> array_sum($a));
        $per = array_slice($per, 0, $limit, true);
        $names = self::names(array_keys($per));
        $out = [];
        foreach ($per as $uid => $kinds) {
            $out[] = ['id' => $uid, 'name' => $names[$uid] ?? '#' . $uid, 'total' => array_sum($kinds), 'kinds' => $kinds];
        }
        return $out;
    }

    /** Accounts that match a rule: one row per account with every reason found. */
    public static function flags(): array
    {
        $db = Db::get();
        $since = date('Y-m-d H:i:s', time() - 86400);
        $why = []; // user id => list of [rule, text params]
        // Bursts inside one minute
        foreach ([[['items', 'claims', 'balance', 'votes'], self::BURST, 'burst'], [['chat'], self::CHAT_BURST, 'chat_burst']] as [$kinds, $limit, $rule]) {
            $union = self::union($kinds);
            if ($union === null) {
                continue;
            }
            foreach ($db->all("SELECT u, MAX(n) AS peak, COUNT(*) AS minutes FROM (SELECT u, DATE_FORMAT(t, '%Y-%m-%d %H:%i') AS m, COUNT(*) AS n FROM ($union[0]) x
                               WHERE u > 0 GROUP BY u, m HAVING n >= ?) y GROUP BY u", [...$union[1], $limit]) as $r) {
                $why[(int) $r['u']][] = [$rule, ['n' => (int) $r['peak'], 'm' => (int) $r['minutes']]];
            }
        }
        // Many accounts from one IP
        if (self::has('login_history')) {
            foreach ($db->all('SELECT ip_address, GROUP_CONCAT(DISTINCT user_id) AS users, COUNT(DISTINCT user_id) AS n FROM login_history
                               WHERE login_time >= NOW() - INTERVAL ' . self::IP_DAYS . ' DAY AND ip_address <> \'\' GROUP BY ip_address HAVING n >= ? ORDER BY n DESC LIMIT 50',
                [self::IP_ACCOUNTS]) as $r) {
                $ids = array_map('intval', explode(',', (string) $r['users']));
                foreach ($ids as $uid) {
                    $why[$uid][] = ['ip', ['ip' => self::maskIp((string) $r['ip_address']), 'n' => (int) $r['n'], 'ids' => $ids]];
                }
            }
        }
        if (self::has('transaction_logs')) {
            // The same item operation over and over
            foreach ($db->all("SELECT user_id, action_type, item_id, COUNT(*) AS n FROM transaction_logs WHERE transaction_date >= ?
                               AND action_type IN ('purchase', 'sell', 'case_open') GROUP BY user_id, action_type, item_id HAVING n >= ? ORDER BY n DESC LIMIT 100",
                [$since, self::REPEAT]) as $r) {
                $why[(int) $r['user_id']][] = ['repeat_item', ['a' => (string) $r['action_type'], 'item' => (int) $r['item_id'], 'n' => (int) $r['n']]];
            }
            // Mass sends to characters
            foreach ($db->all("SELECT user_id, COUNT(*) AS n, COUNT(DISTINCT character_id) AS chars FROM transaction_logs WHERE transaction_date >= ?
                               AND action_type IN ('send_to_char', 'direct_pvp_send') GROUP BY user_id HAVING n >= ? OR chars >= ? ORDER BY n DESC LIMIT 100",
                [$since, self::SENDS, self::SEND_CHARS]) as $r) {
                $why[(int) $r['user_id']][] = ['sends', ['n' => (int) $r['n'], 'c' => (int) $r['chars']]];
            }
        }
        if (self::has('payments')) {
            foreach ($db->all("SELECT user_id, action, amount, COUNT(*) AS n FROM payments WHERE created_at >= ? AND action NOT LIKE 'admin%'
                               GROUP BY user_id, action, amount HAVING n >= ? ORDER BY n DESC LIMIT 100", [$since, self::PAY_REPEAT]) as $r) {
                $why[(int) $r['user_id']][] = ['repeat_pay', ['a' => (string) $r['action'], 'amount' => (int) $r['amount'], 'n' => (int) $r['n']]];
            }
        }
        unset($why[0]);
        $names = self::names(array_unique(array_merge(array_keys($why), ...array_map(
            static fn ($list) => array_merge([], ...array_map(static fn ($w) => $w[1]['ids'] ?? [], $list)), array_values($why) ?: [[]]))));
        $out = [];
        foreach ($why as $uid => $list) {
            foreach ($list as &$w) {
                if (isset($w[1]['ids'])) {
                    $w[1]['others'] = array_values(array_map(static fn ($id) => ['id' => $id, 'name' => $names[$id] ?? '#' . $id],
                        array_filter($w[1]['ids'], static fn ($id) => $id !== $uid)));
                    unset($w[1]['ids']);
                }
            }
            unset($w);
            $out[] = ['id' => $uid, 'name' => $names[$uid] ?? '#' . $uid, 'staff' => in_array($uid, self::staff(), true), 'why' => $list];
        }
        // Most reasons first, then the strongest burst
        usort($out, static fn ($a, $b) => [count($b['why']), $b['why'][0][1]['n'] ?? 0] <=> [count($a['why']), $a['why'][0][1]['n'] ?? 0]);
        return array_slice($out, 0, 100);
    }

    /** "SELECT user, time, kind" over the existing tables of these kinds, since 24 hours ago. @return array{0: string, 1: list<string>}|null */
    private static function union(array $kinds): ?array
    {
        $since = date('Y-m-d H:i:s', time() - 86400);
        $parts = [];
        $params = [];
        foreach (self::SOURCES as [$kind, $table, $user, $time, $cond]) {
            if (!in_array($kind, $kinds, true) || !self::has($table)) {
                continue;
            }
            $parts[] = "SELECT $user AS u, $time AS t, '$kind' AS k FROM $table WHERE $time >= ?" . ($cond !== '' ? " AND $cond" : '');
            $params[] = $since;
        }
        return $parts === [] ? null : [implode(' UNION ALL ', $parts), $params];
    }

    private static function has(string $table): bool
    {
        static $tables = null;
        $tables ??= array_flip(array_column(Db::get()->all('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'), 'TABLE_NAME'));
        return isset($tables[$table]);
    }

    /** @return array<int, string> */
    private static function names(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn ($i) => $i > 0));
        if ($ids === []) {
            return [];
        }
        return array_column(Db::get()->all('SELECT id, username FROM user WHERE id IN (' . implode(',', $ids) . ')'), 'username', 'id');
    }

    /** @return list<int> admins and moderators (they test things and are shown with a mark, not hidden) */
    private static function staff(): array
    {
        static $ids = null;
        return $ids ??= array_map('intval', array_column(Db::get()->all('SELECT id FROM user WHERE usertype IN (2, 4)'), 'id'));
    }

    /** 203.0.113.* / 2001:db8:1:2:* - enough to see the same network without the full address on screen. */
    private static function maskIp(string $ip): string
    {
        if (str_contains($ip, ':')) {
            return implode(':', array_slice(explode(':', $ip), 0, 4)) . ':*';
        }
        $p = explode('.', $ip);
        return count($p) === 4 ? "$p[0].$p[1].$p[2].*" : $ip;
    }
}
