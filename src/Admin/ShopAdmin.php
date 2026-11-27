<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Domain\AccountException;
use Sam\Repo\BalanceRepo;
use Sam\Repo\InventoryRepo;
use Sam\Repo\ItemNames;
use Sam\Repo\ShopRepo;

final class ShopAdmin
{
    private const RARITIES = ['common', 'uncommon', 'rare', 'epic', 'legendary', 'mythic', 'overlord'];

    /** @return list<array<string, mixed>> */
    public static function items(string $q, string $cat, string $grp = ''): array
    {
        $rows = Db::get()->all('SELECT * FROM shop_items ORDER BY category, price');
        $out = [];
        foreach ($rows as $r) {
            $r['name'] = Lang::item((string) $r['name_key']);
            if ($cat !== '' && $r['category'] !== $cat) {
                continue;
            }
            if ($grp !== '' && \Sam\Repo\ShopGroups::of($r) !== $grp) {
                continue;
            }
            if ($q !== '' && mb_stripos($r['name'] . ' ' . $r['name_key'] . ' ' . $r['itemid'], $q) === false) {
                continue;
            }
            $out[] = $r;
        }
        return $out;
    }

    /**
     * Copies shop items into another shop (category): the same game item, texts, price and settings, a new shop item.
     * An item whose itemid is already in that shop is skipped. @return array{created: int, skipped: int, last: int}
     */
    public static function copyTo(array $ids, string $category): array
    {
        if (!in_array($category, \Sam\Repo\ShopCategories::keys(), true)) {
            throw new AccountException('admin_item');
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($i) => $i > 0)));
        if ($ids === []) {
            throw new AccountException('admin_bulk_none');
        }
        $db = Db::get();
        $there = array_fill_keys(array_map('strval', array_column($db->all('SELECT itemid FROM shop_items WHERE category = ?', [$category]), 'itemid')), true);
        $created = 0;
        $skipped = 0;
        $last = 0;
        foreach ($db->all('SELECT * FROM shop_items WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $row) {
            if (isset($there[(string) $row['itemid']])) {
                $skipped++;
                continue;
            }
            unset($row['id'], $row['created_at']);
            $row['category'] = $category;
            $cols = array_keys($row);
            $db->exec('INSERT INTO shop_items (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')', array_values($row));
            $last = $db->lastId();
            $there[(string) $row['itemid']] = true;
            $created++;
        }
        Audit::log('shop_copy', null, ['items' => $ids, 'to' => $category, 'created' => $created, 'skipped' => $skipped]);
        return ['created' => $created, 'skipped' => $skipped, 'last' => $last];
    }

    /**
     * Bulk change of the ticked items (Admin → Магазин): show / hide in the shop, category, own discount, VIP discount
     * on / off, delete (only items no player holds in the site inventory). @return array{done: int, skipped: int}
     */
    public static function bulk(array $ids, string $action, string $value): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($i) => $i > 0)));
        if ($ids === []) {
            throw new AccountException('admin_bulk_none');
        }
        $db = Db::get();
        $in = implode(',', array_fill(0, count($ids), '?'));
        [$sql, $params] = match ($action) {
            'show' => ['UPDATE shop_items SET is_visible_in_shop = 1 WHERE id IN (' . $in . ')', $ids],
            'hide' => ['UPDATE shop_items SET is_visible_in_shop = 0 WHERE id IN (' . $in . ')', $ids],
            'category' => in_array($value, \Sam\Repo\ShopCategories::keys(), true) ? ['UPDATE shop_items SET category = ? WHERE id IN (' . $in . ')', [$value, ...$ids]] : throw new AccountException('admin_item'),
            // '' = automatic again (the game type); a group that the item has anyway is stored as automatic too
            'group' => ShopRepo::hasGroups() && ($value === '' || \Sam\Repo\ShopGroups::exists($value)) ? ['UPDATE shop_items SET item_group = ? WHERE id IN (' . $in . ')', [$value === '' ? null : $value, ...$ids]] : throw new AccountException('admin_item'),
            'discount' => ShopRepo::hasDiscounts() ? ['UPDATE shop_items SET discount = ? WHERE id IN (' . $in . ')', [max(0, min(ShopRepo::MAX_DISCOUNT, (int) $value)), ...$ids]] : throw new AccountException('admin_item'),
            'vip_on', 'vip_off' => ShopRepo::hasDiscounts() ? ['UPDATE shop_items SET vip_discount = ? WHERE id IN (' . $in . ')', [$action === 'vip_on' ? 1 : 0, ...$ids]] : throw new AccountException('admin_item'),
            'delete' => ['', []],
            default => throw new AccountException('admin_item'),
        };
        if ($action === 'delete') {
            // Deleting an item would delete every player's stack of it (FK cascade): items someone holds are skipped.
            $held = array_map('intval', array_column($db->all('SELECT DISTINCT item_id FROM user_inventory WHERE item_id IN (' . $in . ')', $ids), 'item_id'));
            $free = array_values(array_diff($ids, $held));
            $done = $free === [] ? 0 : $db->exec('DELETE FROM shop_items WHERE id IN (' . implode(',', array_fill(0, count($free), '?')) . ')', $free);
            Audit::log('shop_bulk', null, ['action' => 'delete', 'deleted' => $free, 'skipped_held' => $held]);
            return ['done' => $done, 'skipped' => count($held)];
        }
        $done = $db->exec($sql, $params);
        Audit::log('shop_bulk', null, ['action' => $action, 'value' => $value, 'items' => $ids]);
        return ['done' => $done, 'skipped' => 0];
    }

    public static function find(int $id): ?array
    {
        return Db::get()->one('SELECT * FROM shop_items WHERE id = ?', [$id]);
    }

    /** Validates the form; returns clean column => value. */
    public static function validate(array $in): array
    {
        $currencies = array_values(array_intersect(ShopRepo::currencyOptions(), (array) ($in['allowed_currencies'] ?? [])));
        $v = [
            'itemid' => trim((string) ($in['itemid'] ?? '')),
            'name_key' => trim((string) ($in['name_key'] ?? '')),
            'description_key' => trim((string) ($in['description_key'] ?? '')),
            'icon' => ShopRepo::iconPath((string) ($in['icon'] ?? '')) ?? '',
            'price' => (int) ($in['price'] ?? 0),
            'max_stack' => max(1, (int) ($in['max_stack'] ?? 1)),
            'category' => (string) ($in['category'] ?? ''),
            'rarity' => (string) ($in['rarity'] ?? 'common'),
            'quantity_per_price' => (int) ($in['quantity_per_price'] ?? 1),
            'daily_limit' => max(0, (int) ($in['daily_limit'] ?? 0)),
            'allowed_currencies' => implode(',', $currencies),
            'is_visible' => !empty($in['is_visible']) ? 1 : 0,
            'is_visible_in_shop' => !empty($in['is_visible_in_shop']) ? 1 : 0,
            'is_visible_in_inventory' => !empty($in['is_visible_in_inventory']) ? 1 : 0,
            'can_be_sent_to_char' => !empty($in['can_be_sent_to_char']) ? 1 : 0,
            'can_sell' => !empty($in['can_sell']) ? 1 : 0,
        ];
        if (ShopRepo::hasDualPrices()) {
            $pb = trim((string) ($in['price_b'] ?? ''));
            $v['price_b'] = $pb === '' || (int) $pb <= 0 ? null : min(10_000_000, (int) $pb);
        }
        if (ShopRepo::hasDiscounts()) {
            $v['vip_discount'] = !empty($in['vip_discount']) ? 1 : 0;
            $v['discount'] = max(0, min(ShopRepo::MAX_DISCOUNT, (int) ($in['discount'] ?? 0)));
        }
        if (ShopRepo::hasGroups()) { // '' = by the game type; the game type itself is stored as '' too (follows the game)
            $g = (string) ($in['item_group'] ?? '');
            $v['item_group'] = $g === '' || !\Sam\Repo\ShopGroups::exists($g) || $g === \Sam\Repo\ShopGroups::gameGroup($v['itemid']) ? null : $g;
        }
        if (ShopRepo::hasNewBadge()) {
            $badge = (string) ($in['new_badge'] ?? '');
            $v['new_badge'] = $badge === '1' || $badge === '0' ? (int) $badge : null;
        }
        // itemid: the game's item id, "premium:<days>" for a site item that activates premium (InventoryController::premium),
        // or a game currency "<money|cash|bindcash|exp|vipexp>:<amount>" sent as a letter attachment (GameCurrency).
        if (!(preg_match('/^(-?\d{1,10}|premium:\d{1,4})$/', $v['itemid']) || \Sam\Domain\GameCurrency::is($v['itemid'])) || !preg_match('/^[\w.\-]{1,50}$/', $v['name_key'])
            || !preg_match('/^[\w.\-]{0,100}$/', $v['description_key'])
            || !in_array($v['category'], \Sam\Repo\ShopCategories::keys(), true) || !in_array($v['rarity'], self::RARITIES, true)
            || $v['price'] < 0 || $v['price'] > 10_000_000 || $v['icon'] === ''
            || $v['quantity_per_price'] < 1 || $v['quantity_per_price'] > ShopRepo::MAX_PACK) {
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

    /** server_response of an item letter the game never answered: "uncertain c<server> <path> p=<unit price>". */
    private const UNCERTAIN = 'uncertain';

    public static function uncertainNote(int $cluster, string $path, float $unitPrice): string
    {
        return sprintf('%s c%d %s p=%s', self::UNCERTAIN, $cluster, preg_replace('/\W/', '', $path), rtrim(rtrim(number_format($unitPrice, 6, '.', ''), '0'), '.'));
    }

    /** @return array{server: int, path: string, price: float}|null */
    public static function parseUncertain(string $note): ?array
    {
        return preg_match('/^uncertain c(\d+) (\w*) p=([\d.]+)/', $note, $m) ? ['server' => (int) $m[1], 'path' => $m[2], 'price' => (float) $m[3]] : null;
    }

    /**
     * Item letters to check: "pending" ones whose send never finished (PHP died mid-way, older than 5 minutes) and
     * "uncertain" ones the game did not answer (Delivery), at once. @return list<array<string, mixed>>
     */
    public static function stuckDeliveries(): array
    {
        $rows = Db::get()->all(
            "SELECT t.id, t.user_id, u.username, t.character_id, t.item_id, t.item_ingame_id, t.quantity, t.currency_used, t.transaction_date, t.server_response
               FROM transaction_logs t LEFT JOIN user u ON u.id = t.user_id
              WHERE t.action_type = 'send_to_char'
                AND ((t.server_response = 'pending' AND t.transaction_date < NOW() - INTERVAL 5 MINUTE) OR t.server_response LIKE 'uncertain %')
              ORDER BY t.id DESC LIMIT 100"
        );
        foreach ($rows as &$r) {
            $r['uncertain'] = self::parseUncertain((string) $r['server_response']);
        }
        return $rows;
    }

    /** decision: 'delivered' (player got it in game) or 'return' (put back into the site inventory). */
    public static function resolveDelivery(int $logId, string $decision): void
    {
        Db::get()->transaction(static function (Db $db) use ($logId, $decision): void {
            $row = $db->one("SELECT * FROM transaction_logs WHERE id = ? AND (server_response = 'pending' OR server_response LIKE 'uncertain %') FOR UPDATE", [$logId]);
            if ($row === null) {
                throw new AccountException('admin_not_pending');
            }
            if ($decision === 'return') {
                // Uncertain rows keep the stack's price and currency, so the items go back as they were. For "pending"
                // rows the average price is not stored: they go to the "free" stack (sendable, not sellable).
                $u = self::parseUncertain((string) $row['server_response']);
                $currency = (string) $row['currency_used'];
                $u !== null && in_array($currency, [...BalanceRepo::CURRENCIES, 'free'], true)
                    ? InventoryRepo::add($db, (int) $row['user_id'], (int) $row['item_id'], (int) $row['quantity'], $u['price'], $currency)
                    : InventoryRepo::add($db, (int) $row['user_id'], (int) $row['item_id'], (int) $row['quantity'], 0, InventoryRepo::returnStack($currency));
                $db->exec("UPDATE transaction_logs SET server_response = 'returned by admin', quantity = 0 WHERE id = ?", [$logId]);
            } else {
                $db->exec("UPDATE transaction_logs SET server_response = 'ok (confirmed by admin)' WHERE id = ?", [$logId]);
            }
        });
        Audit::log('delivery_' . $decision, null, ['log' => $logId]);
        // Tell the player what the check found.
        $row = Db::get()->one('SELECT t.user_id, t.quantity, t.item_id, si.name_key FROM transaction_logs t LEFT JOIN shop_items si ON si.id = t.item_id WHERE t.id = ?', [$logId]);
        if ($row !== null) {
            $item = Lang::item((string) ($row['name_key'] ?? ''));
            \Sam\Domain\Notifications::notify((int) $row['user_id'], $decision === 'return' ? 'info' : 'success',
                $decision === 'return' ? 'notif.ev_delivery_back' : 'notif.ev_delivery_ok', ['item' => $item], $decision === 'return' ? '/inventory' : null);
        }
    }
}
