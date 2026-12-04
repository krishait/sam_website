<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Db;
use Sam\Core\Lang;

final class ShopRepo
{
    public const CATEGORIES = ['equipment', 'gems', 'blessings', 'spirits', 'cores', 'runes', 'skins', 'souvenirs', 'estates', 'vipshop', 'other', 'siteitem', 'test'];

    private const COLUMNS = 'id, itemid, name_key, description_key, icon, price, max_stack, category, can_be_sent_to_char,
        daily_limit, allowed_currencies, quantity_per_price, rarity, can_sell, created_at';

    /** Items added within this many days show the "New" badge (unless new_badge says otherwise). */
    public const NEW_DAYS = 14;

    /**
     * Most items in one pack (quantity_per_price). With up to shop.max_packs (999) packs per purchase that stays far
     * below the inventory's int limit. The sell-back price is the paid price per item, kept with 15 decimals.
     */
    public const MAX_PACK = 1_000_000;

    /** Highest own discount of an item (%), same cap as the VIP discount at level 100. */
    public const MAX_DISCOUNT = 95;

    private static function columns(): string
    {
        return self::COLUMNS . (self::hasNewBadge() ? ', new_badge' : ', NULL AS new_badge')
            . (self::hasDiscounts() ? ', vip_discount, discount' : ', 1 AS vip_discount, 0 AS discount')
            . (self::hasDualPrices() ? ', price_b' : ', NULL AS price_b');
    }

    /** Optional column new_badge: NULL = by date, 1 = always "New", 0 = never (see DEPLOY.md). */
    public static function hasNewBadge(): bool
    {
        return self::hasColumn('new_badge');
    }

    /**
     * Optional columns vip_discount (1 = the VIP discount applies, the default) and discount (the item's own %),
     * from sql_vip_rewards.sql. Without them every item behaves as before: VIP discount only.
     */
    public static function hasDiscounts(): bool
    {
        return self::hasColumn('vip_discount') && self::hasColumn('discount');
    }

    /** Optional column price_b (sql_shop_v2.sql): a pack's price in B-Coins; NULL = price for every currency. */
    public static function hasDualPrices(): bool
    {
        return self::hasColumn('price_b');
    }

    /** Optional column item_group (sql_shop_groups.sql): the admin's group for an item; NULL = by the game type. */
    public static function hasGroups(): bool
    {
        return self::hasColumn('item_group');
    }

    /** Price of a pack before discounts in a currency: price_b for B-Coins when it is set, else price. */
    public static function basePrice(array $item, ?string $currency = null): int
    {
        $b = $item['price_b'] ?? null;
        return $currency !== null && $currency !== 'goldcoins' && $b !== null && $b !== '' && (int) $b > 0 ? (int) $b : (int) $item['price'];
    }

    private static function hasColumn(string $column): bool
    {
        static $columns = null;
        $columns ??= array_fill_keys(array_column(Db::get()->all(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shop_items'"
        ), 'COLUMN_NAME'), true);
        return isset($columns[$column]);
    }

    public static function isNew(array $item): bool
    {
        $flag = $item['new_badge'] ?? null;
        if ($flag !== null && $flag !== '') {
            return (int) $flag === 1;
        }
        $added = strtotime((string) ($item['created_at'] ?? ''));
        return $added !== false && $added > time() - self::NEW_DAYS * 86400;
    }

    /** Is anything in the shop "New" right now (the dot on the mobile Shop button)? One small query. */
    public static function hasNewItems(): bool
    {
        $flag = self::hasNewBadge()
            ? '(new_badge = 1 OR (new_badge IS NULL AND created_at > NOW() - INTERVAL ' . self::NEW_DAYS . ' DAY))'
            : 'created_at > NOW() - INTERVAL ' . self::NEW_DAYS . ' DAY';
        return Db::get()->value("SELECT 1 FROM shop_items WHERE is_visible_in_shop = 1 AND category <> 'test' AND $flag LIMIT 1") !== null;
    }

    /**
     * Every item for sale, with its translated name, so search works on what players actually read.
     * @return list<array<string, mixed>>
     */
    public static function catalog(bool $includeTest): array
    {
        $rows = Db::get()->all(
            'SELECT ' . self::columns() . ' FROM shop_items WHERE is_visible_in_shop = 1' . ($includeTest ? '' : " AND category <> 'test'")
        );
        foreach ($rows as &$row) {
            $row['name'] = Lang::item((string) $row['name_key']);
        }
        return $rows;
    }

    public static function forSale(int $id): ?array
    {
        $row = Db::get()->one('SELECT ' . self::columns() . ' FROM shop_items WHERE id = ? AND is_visible_in_shop = 1', [$id]);
        if ($row) {
            $row['name'] = Lang::item((string) $row['name_key']);
        }
        return $row;
    }

    /** @return array<int, int> item_id => quantity bought today */
    public static function boughtToday(int $userId): array
    {
        $out = [];
        foreach (Db::get()->all('SELECT item_id, quantity_purchased FROM daily_purchase_history WHERE user_id = ? AND purchase_date = CURDATE()', [$userId]) as $r) {
            $out[(int) $r['item_id']] = (int) $r['quantity_purchased'];
        }
        return $out;
    }

    /**
     * Token in allowed_currencies: B-Coins of the buyer's selected server (Кабінет → Бонусний сервер), whichever it is
     * at the moment of the purchase. Resolved by currencies() to that server's balance column.
     */
    public const SELECTED_BC = 'bcsel';

    /** The item may be paid with «BC вибраного сервера» (allowed_currencies has bcsel). */
    public static function allowsServerBc(array $item): bool
    {
        return in_array(self::SELECTED_BC, array_map('trim', explode(',', (string) ($item['allowed_currencies'] ?? ''))), true);
    }

