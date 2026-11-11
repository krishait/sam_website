<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Db;
use Sam\Core\Lang;

/**
 * Gallery catalogs (the `tab` column of the old site's `gallery` table, an ENUM shared with the old site, so its values
 * are never changed here): the admin renames them (uk / en / ru), orders them and removes them
 * (Admin → Галерея → Каталоги). Removing never deletes photos: the catalog's items move to another catalog first, then
 * the catalog is hidden. Settings: storage/data/gallery_tabs.json {"order": [...], "labels": {tab: {uk, en, ru}},
 * "hidden": [...]}; missing = GalleryRepo::TABS with the language file's names.
 */
final class GalleryCatalogs
{
    private static ?array $cache = null;

    /** @return array{order: list<string>, labels: array<string, array<string, string>>, hidden: list<string>} */
    private static function settings(): array
    {
        if (self::$cache === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $order = array_values(array_intersect((array) ($s['order'] ?? []), GalleryRepo::TABS));
            $order = array_values(array_unique([...$order, ...GalleryRepo::TABS])); // tabs missing from the file go last
            $labels = [];
            foreach ((array) ($s['labels'] ?? []) as $tab => $l) {
                if (in_array($tab, GalleryRepo::TABS, true) && is_array($l)) {
                    $labels[$tab] = array_map(static fn ($v) => mb_substr(trim((string) $v), 0, 40), array_intersect_key($l, array_flip(['uk', 'en', 'ru'])));
                }
            }
            self::$cache = ['order' => $order, 'labels' => $labels, 'hidden' => array_values(array_intersect((array) ($s['hidden'] ?? []), GalleryRepo::TABS))];
        }
        return self::$cache;
    }

    /** Catalogs shown on the site, in the admin's order. @return list<string> */
    public static function visible(): array
    {
        $s = self::settings();
        return array_values(array_diff($s['order'], $s['hidden']));
    }

    /** All catalogs in order (admin). @return list<string> */
    public static function all(): array
    {
        return self::settings()['order'];
    }

    public static function isHidden(string $tab): bool
    {
        return in_array($tab, self::settings()['hidden'], true);
    }

    /** Name in the page language: the admin's, else the language file's. */
    public static function label(string $tab): string
    {
        $l = self::settings()['labels'][$tab] ?? [];
        $own = trim((string) ($l[Lang::locale()] ?? ''));
        return $own !== '' ? $own : t('gallery.tab_' . $tab);
    }

    public static function ownLabel(string $tab, string $lang): string
    {
        return (string) (self::settings()['labels'][$tab][$lang] ?? '');
    }

    /** Names and order from the admin form: labels[tab][lang], pos[tab] (a number). */
    public static function save(array $labels, array $pos): void
    {
        $s = self::settings();
        foreach (GalleryRepo::TABS as $tab) {
            foreach (['uk', 'en', 'ru'] as $lang) {
                $s['labels'][$tab][$lang] = mb_substr(trim(preg_replace('/\p{C}/u', '', (string) ($labels[$tab][$lang] ?? '')) ?? ''), 0, 40);
            }
        }
        $order = $s['order'];
        usort($order, static fn ($a, $b) => ((int) ($pos[$a] ?? 0) <=> (int) ($pos[$b] ?? 0)) ?: (array_search($a, $s['order'], true) <=> array_search($b, $s['order'], true)));
        $s['order'] = $order;
        self::write($s);
    }

    /**
     * Removes a catalog: its items move to $moveTo (a shown catalog), then it is hidden. At least one catalog stays.
     * @return int items moved
     */
    public static function remove(string $tab, string $moveTo): int
    {
        $visible = self::visible();
        if (!in_array($tab, $visible, true) || count($visible) < 2) {
            throw new RuntimeException('last');
        }
        if ($moveTo === $tab || !in_array($moveTo, $visible, true)) {
            throw new RuntimeException('move_to');
        }
        $moved = Db::get()->exec('UPDATE gallery SET tab = ? WHERE tab = ?', [$moveTo, $tab]);
        $s = self::settings();
        $s['hidden'][] = $tab;
        self::write($s);
        return $moved;
    }

    /** Shows a removed catalog again (empty: its items were moved). */
    public static function restore(string $tab): void
    {
        $s = self::settings();
        $s['hidden'] = array_values(array_diff($s['hidden'], [$tab]));
        self::write($s);
    }

    private static function write(array $s): void
    {
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        $s['hidden'] = array_values(array_unique($s['hidden']));
        if (@file_put_contents(self::file(), json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/gallery_tabs.json';
    }
}
