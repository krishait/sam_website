<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Auth\Auth;
use Sam\Core\Db;
use Sam\Domain\AccountException;
use Sam\Repo\BalanceRepo;
use Sam\Repo\UserRepo;

/**
 * Admin actions on players. Every method checks permissions itself (not only the route),
 * writes the audit log and refuses to touch staff accounts unless the actor is an admin.
 */
final class UserAdmin
{
    public const CASE_TYPES = ['daily', 'weekly', 'premium'];

    /** @return list<array<string, mixed>> */
    public static function search(string $q, int $limit = 50): array
    {
        $db = Db::get();
        $q = trim($q);
        if ($q === '') {
            return $db->all(
                'SELECT id, userId, username, realName, email, usertype, verified, ban, ban_until, trn_date FROM user ORDER BY id DESC LIMIT ?',
                [$limit]
            );
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        return $db->all(
            "SELECT DISTINCT u.id, u.userId, u.username, u.realName, u.email, u.usertype, u.verified, u.ban, u.ban_until, u.trn_date
               FROM user u
               LEFT JOIN characters c ON c.AccountID = u.userId
              WHERE u.username LIKE ? OR u.realName LIKE ? OR u.email LIKE ? OR u.userId = ? OR u.id = ? OR c.HostPlayerName LIKE ? OR c.CharacterId = ?
              ORDER BY u.id DESC LIMIT ?",
            [$like, $like, $like, $q, ctype_digit($q) ? (int) $q : 0, $like, $q, $limit]
        );
    }

    public static function find(int $id): ?array
    {
        return Db::get()->one('SELECT * FROM user WHERE id = ?', [$id]);
    }

    /** Everything the user page shows. */
    public static function dossier(array $u): array
    {
        $db = Db::get();
        $id = (int) $u['id'];
        return [
            'balances' => BalanceRepo::forUser($id),
            'characters' => $db->all('SELECT CharacterId, HostPlayerName, ServerName, ServerClusterId, HostPlayerLevel, HostPlayerFightPower, LastLoginTime FROM characters WHERE AccountID = ?', [(string) $u['userId']]),
            'cases' => $db->all('SELECT case_type, available_count, last_opened_at FROM user_case_status WHERE user_id = ?', [$id]),
            'payments' => $db->all('SELECT amount, action, order_id, created_at FROM payments WHERE user_id = ? OR (user_id IS NULL AND username = ?) ORDER BY created_at DESC LIMIT 30', [$id, (string) $u['username']]),
            'logins' => $db->all('SELECT ip_address, user_agent, login_time FROM login_history WHERE user_id = ? ORDER BY login_time DESC LIMIT 15', [$id]),
            'inventory' => $db->all('SELECT ui.id AS slot_id, si.id, si.itemid, si.name_key, ui.quantity, ui.currency_type, ui.buy_price FROM user_inventory ui JOIN shop_items si ON si.id = ui.item_id WHERE ui.user_id = ? ORDER BY ui.quantity DESC LIMIT 200', [$id]),
            'bans' => $db->all('SELECT action, message, ban_until, chatban_until, admin, created_at FROM ban_history WHERE userId = ? ORDER BY created_at DESC LIMIT 15', [(string) $u['userId']]),
            'audit' => Audit::recent(20, $id),
        ];
    }

    public const TX_ACTIONS = ['purchase', 'send_to_char', 'case_open', 'sell', 'admin_penalty', 'direct_pvp_send', 'admin_recovery'];
    public const TX_PER_PAGE = 30;

    /**
     * The account's item operations, all of them (transaction_logs + transaction_logs_history), newest first, a page at
     * a time. $f: action, q (item: shop/game id or a part of the name in any language), character, server, from, to (Y-m-d).
     * Rows get the item's name and icon (shop item, else the game item). Both tables are read by user_id (indexed).
     * @return array{rows: list<array>, total: int, page: int, pages: int}
     */
    public static function itemLog(int $userId, array $f, int $page): array
    {
        $db = Db::get();
        // Re-sent letters (Admin → Re-send) and guild treasury moves are not in the logs: they come from resend_log and
        // guild_treasury_log and are merged in by date.
        $resend = [...self::resendRows($userId, $f), ...self::treasuryRows($userId, $f)];
        usort($resend, static fn ($a, $b) => $b['transaction_date'] <=> $a['transaction_date']);
        $onlyResend = in_array($f['action'] ?? '', ['resend', 'treasury', 'contest', 'mod_reward'], true);
        $where = ['t.user_id = ?'];
        $params = [$userId];
        if ($onlyResend) {
            $where[] = '0';
        } elseif (in_array($f['action'] ?? '', self::TX_ACTIONS, true)) {
            $where[] = 't.action_type = ?';
            $params[] = $f['action'];
        }
        $q = trim((string) ($f['q'] ?? ''));
        if ($q !== '') {
            [$shopIds, $gameIds] = self::itemIdsMatching($q);
            $or = [];
            if ($shopIds) {
                $or[] = 't.item_id IN (' . implode(',', $shopIds) . ')';
            }
            if ($gameIds) {
                $or[] = "t.item_ingame_id IN ('" . implode("','", $gameIds) . "')";
            }
            $where[] = $or ? '(' . implode(' OR ', $or) . ')' : '0';
        }
        if (preg_match('/^\d{1,20}$/', (string) ($f['character'] ?? ''))) {
            $where[] = 't.character_id = ?';
            $params[] = $f['character'];
        }
        if ((int) ($f['server'] ?? 0) > 0) {
            $where[] = 't.character_id IN (SELECT CharacterId FROM characters WHERE ServerClusterId = ?)';
            $params[] = (string) (int) $f['server'];
        }
        foreach (['from' => '>=', 'to' => '<'] as $k => $op) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($f[$k] ?? ''));
            if ($d) {
                $where[] = "t.transaction_date $op ?";
                $params[] = ($k === 'to' ? $d->modify('+1 day') : $d)->format('Y-m-d H:i:s');
            }
        }
        $cond = implode(' AND ', $where);
        $cols = 't.id, t.item_id, t.item_ingame_id, t.quantity, t.action_type, t.server_response, t.currency_used, t.price_paid, t.character_id, t.transaction_date';
        $parts = ["SELECT $cols, 0 AS archived FROM transaction_logs t WHERE $cond"];
        $all = $params;
        if (self::hasTable('transaction_logs_history')) {
            $parts[] = "SELECT $cols, 1 AS archived FROM transaction_logs_history t WHERE $cond";
            $all = [...$params, ...$params];
        }
        $union = implode(' UNION ALL ', $parts);
        $logTotal = $onlyResend ? 0 : (int) $db->value("SELECT COUNT(*) FROM ($union) x", $all);
        $total = $logTotal + count($resend);
        $pages = max(1, (int) ceil($total / self::TX_PER_PAGE));
        $page = max(1, min($pages, $page));
        $offset = ($page - 1) * self::TX_PER_PAGE;
        if ($resend === []) {
            $rows = $db->all("SELECT * FROM ($union) x ORDER BY transaction_date DESC, id DESC LIMIT " . self::TX_PER_PAGE . " OFFSET $offset", $all);
        } else {
            // The few re-sent rows go in by date: the log is read from the top up to this page and merged with them.
            $log = $onlyResend ? [] : $db->all("SELECT * FROM ($union) x ORDER BY transaction_date DESC, id DESC LIMIT " . ($offset + self::TX_PER_PAGE), $all);
            $merged = [...$log, ...$resend];
            usort($merged, static fn ($a, $b) => (string) $b['transaction_date'] <=> (string) $a['transaction_date']);
            $rows = array_slice($merged, $offset, self::TX_PER_PAGE);
        }
        foreach ($rows as &$r) {
            if ($r['action_type'] !== 'resend') {
                $r += self::itemView((int) $r['item_id'], (string) $r['item_ingame_id']);
            }
        }
        unset($r);
        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages];
    }

    /**
     * Letters of Admin → Re-send (resend_log) to the account's characters, one row per re-sent row (its letters together),
     * described from the row they repeat: an inventory / admin delivery (transaction_logs), a promo activation (gift_logs),
     * an in-game purchase (billnotable), a mass mail letter or an admin currency send. Same filters as the item log.
     * @return list<array> rows shaped like itemLog's, action_type 'resend', newest first
     */
    private static function resendRows(int $userId, array $f): array
    {
        $db = Db::get();
        if (!self::hasTable('resend_log')) {
            return [];
        }
        $account = (string) $db->value('SELECT userId FROM user WHERE id = ?', [$userId]);
        $chars = $account === '' ? [] : array_column($db->all('SELECT CharacterId FROM characters WHERE AccountID = ?', [$account]), 'CharacterId');
        if ($chars === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($chars), '?'));
        $letters = $db->all("SELECT rkey, letter, cluster, character_id, status, admin, created_at FROM resend_log WHERE character_id IN ($in) ORDER BY created_at", array_map('strval', $chars));
        $rows = [];
        foreach ($letters as $l) {
            $k = (string) $l['rkey'];
            $rows[$k] ??= ['key' => $k, 'cluster' => (int) $l['cluster'], 'character_id' => (string) $l['character_id'], 'transaction_date' => (string) $l['created_at'],
                'admin' => (string) $l['admin'], 'statuses' => []];
            $rows[$k]['statuses'][] = (string) $l['status'];
        }
        // What each re-sent row was, by its key's source.
        $byPrefix = [];
        foreach (array_keys($rows) as $k) {
            [$p, $id] = explode(':', $k, 2) + [1 => ''];
            $byPrefix[$p][] = $id;
        }
        $src = [];
        foreach (['tl' => 'transaction_logs', 'tlh' => 'transaction_logs_history'] as $p => $table) {
            $ids = array_map('intval', $byPrefix[$p] ?? []);
            if ($ids && self::hasTable($table)) {
                foreach ($db->all("SELECT id, item_id, item_ingame_id, quantity FROM $table WHERE id IN (" . implode(',', $ids) . ')') as $t) {
                    $src["$p:{$t['id']}"] = ['source' => 'delivery', 'shop' => (int) $t['item_id'], 'game' => (string) $t['item_ingame_id'], 'qty' => (int) $t['quantity'], 'cur' => ''];
                }
            }
        }
        if ($ids = array_map('intval', $byPrefix['gift'] ?? [])) {
            try {
                foreach (\Sam\Domain\Promo::db()->all('SELECT LogID, card_num, itemid, count, gold, ydiamond, bdiamond FROM gift_logs WHERE LogID IN (' . implode(',', $ids) . ')') as $g) {
                    $cur = array_filter(['gold' => (int) $g['gold'], 'diamonds' => (int) $g['ydiamond'], 'bound' => (int) $g['bdiamond']]);
                    $src['gift:' . $g['LogID']] = ['source' => 'promo', 'shop' => 0, 'game' => (int) $g['count'] > 0 ? (string) $g['itemid'] : '', 'qty' => (int) $g['count'],
                        'cur' => self::currencyText($cur), 'note' => (string) $g['card_num']];
                }
            } catch (\Throwable) {
            }
        }
        foreach ($byPrefix['bill'] ?? [] as $hex) {
            foreach (['billnotable', 'billnotable_history'] as $table) {
                $b = self::hasTable($table) ? $db->one("SELECT goodsid, money FROM $table WHERE billno LIKE ? LIMIT 1", [$hex . '%']) : null;
                if ($b) {
                    $src["bill:$hex"] = ['source' => 'ingame_buy', 'shop' => 0, 'game' => '', 'qty' => 0, 'cur' => (string) $b['money'] . ' G', 'note' => (string) $b['goodsid']];
                    break;
                }
            }
        }
        $out = [];
        foreach ($rows as $k => $r) {
            $s = $src[$k] ?? ['source' => str_starts_with($k, 'mm:') ? 'mass_mail' : (str_starts_with($k, 'audit:') ? 'admin_mail' : 'resend'), 'shop' => 0, 'game' => '', 'qty' => 0, 'cur' => ''];
            $ok = count(array_filter($r['statuses'], static fn ($x) => $x === 'ok'));
            $view = $s['shop'] > 0 || $s['game'] !== '' ? self::itemView($s['shop'], $s['game'])
                : ['item_name' => t('resend.src_' . $s['source']) . (isset($s['note']) && $s['note'] !== '' ? ': ' . $s['note'] : ''), 'item_icon' => ''];
            $out[] = $view + [
                'id' => 0, 'item_id' => $s['shop'], 'item_ingame_id' => $s['game'], 'quantity' => $s['qty'], 'action_type' => 'resend', 'source' => $s['source'],
                'currency_used' => $s['cur'], 'price_paid' => null, 'character_id' => $r['character_id'], 'cluster' => $r['cluster'],
                'transaction_date' => $r['transaction_date'], 'archived' => 0,
                'server_response' => sprintf('%d/%d ok%s · %s', $ok, count($r['statuses']), $ok < count($r['statuses']) ? ' (' . implode(', ', array_unique($r['statuses'])) . ')' : '', $r['admin']),
            ];
        }
        // The item log's filters.
        $action = (string) ($f['action'] ?? '');
        if ($action !== '' && $action !== 'resend') {
            return [];
        }
        $q = trim((string) ($f['q'] ?? ''));
        [$shopIds, $gameIds] = $q !== '' ? self::itemIdsMatching($q) : [[], []];
        $from = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($f['from'] ?? ''));
        $to = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($f['to'] ?? ''));
        $out = array_values(array_filter($out, static fn ($r) =>
            ($q === '' || in_array((int) $r['item_id'], $shopIds, true) || in_array((string) $r['item_ingame_id'], $gameIds, true) || str_contains(mb_strtolower($r['item_name']), mb_strtolower($q)))
            && (!preg_match('/^\d{1,20}$/', (string) ($f['character'] ?? '')) || $r['character_id'] === (string) $f['character'])
            && ((int) ($f['server'] ?? 0) <= 0 || $r['cluster'] === (int) $f['server'])
            && (!$from || $r['transaction_date'] >= $from->format('Y-m-d H:i:s'))
            && (!$to || $r['transaction_date'] < $to->modify('+1 day')->format('Y-m-d H:i:s'))));
        usort($out, static fn ($a, $b) => $b['transaction_date'] <=> $a['transaction_date']);
        return $out;
    }

    /** Guild treasury moves and delivered contest prizes of the account, with the item log's filters. @return list<array> */
    private static function treasuryRows(int $userId, array $f): array
    {
        $action = (string) ($f['action'] ?? '');
        $rows = [...(in_array($action, ['', 'treasury'], true) ? \Sam\Domain\GuildTreasury::adminRows($userId) : []),
            ...(in_array($action, ['', 'contest'], true) ? \Sam\Domain\Contests::adminRows($userId) : []),
            ...(in_array($action, ['', 'mod_reward'], true) ? \Sam\Domain\ModRewards::adminRows($userId) : [])];
        $q = trim((string) ($f['q'] ?? ''));
        [$shopIds] = $q !== '' ? self::itemIdsMatching($q) : [[]];
        $from = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($f['from'] ?? ''));
        $to = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($f['to'] ?? ''));
        return array_values(array_filter($rows, static fn ($r) =>
            ($q === '' || in_array($r['item_id'], $shopIds, true))
            && (!preg_match('/^\d{1,20}$/', (string) ($f['character'] ?? '')) || $r['character_id'] === (string) $f['character'])
            && ((int) ($f['server'] ?? 0) <= 0 || $r['cluster'] === (int) $f['server'])
            && (!$from || $r['transaction_date'] >= $from->format('Y-m-d H:i:s'))
            && (!$to || $r['transaction_date'] < $to->modify('+1 day')->format('Y-m-d H:i:s'))));
    }

    private static function currencyText(array $cur): string
    {
        return implode(', ', array_map(static fn ($k, $v) => number($v) . ' ' . t('admin.cur_' . $k), array_keys($cur), $cur));
    }

    /** Name and icon of an item: the site's shop item, else the game item, else "#id". @return array{item_name: string, item_icon: string} */
    public static function itemView(int $shopId, string $gameId): array
    {
        static $shop = null;
        $shop ??= array_column(Db::get()->all('SELECT id, name_key, icon FROM shop_items'), null, 'id');
        if (isset($shop[$shopId])) {
            return ['item_name' => \Sam\Core\Lang::item((string) $shop[$shopId]['name_key']), 'item_icon' => \Sam\Repo\ShopRepo::iconUrl((string) $shop[$shopId]['icon'])];
        }
        $g = ctype_digit($gameId) ? \Sam\Repo\GameItems::find((int) $gameId) : null;
        return ['item_name' => (string) ($g['name'] ?? ($gameId !== '' && $gameId !== '0' ? '#' . $gameId : '—')), 'item_icon' => (string) ($g['icon'] ?? '')];
    }

    /** Shop item ids and game item ids matching an id or a part of a name (any language). @return array{0: list<int>, 1: list<string>} */
    private static function itemIdsMatching(string $q): array
    {
        $needle = mb_strtolower($q);
        $shop = [];
        foreach (Db::get()->all('SELECT id, name_key, itemid FROM shop_items') as $s) {
            $names = mb_strtolower(implode(' ', \Sam\Repo\ItemNames::get((string) $s['name_key'])) . ' ' . $s['name_key']);
            if ((string) $s['id'] === $q || (string) $s['itemid'] === $q || str_contains($names, $needle)) {
                $shop[] = (int) $s['id'];
            }
        }
        $game = array_map(static fn ($g) => (string) (int) $g['id'], \Sam\Repo\GameItems::search($q, 200));
        if (ctype_digit($q)) {
            $game[] = $q;
        }
        return [array_values(array_unique($shop)), array_values(array_unique($game))];
    }

    private static function hasTable(string $name): bool
    {
        static $known = [];
        return $known[$name] ??= Db::get()->value(
            'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$name]) !== null;
    }

    // ---------- moderation (moderators + admins) ----------

    /** $hours = 0 -> permanent. */
    /** @return list<array{name: string, server: int, status: string}> result per character in the game */
    public static function ban(array $u, int $hours, string $reason): array
    {
        self::guardTarget($u);
        $until = $hours > 0 ? date('Y-m-d H:i:s', time() + $hours * 3600) : null;
        Db::get()->transaction(static function (Db $db) use ($u, $until, $reason): void {
            $db->exec('UPDATE user SET ban = 1, ban_until = ?, message = ? WHERE id = ?', [$until, $reason, (int) $u['id']]);
            $db->exec('DELETE FROM auth_tokens WHERE user_id = ?', [(int) $u['id']]);
        });
        Audit::banHistory($u, 'ban', $reason, 'account', $until, null);
        $game = GameBans::apply($u, 'login', $until, $reason);
        Audit::log('ban', $u, ['until' => $until ?? 'permanent', 'reason' => $reason, 'game' => $game]);
        return $game;
    }

    public static function unban(array $u): array
    {
        self::guardTarget($u);
        Db::get()->exec('UPDATE user SET ban = 0, ban_until = NULL WHERE id = ?', [(int) $u['id']]);
        Audit::banHistory($u, 'unban', null, 'account', null, null);
        $game = GameBans::lift($u, 'login');
        Audit::log('unban', $u, ['game' => $game]);
        return $game;
    }

    public static function chatBan(array $u, int $hours, string $reason): array
    {
        self::guardTarget($u);
        $until = $hours > 0 ? date('Y-m-d H:i:s', time() + $hours * 3600) : null;
        Db::get()->exec('UPDATE user SET chatban = 1, chatban_until = ? WHERE id = ?', [$until, (int) $u['id']]);
        Audit::banHistory($u, 'chatban', $reason, 'chat', null, $until);
        $game = GameBans::apply($u, 'talk', $until, $reason);
        Audit::log('chatban', $u, ['until' => $until ?? 'permanent', 'reason' => $reason, 'game' => $game]);
        return $game;
    }

    public static function chatUnban(array $u): array
    {
        self::guardTarget($u);
        Db::get()->exec('UPDATE user SET chatban = 0, chatban_until = NULL WHERE id = ?', [(int) $u['id']]);
        Audit::banHistory($u, 'chatunban', null, 'chat', null, null);
        $game = GameBans::lift($u, 'talk');
        Audit::log('chatunban', $u, ['game' => $game]);
        return $game;
    }

    // ---------- admin only ----------

    /**
     * Changes a balance. kind: 'donation' (counts for VIP, like the old 'admin_add'),
     * 'compensation' (does not count for VIP) or 'penalty' (negative).
     */
    public static function changeBalance(array $u, string $currency, int $amount, string $kind, string $reason): int
    {
        self::requireAdmin();
        if ($amount === 0 || abs($amount) > 10_000_000) {
            throw new AccountException('admin_amount');
        }
        if (trim($reason) === '') {
            throw new AccountException('admin_reason');
        }
        $action = match (true) {
            $amount < 0 => 'admin_sub',
            $kind === 'donation' => 'admin_add',
            default => 'admin_comp',
        };
        $new = Db::get()->transaction(static function (Db $db) use ($u, $currency, $amount, $action, $reason): int {
            $new = BalanceRepo::change($db, (int) $u['id'], $currency, $amount);
            if ($currency === 'goldcoins') {
                $db->exec(
                    'INSERT INTO payments (user_id, username, amount, action, order_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
                    [(int) $u['id'], (string) $u['username'], abs($amount), $action, 'ADM-' . date('ymdHis') . '-' . random_int(100, 999)]
                );
            }
            return $new;
        });
        Audit::log('balance', $u, ['currency' => $currency, 'amount' => $amount, 'kind' => $action, 'reason' => $reason, 'new_balance' => $new]);
        return $new;
    }

    /**
     * «Відновити підпис балансу»: writes the balance the admin confirmed (often the stored value itself) with a fresh
     * check, for a row whose check is broken. Admins only, a reason is required, old and new values go to the audit log.
     */
    public static function repairBalance(array $u, string $currency, int $value, string $reason): int
    {
        self::requireAdmin();
        if (!in_array($currency, BalanceRepo::CURRENCIES, true) || $value < 0 || $value > 1_000_000_000) {
            throw new AccountException('admin_amount');
        }
        if (mb_strlen(trim($reason)) < 5) {
            throw new AccountException('admin_reason');
        }
        $r = Db::get()->transaction(static fn (Db $db): array => BalanceRepo::repair($db, (int) $u['id'], $currency, $value));
        Audit::log('balance_repair', $u, ['currency' => $currency, 'old' => $r['old'], 'old_check_ok' => $r['old_valid'], 'new' => $value, 'reason' => $reason]);
        return $value;
    }

    public static function setPremium(array $u, int $days): void
    {
        self::requireAdmin();
        if ($days > 0) {
            Db::get()->exec(
                'UPDATE user SET premium = 1, premium_until = GREATEST(COALESCE(premium_until, NOW()), NOW()) + INTERVAL ? DAY WHERE id = ?',
                [$days, (int) $u['id']]
            );
        } else {
            Db::get()->exec('UPDATE user SET premium = 0, premium_until = NULL WHERE id = ?', [(int) $u['id']]);
        }
        Audit::log('premium', $u, ['days' => $days]);
    }

    /** Adds (or removes, negative) cases. Creates the row if missing (the old "add case" silently did nothing then). */
    public static function changeCases(array $u, string $type, int $delta): void
    {
        self::requireAdmin();
        if (!in_array($type, self::CASE_TYPES, true) || $delta === 0 || abs($delta) > 1000) {
            throw new AccountException('admin_amount');
        }
        Db::get()->transaction(static function (Db $db) use ($u, $type, $delta): void {
            $db->exec('INSERT IGNORE INTO user_case_status (user_id, case_type, available_count) VALUES (?, ?, 0)', [(int) $u['id'], $type]);
            $db->exec(
                'UPDATE user_case_status SET available_count = GREATEST(0, available_count + ?) WHERE user_id = ? AND case_type = ?',
                [$delta, (int) $u['id'], $type]
            );
        });
        Audit::log('cases', $u, ['type' => $type, 'delta' => $delta]);
    }

    public static function setRole(array $u, int $usertype): void
    {
        self::requireAdmin();
        if (!in_array($usertype, [UserRepo::ROLE_PLAYER, UserRepo::ROLE_ADMIN, UserRepo::ROLE_FROZEN, UserRepo::ROLE_MODERATOR], true)) {
            throw new AccountException('admin_amount');
        }
        if ((int) $u['id'] === Auth::id()) {
            throw new AccountException('admin_self');
        }
        Db::get()->exec('UPDATE user SET usertype = ? WHERE id = ?', [$usertype, (int) $u['id']]);
        if ($usertype === UserRepo::ROLE_FROZEN) {
            Db::get()->exec('DELETE FROM auth_tokens WHERE user_id = ?', [(int) $u['id']]);
        }
        Audit::log('role', $u, ['from' => (int) $u['usertype'], 'to' => $usertype]);
    }

    public static function verifyEmail(array $u): void
    {
        self::requireAdmin();
        Db::get()->exec('UPDATE user SET verified = 1, regist_token = NULL, regist_token_expiry = NULL WHERE id = ?', [(int) $u['id']]);
        Audit::log('verify_email', $u);
    }

    public static function resetTwoFactor(array $u): void
    {
        self::requireAdmin();
        Db::get()->exec('UPDATE user SET two_factor_method = 0, two_factor_secret = NULL, two_factor_code = NULL WHERE id = ?', [(int) $u['id']]);
        Audit::log('reset_2fa', $u);
    }

    /** Gives cases to every verified player (old "mass add case", but it also creates missing rows). */
    public static function massCases(string $type, int $count): int
    {
        self::requireAdmin();
        if (!in_array($type, self::CASE_TYPES, true) || $count < 1 || $count > 50) {
            throw new AccountException('admin_amount');
        }
        $n = Db::get()->exec(
            'INSERT INTO user_case_status (user_id, case_type, available_count)
             SELECT id, ?, ? FROM user WHERE usertype IN (1, 4) AND verified = 1 AND ban = 0
             ON DUPLICATE KEY UPDATE available_count = available_count + VALUES(available_count)',
            [$type, $count]
        );
        Audit::log('mass_cases', null, ['type' => $type, 'count' => $count, 'rows' => $n]);
        return $n;
    }

    private static function requireAdmin(): void
    {
        if ((int) (Auth::user()['usertype'] ?? 0) !== UserRepo::ROLE_ADMIN) {
            throw new AccountException('admin_forbidden');
        }
    }

    /** Moderators may not act on admins or other moderators. */
    private static function guardTarget(array $u): void
    {
        $actor = (int) (Auth::user()['usertype'] ?? 0);
        $target = (int) $u['usertype'];
        if ((int) $u['id'] === Auth::id()) {
            throw new AccountException('admin_self');
        }
        if ($actor !== UserRepo::ROLE_ADMIN && in_array($target, [UserRepo::ROLE_ADMIN, UserRepo::ROLE_MODERATOR], true)) {
            throw new AccountException('admin_forbidden');
        }
    }
}
