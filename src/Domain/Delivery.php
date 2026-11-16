<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Admin\ShopAdmin;
use Sam\Game\Iweb;
use Sam\Repo\CharacterRepo;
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
    /**
     * $character: "<server>:<CharacterId>" (CharacterRepo::ref), so a character id that exists on two servers
     * always reaches the one the player picked. $path says where the send came from (inventory, vip) for the admin list.
     *
     * A letter the game never answered (Iweb::NO_ANSWER) may have arrived: those items are neither returned nor counted
     * as sent but logged as "uncertain" for Admin → Deliveries (ShopAdmin::stuckDeliveries), so nothing is given twice.
     * @return array{sent: int, requested: int, returned: int, uncertain: int, status: string}
     */
    public static function send(array $user, int $slotId, int $qty, string $character, string $path = 'inventory'): array
    {
        $userId = (int) $user['id'];
        $char = CharacterRepo::ownedBy((string) $user['userId'], $character);
        if ($char === null) {
            throw new ShopException('bad_character');
        }
        $db = Db::get();
        $characterId = (string) $char['CharacterId'];
        $cluster = (int) $char['ServerClusterId'];
        // A new server bonus stack goes only to its server: checked before anything asks the game.
        $bound = InventoryRepo::boundServer((string) (InventoryRepo::slot($userId, $slotId)['currency_type'] ?? ''));
        $boundChar = InventoryRepo::boundChar((string) (InventoryRepo::slot($userId, $slotId)['currency_type'] ?? ''));
        if ($boundChar !== null && ($boundChar !== $characterId || $bound !== $cluster)) {
            // Taken from a guild treasury for one character: only that one (not the account's stronger ones).
            $owner = CharacterRepo::ownedBy((string) $user['userId'], $bound . ':' . $boundChar);
            throw new ShopException('wrong_character', ['name' => $owner !== null ? char_name($owner) : '#' . $boundChar]);
        }
        if ($bound !== null && $bound !== $cluster) {
            throw new ShopException('wrong_server', ['server' => \Sam\Domain\ServerLaunch::serverName($bound)]);
        }
        if (Iweb::server($cluster) === null) {
            throw new ShopException('server_unavailable');
        }
        // The site's character list can be out of date (a game database restore loses characters and re-issues their
        // role ids to new characters until the next hourly import): the game's own record decides, before anything is
        // taken from the inventory. The game accepts mail to such a role id ("ok"), so the letter would be lost or reach
        // someone else. No answer from the game: the letter itself tells (unreachable / no answer are handled below).
        $game = Iweb::lookup($cluster, $characterId);
        if ($game['state'] === 'missing' || ($game['state'] === 'found'
                && ((string) $game['info']['accountid'] !== (string) $user['userId'] || ($game['info']['isdel'] ?? '') === '是'))) {
            error_log(sprintf('delivery refused: character %d:%s is %s in the game (user %d)', $cluster, $characterId,
                $game['state'] === 'missing' ? 'missing' : 'another account\'s or deleted', $userId));
            throw new ShopException('character_gone');
        }

        $maxBatches = (int) Config::get('shop.send_max_batches', 20);

        // ---- 1. reserve ----
        [$slot, $logId] = $db->transaction(static function (Db $db) use ($userId, $slotId, $qty, $characterId, $maxBatches): array {
            $slot = InventoryRepo::slot($userId, $slotId, true);
            if ($slot === null) {
                throw new ShopException('not_found');
            }
            $cur = GameCurrency::parse((string) $slot['itemid']); // a game currency: gold, diamonds ... as an attachment
            if ((int) $slot['can_be_sent_to_char'] !== 1 || ($cur === null && !preg_match('/^\d{1,10}$/', (string) $slot['itemid']))) {
                throw new ShopException('not_sendable');
            }
            $stack = $cur !== null ? GameCurrency::perLetter($cur) : max(1, (int) $slot['max_stack']);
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
        $cur = GameCurrency::parse((string) $slot['itemid']);
        $stack = $cur !== null ? GameCurrency::perLetter($cur) : max(1, (int) $slot['max_stack']);
        $sent = 0;
        $uncertain = 0;
        $status = Iweb::OK;
        $raw = '';
        try {
            while ($sent < $qty) {
                $batch = min($stack, $qty - $sent);
                $r = $cur !== null
                    ? Iweb::mail($cluster, $characterId, (string) Config::get('shop.mail_title', 'Sword and Magic'),
                        (string) Config::get('shop.mail_text', 'Item from the website inventory'), [$cur['attr'] => $batch * $cur['amount']])
                    : Iweb::mailItem(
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
                    $uncertain = $status === Iweb::NO_ANSWER ? $batch : 0;
                    break;
                }
                $sent += $batch;
            }
        } catch (\InvalidArgumentException $e) {
            $status = Iweb::REJECTED; // refused before anything was sent
            $raw = $e->getMessage();
        } catch (\Throwable $e) {
            // Unknown point of failure: the current letter may have gone out.
            $status = Iweb::NO_ANSWER;
            $uncertain = min($stack, $qty - $sent);
            $raw = $e->getMessage();
        }

        // ---- 3. settle ----
        $returned = $qty - $sent - $uncertain;
        $db->transaction(static function (Db $db) use ($userId, $slot, $returned, $sent, $uncertain, $qty, $status, $raw, $logId, $characterId, $cluster, $path): void {
            if ($returned > 0) {
                InventoryRepo::add($db, $userId, (int) $slot['id'], $returned, (float) $slot['buy_price'], (string) $slot['currency_type']);
            }
            $note = $sent === $qty ? 'ok' : sprintf('%s: sent %d/%d, returned %d%s. %s', $status, $sent, $qty, $returned, $uncertain > 0 ? ', uncertain ' . $uncertain : '', $raw);
            if ($uncertain > 0) {
                // A row of its own for the admin: server, origin and the stack's price, so "return" restores it exactly.
                $db->exec(
                    "INSERT INTO transaction_logs (user_id, character_id, item_id, item_ingame_id, quantity, action_type, server_response, currency_used, price_paid)
                     VALUES (?, ?, ?, ?, ?, 'send_to_char', ?, ?, 0)",
                    [$userId, $characterId, (int) $slot['id'], (string) $slot['itemid'], $uncertain,
                     ShopAdmin::uncertainNote($cluster, $path, (float) $slot['buy_price']), (string) $slot['currency_type']]
                );
            }
            $db->exec(
                'UPDATE transaction_logs SET quantity = ?, server_response = ? WHERE id = ?',
                [$sent, mb_substr($note, 0, 255), $logId]
            );
        });

        return ['sent' => $sent, 'requested' => $qty, 'returned' => $returned, 'uncertain' => $uncertain, 'status' => $sent === $qty ? Iweb::OK : $status];
    }
}
