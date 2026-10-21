<?php
declare(strict_types=1);

namespace Sam\Core;

final class Config
{
    private static array $items = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            http_response_code(500);
            exit('Missing config/config.php - copy config/config.example.php and fill it in.');
        }
        self::$items = require $file;
    }

    /** Values saved from the admin panel (e.g. payment settings) laid over config.php. */
    public static function override(array $items): void
    {
        self::$items = array_replace_recursive(self::$items, $items);
    }

    /** Dot-notation lookup: Config::get('db.host'). */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }
        return $value;
    }
}
