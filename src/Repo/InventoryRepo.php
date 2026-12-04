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

    /**
     * How many stacks wait in «Не доставлені» (the navbar shows its button only then). Kept a minute in the session;
     * any POST drops it (public/index.php), so a purchase or a send is seen on the next page.
     */
    public static function waitingCount(int $userId): int
    {
        $cached = $_SESSION['_inv_n'] ?? null;
        if (is_array($cached) && ($cached['u'] ?? 0) === $userId && ($cached['at'] ?? 0) > time() - 60) {
            return (int) $cached['n'];
        }
        try {
            $n = (int) Db::get()->value('SELECT COUNT(*) FROM user_inventory ui JOIN shop_items si ON si.id = ui.item_id WHERE ui.user_id = ? AND ui.quantity > 0 AND si.is_visible_in_inventory = 1', [$userId]);
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
            return 0;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_inv_n'] = ['u' => $userId, 'at' => time(), 'n' => $n];
        }
        return $n;
    }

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

    /**
     * Stack bound to one game server (a new server launch bonus): its currency_type is "free@<cluster>". Free (not
     * sellable), sent only to characters on that server, kept apart from the account's other stacks of the item.
     */
    public static function boundStack(int $server): string
    {
        return 'free@' . $server;
    }

    /**
     * Stack bound to one character (items taken from a guild treasury for that character): "free@<cluster>:<role id>".
     * Like a server-bound stack, plus it is sent only to that character. Null when the id does not fit the column
     * (varchar 20); the caller then refuses.
     */
    public static function charStack(int $server, string $roleId): ?string
    {
        $s = 'free@' . $server . ':' . $roleId;
        return ctype_digit($roleId) && strlen($s) <= 20 ? $s : null;
    }

    /** The server a stack is bound to (server- or character-bound), or null. */
    public static function boundServer(string $currency): ?int
    {
        return preg_match('/^free@(\d{1,9})(?::\d{1,15})?$/', $currency, $m) ? (int) $m[1] : null;
    }

    /** The character (role id) a stack is bound to, or null. */
    public static function boundChar(string $currency): ?string
    {
        return preg_match('/^free@\d{1,9}:(\d{1,15})$/', $currency, $m) ? $m[1] : null;
    }

    /** Stack for items an admin returns from a send: a bound stack stays bound, anything else not known goes to 'free'. */
    public static function returnStack(string $currency): string
    {
        return self::boundServer($currency) !== null ? $currency : 'free';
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
