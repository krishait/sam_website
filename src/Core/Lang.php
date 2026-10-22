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
        // The visitor's own choice (language switch, saved on the account) wins; app.default_lang is the last resort.
        // Before that the browser's language (Accept-Language), unless app.lang_from_browser = false.
        $supported = Config::get('app.langs', ['uk', 'en']);
        $locale = $_SESSION['lang'] ?? ($_COOKIE['sam3_lang'] ?? null);
        if (!in_array($locale, $supported, true)) {
            $locale = (Config::get('app.lang_from_browser', true) ? self::fromHeader($request->header('Accept-Language'), $supported) : null)
                ?? Config::get('app.default_lang', 'uk');
        }
        if (!in_array($locale, $supported, true)) {
            $locale = (string) ($supported[0] ?? 'uk');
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

    /** Names / descriptions of shop items (lang/items.json + admin edits), the key itself when unknown. */
    public static function item(string $key): string
    {
        $entry = \Sam\Repo\ItemNames::all()[$key] ?? null;
        if (!is_array($entry)) {
            return $key;
        }
        foreach ([self::$locale, 'en', 'uk', 'ru'] as $lang) {
            if (is_string($entry[$lang] ?? null) && $entry[$lang] !== '') {
                return $entry[$lang];
            }
        }
        return $key;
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
            if ($code === 'ru' && !in_array('ru', $supported, true)) {
                $code = 'uk'; // sites configured without Russian
            }
            if (in_array($code, $supported, true)) {
                return $code;
            }
        }
        return null;
    }
}
