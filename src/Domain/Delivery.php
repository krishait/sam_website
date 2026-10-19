<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Game\Iweb;
use Sam\Repo\InventoryRepo;

/**
 * Sends items from the site inventory to a character as in-game mail.
 *
 *  1. In one transaction: check the character belongs to the player, lock the stack,
 *     take the items out and write a "pending" log row. Commit (so the lock is short).
 *  2. Send batches of max_stack over IWEB, one connection per mail.
 *  3. Put back whatever was not delivered and finish the log row.
 *
 * If PHP dies between 1 and 3, the log row stays "pending" with the quantity and the
 * character, so an admin can see exactly what to check and restore.
 */
final class Delivery
{
    /** @return array{sent: int, requested: int, returned: int, status: string} */
    public static function send(array $user, int $slotId, int $qty, string $characterId): array
    {
        $userId = (int) $user['id'];
        if (!preg_match('/^\d{1,20}$/', $characterId)) {
            throw new ShopException('bad_character');
        }

        $db = Db::get();
        // String comparison on purpose: "123abc" must never match character 123.
        $char = $db->one(
            'SELECT CharacterId, ServerClusterId, HostPlayerName FROM characters WHERE CharacterId = ? AND AccountID = ? LIMIT 1',
            [$characterId, (string) $user['userId']]
        );
        if ($char === null) {
            throw new ShopException('bad_character');
        }
        $cluster = (int) $char['ServerClusterId'];
        if (Iweb::server($cluster) === null) {
            throw new ShopException('server_unavailable');
        }

        $maxBatches = (int) Config::get('shop.send_max_batches', 20);

        // ---- 1. reserve ----
        [$slot, $logId] = $db->transaction(static function (Db $db) use ($userId, $slotId, $qty, $characterId, $maxBatches): array {
            $slot = InventoryRepo::slot($userId, $slotId, true);
            if ($slot === null) {
                throw new ShopException('not_found');
            }
            if ((int) $slot['can_be_sent_to_char'] !== 1 || !preg_match('/^\d{1,10}$/', (string) $slot['itemid'])) {
                throw new ShopException('not_sendable');
            }
            $stack = max(1, (int) $slot['max_stack']);
            $max = min((int) $slot['quantity'], $stack * $maxBatches);
            if ($qty < 1 || $qty > $max) {
                throw new ShopException('bad_quantity', ['max' => $max]);
            }

            InventoryRepo::take($db, (int) $slot['slot_id'], $qty, (int) $slot['quantity']);
            $db->exec(
                "INSERT INTO transaction_logs (user_id, character_id, item_id, item_ingame_id, quantity, action_type, server_response, currency_used, price_paid)
                 VALUES (?, ?, ?, ?, ?, 'send_to_char', 'pending', ?, 0)",
                [$userId, $characterId, (int) $slot['id'], (string) $slot['itemid'], $qty, (string) $slot['currency_type']]
            );
            return [$slot, $db->lastId()];
        });

        // ---- 2. deliver ----
        $stack = max(1, (int) $slot['max_stack']);
        $sent = 0;
        $status = Iweb::OK;
        $raw = '';
        try {
            while ($sent < $qty) {
                $batch = min($stack, $qty - $sent);
                $r = Iweb::mailItem(
                    $cluster,
                    $characterId,
                    (string) $slot['itemid'],
                    $batch,
                    (string) Config::get('shop.mail_title', 'Sword and Magic'),
                    (string) Config::get('shop.mail_text', 'Item from the website inventory')
                );
                $raw = $r['raw'];
                if ($r['status'] !== Iweb::OK) {
                    $status = $r['status'];
                    break;
                }
                $sent += $batch;
            }
        } catch (\Throwable $e) {
            $status = Iweb::UNREACHABLE;
            $raw = $e->getMessage();
        }

        // ---- 3. settle ----
        $returned = $qty - $sent;
        $db->transaction(static function (Db $db) use ($userId, $slot, $returned, $sent, $qty, $status, $raw, $logId): void {
            if ($returned > 0) {
                InventoryRepo::add($db, $userId, (int) $slot['id'], $returned, (float) $slot['buy_price'], (string) $slot['currency_type']);
            }
            $note = $sent === $qty ? 'ok' : sprintf('%s: sent %d/%d, returned %d. %s', $status, $sent, $qty, $returned, $raw);
            $db->exec(
                'UPDATE transaction_logs SET quantity = ?, server_response = ? WHERE id = ?',
                [$sent, mb_substr($note, 0, 255), $logId]
            );
        });

        return ['sent' => $sent, 'requested' => $qty, 'returned' => $returned, 'status' => $sent === $qty ? Iweb::OK : $status];
    }
}
