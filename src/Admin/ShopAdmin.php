<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Domain\AccountException;
use Sam\Game\Iweb;
use Sam\Repo\BalanceRepo;
use Sam\Repo\InventoryRepo;
use Sam\Repo\ItemNames;
use Sam\Repo\ShopRepo;

final class ShopAdmin
{
    private const RARITIES = ['common', 'uncommon', 'rare', 'epic', 'legendary', 'mythic', 'overlord'];

    /** @return list<array<string, mixed>> */
    public static function items(string $q, string $cat): array
    {
        $rows = Db::get()->all('SELECT * FROM shop_items ORDER BY category, price');
        $out = [];
        foreach ($rows as $r) {
            $r['name'] = Lang::item((string) $r['name_key']);
            if ($cat !== '' && $r['category'] !== $cat) {
                continue;
            }
            if ($q !== '' && mb_stripos($r['name'] . ' ' . $r['name_key'] . ' ' . $r['itemid'], $q) === false) {
                continue;
            }
            $out[] = $r;
        }
        return $out;
    }

    public static function find(int $id): ?array
    {
        return Db::get()->one('SELECT * FROM shop_items WHERE id = ?', [$id]);
    }

    /** Validates the form; returns clean column => value. */
    public static function validate(array $in): array
    {
        $currencies = array_values(array_intersect(BalanceRepo::CURRENCIES, (array) ($in['allowed_currencies'] ?? [])));
        $v = [
            'itemid' => trim((string) ($in['itemid'] ?? '')),
            'name_key' => trim((string) ($in['name_key'] ?? '')),
            'description_key' => trim((string) ($in['description_key'] ?? '')),
            'icon' => ShopRepo::iconPath((string) ($in['icon'] ?? '')) ?? '',
            'price' => (int) ($in['price'] ?? 0),
            'max_stack' => max(1, (int) ($in['max_stack'] ?? 1)),
            'category' => (string) ($in['category'] ?? ''),
            'rarity' => (string) ($in['rarity'] ?? 'common'),
            'quantity_per_price' => max(1, (int) ($in['quantity_per_price'] ?? 1)),
            'daily_limit' => max(0, (int) ($in['daily_limit'] ?? 0)),
            'allowed_currencies' => implode(',', $currencies),
            'is_visible' => !empty($in['is_visible']) ? 1 : 0,
            'is_visible_in_shop' => !empty($in['is_visible_in_shop']) ? 1 : 0,
            'is_visible_in_inventory' => !empty($in['is_visible_in_inventory']) ? 1 : 0,
            'can_be_sent_to_char' => !empty($in['can_be_sent_to_char']) ? 1 : 0,
            'can_sell' => !empty($in['can_sell']) ? 1 : 0,
        ];
        if (!preg_match('/^-?\d{1,10}$/', $v['itemid']) || !preg_match('/^[\w.\-]{1,50}$/', $v['name_key'])
            || !preg_match('/^[\w.\-]{0,100}$/', $v['description_key'])
            || !in_array($v['category'], ShopRepo::CATEGORIES, true) || !in_array($v['rarity'], self::RARITIES, true)
            || $v['price'] < 0 || $v['price'] > 10_000_000 || $v['icon'] === '') {
            throw new AccountException('admin_item');
        }
        if ($v['price'] > 0 && $v['allowed_currencies'] === '') {
            throw new AccountException('admin_item_currency');
        }
        return $v;
    }

