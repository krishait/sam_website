<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Db;
use Sam\Core\Lang;

/**
 * Item groups: the sub-categories inside a shop (a shop = a shop category, ShopCategories) and the categories of the
 * inventory. An item's group (of()) is, in this order:
 *   1. the admin's choice for that item (shop_items.item_group, sql_shop_groups.sql; without the column: never set),
 *   2. the item's type in the game (data/game_items.json "t": equipment, gem, material ...),
 *   3. «site» for items the game does not have (premium:<days> and other site items).
 * Admin → Магазин → Категорії also keeps the groups: names (uk / en / ru, empty = the language file's grp.<key>),
 * order, and groups the admin adds (skins, runes ...). Settings: storage/data/shop_groups.json
 * {"order": [...], "custom": [...], "labels": {key: {uk, en, ru}}}.
 */
final class ShopGroups
{
    /** Item types of the game (bin/build_game_items.php ESSENCE_TYPES), in the default order. */
    public const GAME = ['equipment', 'equip_soul', 'gem', 'mount_equip', 'servant_equip', 'servant_stone', 'equip_material',
        'material', 'minion_material', 'enhance_item', 'lucky_stone', 'military_medal', 'task_dice', 'mount_card', 'gift_bag',
        'skill_matter', 'random'];
    public const SITE = 'site';
    /** Game currencies sent as letter attachments (GameCurrency). */
    public const CURRENCY = 'currency';
    /** Groups the admin gets to start with (not assigned to any item until the admin does it). */
    private const STARTER = ['skins' => ['uk' => 'Скіни', 'en' => 'Skins', 'ru' => 'Скины'],
        'runes' => ['uk' => 'Руни', 'en' => 'Runes', 'ru' => 'Руны'], 'estates' => ['uk' => 'Маєтки', 'en' => 'Estates', 'ru' => 'Поместья']];

    private static ?array $cache = null;
    private static ?array $overrides = null;

    private static function settings(): array
    {
        if (self::$cache === null) {
            $raw = @file_get_contents(self::file());
            $s = $raw === false ? null : json_decode($raw, true);
            if (!is_array($s)) { // no settings yet: the starter groups
                $s = ['custom' => array_keys(self::STARTER), 'labels' => self::STARTER];
            }
            $custom = array_values(array_unique(array_filter((array) ($s['custom'] ?? []), static fn ($k) => is_string($k) && self::validKey($k))));
            $all = [...self::GAME, self::CURRENCY, ...$custom, self::SITE];
            $order = array_values(array_intersect((array) ($s['order'] ?? []), $all));
            $order = array_values(array_unique([...$order, ...$all]));
            $labels = [];
            foreach ($order as $k) {
                $labels[$k] = array_map(static fn ($v) => mb_substr(trim((string) $v), 0, 40), array_intersect_key((array) ($s['labels'][$k] ?? []), array_flip(['uk', 'en', 'ru'])));
            }
            self::$cache = ['order' => $order, 'custom' => $custom, 'labels' => $labels];
        }
        return self::$cache;
    }

    /** Every group in the admin's order. @return list<string> */
    public static function keys(): array
    {
        return self::settings()['order'];
    }

    public static function exists(string $key): bool
    {
        return in_array($key, self::settings()['order'], true);
    }

    public static function isCustom(string $key): bool
    {
        return in_array($key, self::settings()['custom'], true);
    }

    /** Can items get their own group (the shop_items.item_group column, sql_shop_groups.sql)? */
    public static function overridable(): bool
    {
        return ShopRepo::hasGroups();
    }

    /** The group of a shop item / inventory slot (needs its shop_items id as "id" and "itemid"). */
    public static function of(array $item): string
    {
        $own = self::overrides()[(int) ($item['id'] ?? 0)] ?? '';
        if ($own !== '' && self::exists($own)) {
            return $own;
        }
        $itemid = (string) ($item['itemid'] ?? '');
        return self::gameGroup($itemid) ?? (\Sam\Domain\GameCurrency::is($itemid) ? self::CURRENCY : self::SITE);
    }

