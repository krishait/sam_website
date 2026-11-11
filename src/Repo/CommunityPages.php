<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;

/**
 * Pages of the «Спільнота» menu that the admin can hide (Admin → Головна сторінка → Сторінки спільноти). A hidden page
 * leaves the menus (header, footer, home) and answers 404 to everyone except admins, who still open it to check it
 * (the Router asks blocked()). Settings: storage/data/community.json {"hidden": ["gallery", …]}; missing = all shown.
 */
final class CommunityPages
{
    /** key => [path prefix, menu label key] in the menu order. */
    public const PAGES = [
        'news' => ['/news', 'nav.news'],
        'guides' => ['/guides', 'nav.guides'],
        'gallery' => ['/gallery', 'nav.gallery'],
        'art' => ['/art-contests', 'art.title'],
        'elections' => ['/elections', 'elect.title'],
        'rating' => ['/rating', 'nav.rating'],
        'finance' => ['/finance', 'finance.title'],
    ];

    private static ?array $hidden = null;

    /** @return list<string> hidden page keys */
    public static function hidden(): array
    {
        if (self::$hidden === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            self::$hidden = array_values(array_intersect(array_keys(self::PAGES), (array) ($s['hidden'] ?? [])));
        }
        return self::$hidden;
    }

    public static function shown(string $key): bool
    {
        return !in_array($key, self::hidden(), true);
    }

    /** The menu: path => label of the pages that are shown. @return array<string, string> */
    public static function menu(): array
    {
        $out = [];
        foreach (self::PAGES as $key => [$path, $label]) {
            if (self::shown($key)) {
                $out[$path] = t($label);
            }
        }
        return $out;
    }

    /** Is this path (or a page under it) a hidden community page? */
    public static function blocked(string $path): bool
    {
        foreach (self::hidden() as $key) {
            $prefix = self::PAGES[$key][0];
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }
        return false;
    }

    /** @param list<string> $hidden */
    public static function save(array $hidden): void
    {
        $hidden = array_values(array_intersect(array_keys(self::PAGES), array_map('strval', $hidden)));
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['hidden' => $hidden]), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$hidden = null;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/community.json';
    }
}
