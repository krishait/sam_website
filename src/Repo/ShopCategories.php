<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Db;
use Sam\Core\Lang;

/**
 * Shop categories (Admin → Магазин → Категорії): the built-in ones (ShopRepo::CATEGORIES) plus categories the admin adds,
 * their names (uk / en / ru, empty = the language file's category.<key>), order, and who may buy in them: a minimum VIP
 * level and / or an active premium (either one is enough; none = everyone). Enforced in Shop::buy.
 * New categories need shop_items.category to be a VARCHAR (sql_shop_v2.sql); until then only the built-in ones exist.
 * Settings: storage/data/shop_categories.json {"order": [...], "custom": [...], "cats": {key: {labels, vip_min, premium}}}.
 */
final class ShopCategories
{
    private static ?array $cache = null;

    private static function settings(): array
    {
        if (self::$cache === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $custom = self::customAllowed() ? array_values(array_filter((array) ($s['custom'] ?? []), static fn ($k) => is_string($k) && self::validKey($k) && !in_array($k, ShopRepo::CATEGORIES, true))) : [];
            $all = [...ShopRepo::CATEGORIES, ...$custom];
            $order = array_values(array_intersect((array) ($s['order'] ?? []), $all));
            $order = array_values(array_unique([...$order, ...$all]));
            $cats = [];
            foreach ($order as $k) {
                $c = (array) ($s['cats'][$k] ?? []);
                $cats[$k] = [
                    'labels' => array_map(static fn ($v) => mb_substr(trim((string) $v), 0, 40), array_intersect_key((array) ($c['labels'] ?? []), array_flip(['uk', 'en', 'ru']))),
                    'vip_min' => max(0, min(100, (int) ($c['vip_min'] ?? 0))),
                    'premium' => !empty($c['premium']),
                ];
            }
            self::$cache = ['order' => $order, 'custom' => $custom, 'cats' => $cats];
        }
        return self::$cache;
    }

    /** Every category in the admin's order. @return list<string> */
    public static function keys(): array
    {
        return self::settings()['order'];
    }

    public static function isCustom(string $key): bool
    {
        return in_array($key, self::settings()['custom'], true);
    }

    public static function label(string $key): string
    {
        $c = self::settings()['cats'][$key] ?? null;
        $own = trim((string) ($c['labels'][Lang::locale()] ?? ''));
        if ($own !== '') {
            return $own;
        }
        $def = t('category.' . $key);
        if ($def === 'category.' . $key) { // a new category without a name in this language
            foreach (['uk', 'en', 'ru'] as $l) {
                if (($c['labels'][$l] ?? '') !== '') {
                    return (string) $c['labels'][$l];
                }
            }
            return $key;
        }
        return $def;
    }

    public static function ownLabel(string $key, string $lang): string
    {
        return (string) (self::settings()['cats'][$key]['labels'][$lang] ?? '');
    }

    /** @return array{vip_min: int, premium: bool} */
    public static function rule(string $key): array
    {
        $c = self::settings()['cats'][$key] ?? [];
        return ['vip_min' => (int) ($c['vip_min'] ?? 0), 'premium' => (bool) ($c['premium'] ?? false)];
    }

    public static function restricted(string $key): bool
    {
        $r = self::rule($key);
        return $r['vip_min'] > 0 || $r['premium'];
    }

    /** May an account with this VIP level / premium buy in the category? */
    public static function allows(string $key, int $vipLevel, bool $premium): bool
    {
        $r = self::rule($key);
        if ($r['vip_min'] === 0 && !$r['premium']) {
            return true;
        }
        return ($r['vip_min'] > 0 && $vipLevel >= $r['vip_min']) || ($r['premium'] && $premium);
    }

    /** «VIP 5 або преміум» for the shop. */
    public static function requirement(string $key): string
    {
        $r = self::rule($key);
        $parts = [];
        if ($r['vip_min'] > 0) {
            $parts[] = 'VIP ' . $r['vip_min'];
        }
        if ($r['premium']) {
            $parts[] = t('cabinet.premium');
        }
        return implode(' ' . t('shopcat.or') . ' ', $parts);
    }

    /** New categories need shop_items.category to be a string column (sql_shop_v2.sql), not the old ENUM. */
    public static function customAllowed(): bool
    {
        static $ok = null;
        return $ok ??= strtolower((string) Db::get()->value(
            "SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'shop_items' AND COLUMN_NAME = 'category'"
        )) === 'varchar';
    }

    public static function validKey(string $k): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9_]{1,29}$/', $k);
    }

    /** Admin form: names, order, rules of every category. */
    public static function save(array $labels, array $pos, array $vip, array $premium): void
    {
        $s = self::settings();
        foreach ($s['order'] as $k) {
            foreach (['uk', 'en', 'ru'] as $l) {
                $s['cats'][$k]['labels'][$l] = mb_substr(trim(preg_replace('/\p{C}/u', '', (string) ($labels[$k][$l] ?? '')) ?? ''), 0, 40);
            }
            $s['cats'][$k]['vip_min'] = max(0, min(100, (int) ($vip[$k] ?? 0)));
            $s['cats'][$k]['premium'] = !empty($premium[$k]);
        }
        $order = $s['order'];
        usort($order, static fn ($a, $b) => ((int) ($pos[$a] ?? 0) <=> (int) ($pos[$b] ?? 0)) ?: (array_search($a, $s['order'], true) <=> array_search($b, $s['order'], true)));
        $s['order'] = $order;
        self::write($s);
    }

    /** Adds a category. Throws RuntimeException: sql, key, exists. */
    public static function add(string $key, array $labels): void
    {
        if (!self::customAllowed()) {
            throw new RuntimeException('sql');
        }
        if (!self::validKey($key)) {
            throw new RuntimeException('key');
        }
        $s = self::settings();
        if (in_array($key, $s['order'], true)) {
            throw new RuntimeException('exists');
        }
        $s['custom'][] = $key;
        $s['order'][] = $key;
        $s['cats'][$key] = ['labels' => array_map(static fn ($v) => mb_substr(trim((string) $v), 0, 40), array_intersect_key($labels, array_flip(['uk', 'en', 'ru']))), 'vip_min' => 0, 'premium' => false];
        self::write($s);
    }

    /** Removes an added category; only when no item is in it. Throws RuntimeException: builtin, not_empty. */
    public static function remove(string $key): void
    {
        if (!self::isCustom($key)) {
            throw new RuntimeException('builtin');
        }
        if (Db::get()->value('SELECT 1 FROM shop_items WHERE category = ? LIMIT 1', [$key]) !== null) {
            throw new RuntimeException('not_empty');
        }
        $s = self::settings();
        $s['custom'] = array_values(array_diff($s['custom'], [$key]));
        $s['order'] = array_values(array_diff($s['order'], [$key]));
        unset($s['cats'][$key]);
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
        return BASE_PATH . '/storage/data/shop_categories.json';
    }
}
