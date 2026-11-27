<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Core\Db;
use Sam\Repo\GameItems;
use Sam\Repo\ItemNames;
use Sam\Repo\ShopRepo;

/**
 * Admin → Магазин → Предмети з гри: shop items made from the game data (data/game_items.json) in bulk, all of them or the
 * ticked ones. They land in the «test» category (only the staff see it in the shop) with the game's names (uk = en, the
 * game has no Ukrainian), icon, rarity and stack, price 1 GC, sendable to the game, not sellable — to be checked and moved
 * to a real category by the admin. Game items already in the shop (the same itemid) are skipped.
 */
final class GameImport
{
    /** itemids already in the shop. @return array<string, true> */
    public static function inShop(string $category = ''): array
    {
        $rows = $category === '' ? Db::get()->all('SELECT DISTINCT itemid FROM shop_items') : Db::get()->all('SELECT DISTINCT itemid FROM shop_items WHERE category = ?', [$category]);
        return array_fill_keys(array_map('strval', array_column($rows, 'itemid')), true);
    }

    /**
     * Ids of the game items matching a filter (for «all that match»), optionally only those not in the shop yet.
     * @return list<int>
     */
    public static function matching(string $q, string $type, string $rarity, bool $onlyNew, string $category = 'test'): array
    {
        $have = $onlyNew ? self::inShop($category) : [];
        $r = GameItems::browse($q, $type, $rarity, false, 0, 100000);
        $ids = [];
        foreach ($r['items'] as $it) {
            if (!$onlyNew || !isset($have[(string) $it['id']])) {
                $ids[] = (int) $it['id'];
            }
        }
        return $ids;
    }

    /** Creates shop items for these game item ids in a shop (default «test»). @return array{created: int, skipped: int} */
    public static function create(array $ids, string $category = 'test'): array
    {
        $category = in_array($category, \Sam\Repo\ShopCategories::keys(), true) ? $category : 'test';
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($i) => $i > 0)));
        $have = self::inShop($category); // the same game item may be in other shops
        $default = ShopRepo::iconPath('items/default.png') ?? 'items/default.png';
        $rows = [];
        $names = [];
        $skipped = 0;
        foreach ($ids as $id) {
            $g = GameItems::find($id);
            if ($g === null || isset($have[(string) $id])) {
                $skipped++;
                continue;
            }
            $key = 'game_' . $id;
            $names[$key] = $g['names'];
            $rows[] = [(string) $id, $key, '', $g['icon_path'] ?? $default, 1, max(1, min(1_000_000, (int) $g['stack'])), $category, (string) $g['rarity'], 1, 0, \Sam\Repo\ShopRepo::DEFAULT_CURRENCIES, 1, $category === 'test' ? 1 : 0, 1, 1, 0]; // a real shop: hidden until the admin sets the price
        }
        if ($rows) {
            ItemNames::putMany($names); // one write of the names file for all of them
            $db = Db::get();
            $cols = '(itemid, name_key, description_key, icon, price, max_stack, category, rarity, quantity_per_price, daily_limit, allowed_currencies,
                      is_visible, is_visible_in_shop, is_visible_in_inventory, can_be_sent_to_char, can_sell)';
            foreach (array_chunk($rows, 200) as $chunk) {
                $db->transaction(static function (Db $db) use ($chunk, $cols): void {
                    $db->exec('INSERT INTO shop_items ' . $cols . ' VALUES ' . implode(', ', array_fill(0, count($chunk), '(' . implode(',', array_fill(0, 16, '?')) . ')')),
                        array_merge(...$chunk));
                });
            }
        }
        return ['created' => count($rows), 'skipped' => $skipped];
    }
}