    /** The game's type of an itemid, or null for site items. */
    public static function gameGroup(string $itemid): ?string
    {
        $t = ctype_digit($itemid) ? GameItems::typeOf((int) $itemid) : null;
        return $t !== null && in_array($t, self::GAME, true) ? $t : null;
    }

    /** Admin choices: shop item id => group. One query per page. @return array<int, string> */
    public static function overrides(): array
    {
        if (self::$overrides === null) {
            self::$overrides = [];
            if (self::overridable()) {
                foreach (Db::get()->all("SELECT id, item_group FROM shop_items WHERE item_group IS NOT NULL AND item_group <> ''") as $r) {
                    self::$overrides[(int) $r['id']] = (string) $r['item_group'];
                }
            }
        }
        return self::$overrides;
    }

    /**
     * The groups of these items in the admin's order, with how many there are (quantities when $qty is a column name).
     * @return array<string, int>
     */
    public static function count(array $items, ?string $qty = null): array
    {
        $n = [];
        foreach ($items as $it) {
            $g = self::of($it);
            $n[$g] = ($n[$g] ?? 0) + ($qty === null ? 1 : (int) $it[$qty]);
        }
        $out = [];
        foreach (self::keys() as $k) {
            if (isset($n[$k])) {
                $out[$k] = $n[$k];
            }
        }
        return $out;
    }

    public static function label(string $key): string
    {
        $own = trim((string) (self::settings()['labels'][$key][Lang::locale()] ?? ''));
        if ($own !== '') {
            return $own;
        }
        $def = t('grp.' . $key);
        if ($def !== 'grp.' . $key) {
            return $def;
        }
        foreach (['uk', 'en', 'ru'] as $l) {
            if (($v = (string) (self::settings()['labels'][$key][$l] ?? '')) !== '') {
                return $v;
            }
        }
        return $key;
    }

    public static function ownLabel(string $key, string $lang): string
    {
        return (string) (self::settings()['labels'][$key][$lang] ?? '');
    }

    public static function validKey(string $k): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9_]{1,29}$/', $k) && !in_array($k, [...self::GAME, self::CURRENCY, self::SITE], true);
    }

    /** Admin form: names and order of every group. */
    public static function save(array $labels, array $pos): void
    {
        $s = self::settings();
        foreach ($s['order'] as $k) {
            foreach (['uk', 'en', 'ru'] as $l) {
                $s['labels'][$k][$l] = mb_substr(trim(preg_replace('/\p{C}/u', '', (string) ($labels[$k][$l] ?? '')) ?? ''), 0, 40);
            }
        }
        $order = $s['order'];
        usort($order, static fn ($a, $b) => ((int) ($pos[$a] ?? 0) <=> (int) ($pos[$b] ?? 0)) ?: (array_search($a, $s['order'], true) <=> array_search($b, $s['order'], true)));
        $s['order'] = $order;
        self::write($s);
    }

    /** Adds a group. Throws RuntimeException: key, exists. */
    public static function add(string $key, array $labels): void
    {
        if (!self::validKey($key)) {
            throw new RuntimeException('key');
        }
        $s = self::settings();
        if (in_array($key, $s['order'], true)) {
            throw new RuntimeException('exists');
        }
        $s['custom'][] = $key;
        $s['order'][] = $key;
        $s['labels'][$key] = array_map(static fn ($v) => mb_substr(trim((string) $v), 0, 40), array_intersect_key($labels, array_flip(['uk', 'en', 'ru'])));
        self::write($s);
    }

    /** Removes an added group; only when no item is in it. Throws RuntimeException: builtin, not_empty. */
    public static function remove(string $key): void
    {
        if (!self::isCustom($key)) {
            throw new RuntimeException('builtin');
        }
        if (in_array($key, self::overrides(), true)) {
            throw new RuntimeException('not_empty');
        }
        $s = self::settings();
        $s['custom'] = array_values(array_diff($s['custom'], [$key]));
        $s['order'] = array_values(array_diff($s['order'], [$key]));
        unset($s['labels'][$key]);
        self::write($s);
    }

    private static function write(array $s): void
    {
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/shop_groups.json';
    }
}
