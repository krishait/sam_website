<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Db;
use Sam\Core\Lang;

/** The site inventory (`user_inventory`): items bought or won but not yet sent into the game. */
final class InventoryRepo
{
    private const SELECT = 'SELECT ui.id AS slot_id, ui.quantity, ui.buy_price, ui.currency_type,
            si.id, si.itemid, si.name_key, si.description_key, si.icon, si.max_stack, si.category,
            si.can_be_sent_to_char, si.can_sell, si.rarity
       FROM user_inventory ui
       JOIN shop_items si ON si.id = ui.item_id';

    /** @return list<array<string, mixed>> */
    public static function forUser(int $userId): array
    {
        $rows = Db::get()->all(
            self::SELECT . ' WHERE ui.user_id = ? AND ui.quantity > 0 AND si.is_visible_in_inventory = 1 ORDER BY si.category, si.name_key',
            [$userId]
        );
        foreach ($rows as &$row) {
            $row['name'] = Lang::item((string) $row['name_key']);
        }
        return $rows;
    }

    public static function slot(int $userId, int $slotId, bool $lock = false): ?array
    {
        $row = Db::get()->one(
            self::SELECT . ' WHERE ui.id = ? AND ui.user_id = ?' . ($lock ? ' FOR UPDATE' : ''),
            [$slotId, $userId]
        );
        if ($row) {
            $row['name'] = Lang::item((string) $row['name_key']);
        }
        return $row;
    }

    /** Adds items to a stack (or creates it), keeping the average buy price like the old site. */
    public static function add(Db $db, int $userId, int $itemId, int $qty, float $unitPrice, string $currency): void
    {
        $db->exec(
            'INSERT INTO user_inventory (user_id, item_id, quantity, buy_price, currency_type) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE buy_price = ((quantity * buy_price) + (VALUES(quantity) * VALUES(buy_price))) / (quantity + VALUES(quantity)),
                                     quantity = quantity + VALUES(quantity)',
            [$userId, $itemId, $qty, $unitPrice, $currency]
        );
    }

    /** Takes items from a locked stack, deleting it when it becomes empty. */
    public static function take(Db $db, int $slotId, int $qty, int $have): void
    {
        if ($qty >= $have) {
            $db->exec('DELETE FROM user_inventory WHERE id = ?', [$slotId]);
        } else {
            $db->exec('UPDATE user_inventory SET quantity = quantity - ? WHERE id = ?', [$qty, $slotId]);
        }
    }
}
