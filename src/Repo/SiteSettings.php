<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Config;

/**
 * Home page settings the admin can change without editing config.php: trailer, client versions, download links.
 * Saved in storage/data/site.json; config.php 'site' gives the defaults.
 */
final class SiteSettings
{
    public const KEYS = [
        'trailer' => 'youtube',
        'android_version' => 'version',
        'android_apk' => 'url',
        'android_play' => 'url',
        'windows_version' => 'version',
        'windows_url' => 'url',
    ];

    private static ?array $cache = null;

    /** @return array<string, string> */
    public static function all(): array
    {
        if (self::$cache === null) {
            $defaults = array_merge(array_fill_keys(array_keys(self::KEYS), ''), (array) Config::get('site', []));
            $saved = json_decode((string) @file_get_contents(self::file()), true);
            self::$cache = array_map('strval', array_intersect_key(array_merge($defaults, is_array($saved) ? $saved : []), self::KEYS));
        }
        return self::$cache;
    }

    public static function get(string $key): string
    {
        return self::all()[$key] ?? '';
    }

    /** @return list<string> keys with a bad value (nothing is saved then) */
    public static function save(array $in): array
    {
        $out = [];
        $bad = [];
        foreach (self::KEYS as $key => $type) {
            $v = trim((string) ($in[$key] ?? ''));
            $ok = $v === '' || match ($type) {
                'youtube' => GalleryRepo::youtubeId($v) !== null,
                'version' => (bool) preg_match('/^[\w.\- ]{1,20}$/u', $v),
                'url' => (bool) preg_match('~^https://[^\s<>"\']{3,300}$~i', $v),
            };
            if (!$ok) {
                $bad[] = $key;
            }
            $out[$key] = $type === 'youtube' && $v !== '' ? (string) GalleryRepo::youtubeId($v) : $v;
        }
        if ($bad !== []) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
        return [];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/site.json';
    }
}
