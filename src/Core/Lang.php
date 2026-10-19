<?php
declare(strict_types=1);

namespace Sam\Core;

final class Lang
{
    private static string $locale = 'uk';
    private static array $lines = [];
    private static array $fallback = [];

    public static function boot(Request $request): void
    {
        $supported = Config::get('app.langs', ['uk', 'en']);
        $locale = $_SESSION['lang'] ?? ($_COOKIE['sam3_lang'] ?? null);
        if (!in_array($locale, $supported, true)) {
            $locale = self::fromHeader($request->header('Accept-Language'), $supported)
                ?? Config::get('app.default_lang', 'uk');
        }
        self::set($locale);
    }

    public static function set(string $locale): void
    {
        self::$locale = $locale;
        self::$lines = self::file($locale);
        self::$fallback = $locale === 'en' ? [] : self::file('en');
    }

    public static function locale(): string
    {
        return self::$locale;
    }

    public static function get(string $key, array $params = []): string
    {
        $line = self::$lines[$key] ?? self::$fallback[$key] ?? $key;
        // Longest names first, so :n never eats the start of :name.
        uksort($params, static fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));
        foreach ($params as $name => $value) {
            $line = str_replace(':' . $name, (string) $value, $line);
        }
        return $line;
    }

    /** Names of shop items (lang/items.json, shared format with the old site). */
    public static function item(string $key): string
    {
        static $items = null;
        if ($items === null) {
            $json = json_decode((string) @file_get_contents(BASE_PATH . '/lang/items.json'), true);
            $items = is_array($json) ? $json : [];
        }
        $entry = $items[$key] ?? null;
        if (!is_array($entry)) {
            return $key;
        }
        return (string) ($entry[self::$locale] ?? $entry['en'] ?? $entry['uk'] ?? $key);
    }

    private static function file(string $locale): array
    {
        $path = BASE_PATH . '/lang/' . basename($locale) . '.php';
        return is_file($path) ? require $path : [];
    }

    private static function fromHeader(string $header, array $supported): ?string
    {
        foreach (explode(',', $header) as $part) {
            $code = strtolower(substr(trim($part), 0, 2));
            if ($code === 'ru') {
                $code = 'uk';
            }
            if (in_array($code, $supported, true)) {
                return $code;
            }
        }
        return null;
    }
}
