<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Domain\AccountException;
use Sam\Domain\Notifications;
use Sam\Game\Iweb;
use Sam\Repo\InventoryRepo;

/**
 * Admin → player → item operations, on a send to a character (send_to_char, transaction_logs or its history):
 * «Відправити повторно» mails the same items to the same character again (stack-sized letters, the game's final answer
 * decides, the character is checked with the game first) and «Повернути в інвентар сайту» puts them back into the
 * player's site inventory. delivery_actions (rkey = 'tl:<id>' / 'tlh:<id>', as resend_log) is the claim: one action
 * per send, the two exclude each other; only a failed re-send can be tried again or its rest returned. A send that
 * Admin → Повторна видача already re-sent, or whose re-send the game did not answer, gets no buttons. "pending" /
 * "uncertain" rows are also taken out of Admin → Deliveries, so nothing is given twice. Table: sql_delivery_actions.sql.
 */
final class DeliveryActions
{
    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'delivery_actions'"
        ) !== null;
    }

    /**
     * For the item operations page: per rkey the admin action row and whether Повторна видача re-sent it.
     * @param list<string> $keys
     * @return array<string, array{action: ?array, resent: bool}>
     */
    public static function states(array $keys): array
    {
        $out = array_fill_keys($keys, ['action' => null, 'resent' => false]);
        if ($keys === []) {
            return $out;
        }
        $in = implode(',', array_fill(0, count($keys), '?'));
        if (self::ready()) {
            foreach (Db::get()->all("SELECT * FROM delivery_actions WHERE rkey IN ($in)", $keys) as $a) {
                $out[$a['rkey']]['action'] = $a;
            }
        }
        try {
            foreach (Db::get()->all("SELECT DISTINCT rkey FROM resend_log WHERE status IN ('ok', 'sending', 'no_answer') AND rkey IN ($in)", $keys) as $r) {
                $out[$r['rkey']]['resent'] = true;
            }
        } catch (\Throwable) {
            // no resend_log on this site
        }
        return $out;
    }

    /** The keys Admin → Повторна видача must skip (an admin already acted on them here). @param list<string> $keys @return array<string, true> */
    public static function handled(array $keys): array
    {
        if (!self::ready() || $keys === []) {
            return [];
        }
        $out = [];
        foreach (array_chunk($keys, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach (Db::get()->all("SELECT rkey FROM delivery_actions WHERE status <> 'failed' AND rkey IN ($in)", $chunk) as $r) {
                $out[(string) $r['rkey']] = true;
            }
        }
        return $out;
    }

    /** Puts the send's items (what is left after a partial re-send) back into the player's site inventory. */
    public static function returnItems(int $userId, string $rkey, string $admin): array
    {
        $row = self::row($userId, $rkey);
        $result = Db::get()->transaction(static function (Db $db) use ($row, $rkey, $admin): array {
            $qty = self::claim($db, $row, $rkey, 'return', $admin);
            // An "uncertain" send keeps the stack's price and currency (the items go back as they were); any other: the
            // unsellable free stack (sendable, not sellable: the price paid is not known per send).
            $u = ShopAdmin::parseUncertain((string) $row['server_response']);
            $currency = (string) $row['currency_used'];
            $u !== null && in_array($currency, [...\Sam\Repo\BalanceRepo::CURRENCIES, 'free'], true)
                ? InventoryRepo::add($db, (int) $row['user_id'], (int) $row['item_id'], $qty, $u['price'], $currency)
                : InventoryRepo::add($db, (int) $row['user_id'], (int) $row['item_id'], $qty, 0, InventoryRepo::returnStack($currency));
            $db->exec("UPDATE delivery_actions SET status = 'returned', response = ?, updated_at = NOW() WHERE rkey = ?", ['returned ' . $qty, $rkey]);
            return ['qty' => $qty];
        });
        Audit::log('delivery_admin_return', self::target((int) $row['user_id']), ['send' => $rkey, 'item' => (int) $row['item_id'], 'quantity' => $result['qty'], 'character' => (string) $row['character_id']]);
        Notifications::notify((int) $row['user_id'], 'info', 'notif.ev_delivery_back', ['item' => self::itemName((int) $row['item_id'])], '/inventory');
        return $result;
    }

    /** Mails the send's items (what is left after a partial re-send) to the same character again. */
    public static function resend(int $userId, string $rkey, string $admin): array
    {
        $row = self::row($userId, $rkey);
        if (!preg_match('/^\d{1,10}$/', (string) $row['item_ingame_id']) || !preg_match('/^\d{1,20}$/', (string) $row['character_id'])) {
            throw new AccountException('admin_not_pending');
        }
        $cluster = self::cluster($row);
        $owner = (string) Db::get()->value('SELECT userId FROM user WHERE id = ?', [(int) $row['user_id']]);
        $game = Iweb::lookup($cluster, (string) $row['character_id']);
        if ($game['state'] === 'missing' || ($game['state'] === 'found'
                && ((string) $game['info']['accountid'] !== $owner || ($game['info']['isdel'] ?? '') === '是'))) {
            throw new AccountException('delivery_character_gone'); // lost with a restore or someone else's now: nothing sent
        }
        $qty = Db::get()->transaction(static fn (Db $db) => self::claim($db, $row, $rkey, 'resend', $admin, $cluster));

        $stack = max(1, (int) Db::get()->value('SELECT max_stack FROM shop_items WHERE id = ?', [(int) $row['item_id']]) ?: $qty);
        $sent = 0;
        $status = Iweb::OK;
        $raw = '';
        while ($sent < $qty) {
            $n = min($stack, $qty - $sent);
            try {
                $r = Iweb::mail($cluster, (string) $row['character_id'], (string) Config::get('shop.mail_title', 'Sword and Magic'),
                    (string) Config::get('resend.mail_text', 'Restored delivery'), ['itemid' => (string) $row['item_ingame_id'], 'itemnum' => $n]);
            } catch (\Throwable $e) {
                $r = ['status' => Iweb::NO_ANSWER, 'raw' => $e->getMessage()];
            }
            $raw = (string) $r['raw'];
            if ($r['status'] !== Iweb::OK) {
                $status = $r['status'];
                break;
            }
            $sent += $n;
        }
        // No answer to a letter: it may be in the game, so the send is locked ("uncertain") and never re-sent or returned here.
        $final = $sent === $qty ? 'ok' : ($status === Iweb::NO_ANSWER ? 'uncertain' : 'failed');
        Db::get()->exec('UPDATE delivery_actions SET status = ?, done_qty = done_qty + ?, response = ?, updated_at = NOW() WHERE rkey = ?',
            [$final, $sent, mb_substr($status . ' ' . $raw, 0, 255), $rkey]);
        Audit::log('delivery_admin_resend', self::target((int) $row['user_id']),
            ['send' => $rkey, 'item' => (int) $row['item_ingame_id'], 'quantity' => $qty, 'sent' => $sent, 'status' => $final, 'server' => $cluster, 'character' => (string) $row['character_id']]);
        if ($sent > 0) {
            Notifications::notify((int) $row['user_id'], 'success', 'notif.ev_delivery_resent', ['item' => self::itemName((int) $row['item_id']), 'n' => $sent]);
        }
        return ['qty' => $qty, 'sent' => $sent, 'status' => $final, 'reason' => $status];
    }

    /**
     * Claims the send for an action inside $db's transaction: a new delivery_actions row, or a failed re-send taken
     * again; never a send that Повторна видача re-sent. "pending" / "uncertain" rows of transaction_logs leave Admin →
     * Deliveries. @return int how many items the action covers
     */
    private static function claim(Db $db, array $row, string $rkey, string $action, string $admin, int $cluster = 0): int
    {
        if (!self::ready()) {
            throw new AccountException('admin_not_pending');
        }
        try {
            if ($db->value("SELECT 1 FROM resend_log WHERE rkey = ? AND status IN ('ok', 'sending', 'no_answer') LIMIT 1", [$rkey]) !== null) {
                throw new AccountException('delivery_resent');
            }
        } catch (\mysqli_sql_exception) {
            // no resend_log on this site
        }
        if (str_starts_with($rkey, 'tl:')) {
            $live = $db->one('SELECT server_response FROM transaction_logs WHERE id = ? FOR UPDATE', [(int) substr($rkey, 3)]);
            $note = (string) ($live['server_response'] ?? '');
            if ($note === 'pending' && strtotime((string) $row['transaction_date']) > time() - 300) {
                throw new AccountException('delivery_in_flight'); // the send itself may still be running
            }
            if (str_starts_with($note, 'returned') || $note === '') {
                throw new AccountException('delivery_done');
            }
        }
        $a = $db->one('SELECT * FROM delivery_actions WHERE rkey = ? FOR UPDATE', [$rkey]);
        if ($a === null) {
            $qty = (int) $row['quantity'];
            if ($qty < 1) {
                throw new AccountException('delivery_done');
            }
            $db->exec("INSERT INTO delivery_actions (rkey, action, status, quantity, cluster, admin) VALUES (?, ?, 'sending', ?, ?, ?)", [$rkey, $action, $qty, $cluster, $admin]);
        } elseif ($a['status'] === 'failed' && (int) $a['quantity'] > (int) $a['done_qty']) {
            $qty = (int) $a['quantity'] - (int) $a['done_qty'];
            $db->exec("UPDATE delivery_actions SET action = ?, status = 'sending', admin = ?, cluster = ?, updated_at = NOW() WHERE rkey = ?", [$action, $admin, $cluster, $rkey]);
        } else {
            throw new AccountException('delivery_done');
        }
        if (str_starts_with($rkey, 'tl:') && ($note === 'pending' || str_starts_with($note, 'uncertain'))) {
            $db->exec('UPDATE transaction_logs SET server_response = ? WHERE id = ?', [$action === 'return' ? 'returned by admin' : 'resent by admin', (int) substr($rkey, 3)]);
        }
        return $qty;
    }

    /** The send row of the player (send_to_char only). */
    private static function row(int $userId, string $rkey): array
    {
        if (!preg_match('/^(tl|tlh):(\d{1,20})$/', $rkey, $m)) {
            throw new AccountException('admin_not_pending');
        }
        $table = $m[1] === 'tl' ? 'transaction_logs' : 'transaction_logs_history';
        try {
            $row = Db::get()->one("SELECT * FROM $table WHERE id = ? AND user_id = ? AND action_type = 'send_to_char'", [(int) $m[2], $userId]);
        } catch (\Throwable) {
            $row = null;
        }
        if ($row === null || (int) $row['item_id'] < 1) {
            throw new AccountException('admin_not_pending');
        }
        return $row;
    }

    /** The send's server: from an "uncertain" note, else the only server the character id is on. */
    private static function cluster(array $row): int
    {
        $u = ShopAdmin::parseUncertain((string) $row['server_response']);
        if ($u !== null) {
            return $u['server'];
        }
        $on = array_map('intval', array_column(Db::get()->all('SELECT ServerClusterId FROM characters WHERE CharacterId = ?', [(string) $row['character_id']]), 'ServerClusterId'));
        if (count($on) !== 1 || Iweb::server($on[0]) === null) {
            throw new AccountException(count($on) > 1 ? 'delivery_several_servers' : 'delivery_character_gone');
        }
        return $on[0];
    }

    private static function target(int $userId): array
    {
        return ['id' => $userId, 'username' => (string) Db::get()->value('SELECT username FROM user WHERE id = ?', [$userId])];
    }

    private static function itemName(int $itemId): string
    {
        return \Sam\Core\Lang::item((string) Db::get()->value('SELECT name_key FROM shop_items WHERE id = ?', [$itemId]));
    }
}