    public static function save(?int $id, array $in): int
    {
        // Keys are only labels for the texts: a new item may leave them empty and get generated ones.
        if (trim((string) ($in['name_key'] ?? '')) === '') {
            $in['name_key'] = 'item_site_' . bin2hex(random_bytes(4));
        }
        $descTexts = array_filter(array_map('trim', array_map('strval', (array) ($in['desc'] ?? []))));
        if (trim((string) ($in['description_key'] ?? '')) === '' && $descTexts !== []) {
            $in['description_key'] = mb_substr(trim((string) $in['name_key']), 0, 95) . '_desc';
        }
        $v = self::validate($in);
        if (array_filter(array_map('trim', array_map('strval', (array) ($in['name'] ?? [])))) === [] && !isset(ItemNames::all()[$v['name_key']])) {
            throw new AccountException('admin_item_name');
        }
        $texts = [];
        if (ItemNames::put($v['name_key'], (array) ($in['name'] ?? []))) {
            $texts[$v['name_key']] = ItemNames::get($v['name_key']);
        }
        if ($v['description_key'] !== '' && ItemNames::put($v['description_key'], (array) ($in['desc'] ?? []), true)) {
            $texts[$v['description_key']] = ItemNames::get($v['description_key']);
        }
        $db = Db::get();
        $cols = array_keys($v);
        if ($id === null) {
            $db->exec(
                'INSERT INTO shop_items (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')',
                array_values($v)
            );
            $id = $db->lastId();
            Audit::log('shop_create', null, ['item' => $id] + $v + ['texts' => $texts]);
        } else {
            $before = self::find($id);
            $db->exec('UPDATE shop_items SET ' . implode(', ', array_map(static fn ($c) => "$c = ?", $cols)) . ' WHERE id = ?', [...array_values($v), $id]);
            $changed = [];
            foreach ($v as $k => $val) {
                if ((string) ($before[$k] ?? '') !== (string) $val) {
                    $changed[$k] = [$before[$k] ?? null, $val];
                }
            }
            Audit::log('shop_update', null, ['item' => $id, 'changed' => $changed, 'texts' => $texts]);
        }
        return $id;
    }

    // ---------- deliveries that never finished ----------

    /** @return list<array<string, mixed>> */
    public static function stuckDeliveries(): array
    {
        return Db::get()->all(
            "SELECT t.id, t.user_id, u.username, t.character_id, t.item_id, t.item_ingame_id, t.quantity, t.currency_used, t.transaction_date
               FROM transaction_logs t LEFT JOIN user u ON u.id = t.user_id
              WHERE t.action_type = 'send_to_char' AND t.server_response = 'pending' AND t.transaction_date < NOW() - INTERVAL 5 MINUTE
              ORDER BY t.id DESC LIMIT 100"
        );
    }

    /** decision: 'delivered' (player got it in game) or 'return' (put back into the site inventory). */
    public static function resolveDelivery(int $logId, string $decision): void
    {
        Db::get()->transaction(static function (Db $db) use ($logId, $decision): void {
            $row = $db->one("SELECT * FROM transaction_logs WHERE id = ? AND server_response = 'pending' FOR UPDATE", [$logId]);
            if ($row === null) {
                throw new AccountException('admin_not_pending');
            }
            if ($decision === 'return') {
                // The original average price is not stored in the log, so returned items go to the
                // "free" stack (price 0): they can be sent again but not sold back for coins.
                InventoryRepo::add($db, (int) $row['user_id'], (int) $row['item_id'], (int) $row['quantity'], 0, 'free');
                $db->exec("UPDATE transaction_logs SET server_response = 'returned by admin', quantity = 0 WHERE id = ?", [$logId]);
            } else {
                $db->exec("UPDATE transaction_logs SET server_response = 'ok (confirmed by admin)' WHERE id = ?", [$logId]);
            }
        });
        Audit::log('delivery_' . $decision, null, ['log' => $logId]);
    }

    /** Sends an item to any character as in-game mail (compensation, recovery). */
    public static function mailItem(string $characterId, string $itemId, int $count, string $title, string $text): array
    {
        $char = Db::get()->one('SELECT CharacterId, ServerClusterId, HostPlayerName, AccountID FROM characters WHERE CharacterId = ? LIMIT 1', [$characterId]);
        if ($char === null) {
            throw new AccountException('admin_char');
        }
        $r = Iweb::mailItem((int) $char['ServerClusterId'], $characterId, $itemId, $count, $title, $text);
        $owner = Db::get()->one('SELECT id, username FROM user WHERE userId = ?', [(string) $char['AccountID']]);
        $shop = Db::get()->one('SELECT id FROM shop_items WHERE itemid = ? LIMIT 1', [$itemId]);
        Db::get()->exec(
            "INSERT INTO transaction_logs (user_id, character_id, item_id, item_ingame_id, quantity, action_type, server_response) VALUES (?, ?, ?, ?, ?, 'admin_recovery', ?)",
            [(int) ($owner['id'] ?? 0), $characterId, (int) ($shop['id'] ?? 0), $itemId, $r['status'] === Iweb::OK ? $count : 0, mb_substr($r['status'] . ' ' . $r['raw'], 0, 255)]
        );
        Audit::log('mail_item', $owner, ['character' => $characterId, 'name' => $char['HostPlayerName'], 'itemid' => $itemId, 'count' => $count, 'result' => $r['status']]);
        return $r + ['character' => $char];
    }
}
