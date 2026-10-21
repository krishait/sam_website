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

    private static function columns(): string
    {
        return self::COLUMNS . (self::hasNewBadge() ? ', new_badge' : ', NULL AS new_badge');
    }

    /** Optional column new_badge: NULL = by date, 1 = always "New", 0 = never (see DEPLOY.md). */
    public static function hasNewBadge(): bool
    {
        static $has = null;
        return $has ??= Db::get()->value(
            "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shop_items' AND COLUMN_NAME = 'new_badge'"
        ) !== null;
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

    /** @return list<string> currencies this item may be bought with */
    public static function currencies(array $item): array
    {
        $list = array_map('trim', explode(',', (string) $item['allowed_currencies']));
        return array_values(array_intersect(BalanceRepo::CURRENCIES, $list));
    }

    /** Price per pack after the VIP discount (same formula as the old site). */
    public static function priceFor(array $item, int $discountPercent): int
    {
        $price = (int) $item['price'];
        if ($price <= 0) {
            return 0;
        }
        return max(1, (int) floor($price * (1 - $discountPercent / 100)));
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
