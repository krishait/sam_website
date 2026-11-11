<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Config;

/**
 * Home page settings the admin can change without editing config.php: trailer, client versions, download links
 * (Android: Google Play / APK; Windows; iPhone: App Store / a file for self-install, each hidden when empty) and the
 * install instructions behind the ⓘ button of each card (help_<platform>_<lang>, one step per line; empty = the
 * default text from the language file).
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
        'ios_version' => 'version',
        'ios_store' => 'url',
        'ios_ipa' => 'url',
        'help_android_uk' => 'text', 'help_android_en' => 'text', 'help_android_ru' => 'text',
        'help_windows_uk' => 'text', 'help_windows_en' => 'text', 'help_windows_ru' => 'text',
        'help_ios_uk' => 'text', 'help_ios_en' => 'text', 'help_ios_ru' => 'text',
    ];
    public const PLATFORMS = ['android', 'windows', 'ios'];
    public const HELP_LANGS = ['uk', 'en', 'ru'];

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
            $v = trim(str_replace("", '', (string) ($in[$key] ?? '')));
            $ok = $v === '' || match ($type) {
                'youtube' => GalleryRepo::youtubeId($v) !== null,
                'version' => (bool) preg_match('/^[\w.\- ]{1,20}$/u', $v),
                'url' => (bool) preg_match('~^https://[^\s<>"\']{3,300}$~i', $v),
                'text' => mb_strlen($v) <= 2000,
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

    /** Install steps of a platform in the page language: the saved text, else the language file's default. @return list<string> */
    public static function help(string $platform): array
    {
        $lang = in_array(\Sam\Core\Lang::locale(), self::HELP_LANGS, true) ? \Sam\Core\Lang::locale() : 'uk';
        $text = self::get('help_' . $platform . '_' . $lang);
        if ($text === '') {
            $text = t('home.help_' . $platform);
        }
        return array_values(array_filter(array_map('trim', explode("
", $text)), static fn ($l) => $l !== ''));
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/site.json';
    }
}