    /** Every value the admin form accepts in allowed_currencies, in form order. @return list<string> */
    public static function currencyOptions(): array
    {
        return ['goldcoins', self::SELECTED_BC, \Sam\Domain\Servers::common()]; // old per-server balances (coins2..coins5) are not offered
    }

    /** allowed_currencies of a new item (form and game import): G-Coins and B-Coins of the selected server. */
    public const DEFAULT_CURRENCIES = 'goldcoins,' . self::SELECTED_BC;

    /**
     * @return list<string> balance columns this item may be bought with (GC first, then BC of the selected server, then
     *   the servers ticked one by one). $userId: whose selected server 'bcsel' means; null = the signed-in player.
     */
    public static function currencies(array $item, ?int $userId = null): array
    {
        $list = array_map('trim', explode(',', (string) $item['allowed_currencies']));
        $out = in_array('goldcoins', $list, true) ? ['goldcoins'] : [];
        if (in_array(self::SELECTED_BC, $list, true)) {
            $out[] = \Sam\Domain\BattlePass::rewardCurrency('bcoins', $userId) ?? 'coins';
        }
        // Legacy B-Coins (an old server's column, Admin → Сервери) are never offered: only the common ones and new servers'.
        foreach ($list as $c) {
            if ($c !== 'goldcoins' && $c !== self::SELECTED_BC && \Sam\Domain\Servers::spendable($c)) {
                $out[] = $c;
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * currencies() with the one to preselect for this buyer first, the way the game's Buybin pays: B-Coins of the
     * player's selected server when they cover one pack, else G-Coins when they do, else B-Coins of another server
     * that do; when nothing covers it, the selected server's B-Coins (or the first allowed). The player can still switch.
     * @param array<string, array{balance: int}> $balances BalanceRepo::forUser()
     * @return list<string>
     */
    public static function currenciesForBuyer(array $item, array $balances, int $vipDiscount, ?int $userId = null): array
    {
        $list = self::currencies($item, $userId);
        if (count($list) < 2) {
            return $list;
        }
        $sel = \Sam\Domain\BattlePass::rewardCurrency('bcoins', $userId) ?? 'coins';
        $order = array_values(array_unique([$sel, 'goldcoins', ...$list]));
        $pick = null;
        foreach ($order as $c) {
            if (in_array($c, $list, true) && (int) ($balances[$c]['balance'] ?? 0) >= self::priceFor($item, $vipDiscount, $c)) {
                $pick = $c;
                break;
            }
        }
        $pick ??= in_array($sel, $list, true) ? $sel : $list[0];
        return [$pick, ...array_values(array_diff($list, [$pick]))];
    }

    /**
     * Discount (%) a buyer gets on this item: the largest of the VIP discount and a running shop event's discount (both
     * only if the item allows the VIP discount) and the item's own discount. They are never added up.
     */
    public static function discountFor(array $item, int $vipDiscount): int
    {
        $vip = (int) ($item['vip_discount'] ?? 1) === 1 ? $vipDiscount : 0;
        $own = (int) ($item['discount'] ?? 0);
        return max(0, min(self::MAX_DISCOUNT, max($vip, $own, \Sam\Domain\Events::discount($item))));
    }

    /** Price per pack after the discount (discountFor; same rounding as the old site). The server uses the same. */
    public static function priceFor(array $item, int $vipDiscount, ?string $currency = null): int
    {
        $price = self::basePrice($item, $currency);
        if ($price <= 0) {
            return 0;
        }
        return max(1, (int) floor($price * (1 - self::discountFor($item, $vipDiscount) / 100)));
    }

    /** Public URL of an item icon, or the placeholder. icon looks like "items/icon_12.png". */
    /** Folders under public/assets with item icons; shop_items.icon is "<folder>/<file>.png" (same as the old site). */
    public const ICON_DIRS = ['items', 'items_new'];

    public static function iconUrl(?string $icon): string
    {
        $path = self::iconPath((string) $icon);
        return '/assets/' . ($path ?? 'items/default.png');
    }

    /**
     * Normalises a stored or submitted icon to "<folder>/<file>.png" when that file exists.
     * The folder matters: items/ and items_new/ have different pictures under the same file names.
     */
    public static function iconPath(string $icon): ?string
    {
        static $known = []; // shop/inventory pages ask for the same icons per card: one file check each
        return array_key_exists($icon, $known) ? $known[$icon] : ($known[$icon] = self::findIcon($icon));
    }

    private static function findIcon(string $icon): ?string
    {
        $icon = trim(str_replace('\\', '/', $icon));
        if (preg_match('#^(?:css/img/)?(items|items_new)/([\w\-.]+\.png)$#', $icon, $m)) {
            return is_file(BASE_PATH . "/public/assets/$m[1]/$m[2]") ? "$m[1]/$m[2]" : null;
        }
        if (preg_match('/^[\w\-.]+\.png$/', $icon)) {
            foreach (self::ICON_DIRS as $dir) {
                if (is_file(BASE_PATH . "/public/assets/$dir/$icon")) {
                    return "$dir/$icon";
                }
            }
        }
        return null;
    }

    /** @return list<string> every available icon as "<folder>/<file>.png", for the admin picker */
    public static function allIcons(): array
    {
        $out = [];
        foreach (self::ICON_DIRS as $dir) {
            foreach (glob(BASE_PATH . "/public/assets/$dir/*.png") ?: [] as $file) {
                $name = basename($file);
                if (preg_match('/^[\w\-.]+\.png$/', $name)) {
                    $out[] = "$dir/$name";
                }
            }
        }
        return $out;
    }
}
