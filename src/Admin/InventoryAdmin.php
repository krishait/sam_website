<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Auth\Auth;
use Sam\Core\Db;
use Sam\Domain\AccountException;
use Sam\Domain\Notifications;
use Sam\Repo\InventoryRepo;
use Sam\Repo\UserRepo;

/**
 * Admin → player → inventory: set a stack's count (up or down; 0 destroys it) with a required reason. The stack row is
 * locked (FOR UPDATE, the same lock a player's send / sell takes) and must still hold the count the admin saw, otherwise
 * nothing changes ("the stack changed, reload"). The stack keeps its currency (free / paid) and unit price. Every change
 * is a transaction_logs row (admin_penalty = fewer, admin_recovery = more; no character, server_response
 * "inventory a→b · reason · admin") shown in the player's item operations, an admin log line and, if asked, a neutral
 * notification to the player. Admins only.
 */
final class InventoryAdmin
{
    /** @return array{old: int, new: int, item: string} */
    public static function setQuantity(array $u, int $slotId, int $expected, int $new, string $reason, bool $notify): array
    {
        $me = Auth::user();
        if ((int) ($me['usertype'] ?? 0) !== UserRepo::ROLE_ADMIN) {
            throw new AccountException('admin_forbidden');
        }
        // utf8mb3 log column: no 4-byte characters (emoji)
        $reason = mb_substr(trim(preg_replace('/[\x{10000}-\x{10FFFF}\p{Cc}]/u', '', $reason) ?? ''), 0, 120);
        if ($reason === '') {
            throw new AccountException('inv_reason');
        }
        if ($new < 0 || $new > 1_000_000_000) {
            throw new AccountException('admin_amount');
        }
        $userId = (int) $u['id'];
        $admin = (string) $me['username'];
        $r = Db::get()->transaction(static function (Db $db) use ($userId, $slotId, $expected, $new, $reason, $admin): array {
            $slot = InventoryRepo::slot($userId, $slotId, true);
            if ($slot === null || (int) $slot['quantity'] !== $expected) {
                throw new AccountException('inv_changed'); // a send / sell / case happened since the page was loaded
            }
            $old = (int) $slot['quantity'];
            if ($new === $old) {
                throw new AccountException('inv_same');
            }
            if ($new === 0) {
                $db->exec('DELETE FROM user_inventory WHERE id = ?', [$slotId]);
            } else {
                $db->exec('UPDATE user_inventory SET quantity = ? WHERE id = ?', [$new, $slotId]);
            }
            $db->exec(
                'INSERT INTO transaction_logs (user_id, character_id, item_id, item_ingame_id, quantity, action_type, server_response, currency_used, price_paid)
                 VALUES (?, NULL, ?, ?, ?, ?, ?, ?, 0)',
                [$userId, (int) $slot['id'], (string) $slot['itemid'], abs($new - $old), $new < $old ? 'admin_penalty' : 'admin_recovery',
                 mb_substr(sprintf('inventory %d→%d · %s · %s', $old, $new, $reason, $admin), 0, 255), (string) $slot['currency_type']]
            );
            return ['old' => $old, 'new' => $new, 'item' => (string) $slot['name'], 'item_id' => (int) $slot['id'], 'currency' => (string) $slot['currency_type']];
        });
        Audit::log($new === 0 ? 'inventory_destroy' : 'inventory_set', $u,
            ['slot' => $slotId, 'item' => $r['item_id'], 'from' => $r['old'], 'to' => $r['new'], 'currency' => $r['currency'], 'reason' => $reason]);
        if ($notify) {
            Notifications::notify($userId, 'info', 'notif.ev_inventory_admin', ['item' => $r['item'], 'from' => $r['old'], 'to' => $r['new']], '/inventory');
        }
        return $r;
    }
}
