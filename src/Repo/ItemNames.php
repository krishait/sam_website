<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;

/**
 * Item names and descriptions: lang/items.json (copied from the old site) plus the admin's own edits
 * in storage/data/item_names.json, so a code update never overwrites what the admin wrote.
 * Format of both: {"<key>": {"uk": "...", "en": "...", "ru": "..."}}.
 */
final class ItemNames
{
    public const LANGS = ['uk', 'en', 'ru'];
    private const MAX_NAME = 120;
    private const MAX_DESC = 2000;

    private static ?array $all = null;

    /** @return array<string, array<string, string>> */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = array_replace(self::read(self::baseFile()), self::read(self::customFile()));
        }
        return self::$all;
    }

    /** @return array<string, string> lang => text ('' when missing) */
    public static function get(string $key): array
    {
        $entry = self::all()[$key] ?? [];
        $out = [];
        foreach (self::LANGS as $lang) {
            $out[$lang] = is_string($entry[$lang] ?? null) ? $entry[$lang] : '';
        }
        return $out;
    }

    /**
     * Saves the texts of one key (name or description). Empty languages are left out. Returns true when something changed.
     * @param array<string, mixed> $texts lang => text
     */
    public static function put(string $key, array $texts, bool $isDescription = false): bool
    {
        if (!preg_match('/^[\w.\-]{1,100}$/', $key)) {
            return false;
        }
        $max = $isDescription ? self::MAX_DESC : self::MAX_NAME;
        $clean = [];
        foreach (self::LANGS as $lang) {
            $text = (string) ($texts[$lang] ?? '');
            // Plain text only: no control characters (new lines are kept in descriptions).
            $text = preg_replace($isDescription ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', str_replace("\r\n", "\n", $text)) ?? '';
            $text = trim(mb_substr($text, 0, $max));
            if ($text !== '') {
                $clean[$lang] = $text;
            }
        }
        if ($clean === array_filter(self::get($key), static fn (string $t): bool => $t !== '')) {
            return false; // nothing changed
        }

        $file = self::customFile();
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        $lock = fopen($file . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot lock ' . $file);
        }
        try {
            $custom = self::read($file);
            $custom[$key] = $clean;
            $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
            $json = json_encode($custom, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            if (file_put_contents($tmp, $json) === false || !rename($tmp, $file)) {
                @unlink($tmp);
                throw new RuntimeException('Cannot write ' . $file);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        self::$all = null;
        return true;
    }

    /** Many names at once (key => [lang => text]), one locked write of the file (bulk import). */
    public static function putMany(array $all): void
    {
        $file = self::customFile();
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        $lock = fopen($file . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot lock ' . $file);
        }
        try {
            $custom = self::read($file);
            foreach ($all as $key => $texts) {
                if (!preg_match('/^[\w.\-]{1,100}$/', (string) $key)) {
                    continue;
                }
                $clean = [];
                foreach (self::LANGS as $lang) {
                    $text = trim(mb_substr(preg_replace('/\p{C}/u', '', (string) ($texts[$lang] ?? '')) ?? '', 0, self::MAX_NAME));
                    if ($text !== '') {
                        $clean[$lang] = $text;
                    }
                }
                if ($clean !== []) {
                    $custom[$key] = $clean;
                }
            }
            $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
            $json = json_encode($custom, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
            if (file_put_contents($tmp, $json) === false || !rename($tmp, $file)) {
                @unlink($tmp);
                throw new RuntimeException('Cannot write ' . $file);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        self::$all = null;
    }

    public static function customFile(): string
    {
        return BASE_PATH . '/storage/data/item_names.json';
    }

    private static function baseFile(): string
    {
        return BASE_PATH . '/lang/items.json';
    }

    private static function read(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        // The names JSON is large: it is compiled once into a PHP array file that OPcache keeps in memory,
        // and rebuilt whenever the JSON changes (mtime + size in the cache name).
        $prefix = BASE_PATH . '/storage/cache/items_' . substr(md5($file), 0, 8) . '_';
        $cache = $prefix . md5(filemtime($file) . '|' . filesize($file)) . '.php';
        if (is_file($cache)) {
            $data = @include $cache;
            if (is_array($data)) {
                return $data;
            }
        }
        $json = json_decode((string) file_get_contents($file), true);
        $json = is_array($json) ? $json : [];
        $dir = dirname($cache);
        if (is_dir($dir) || @mkdir($dir, 0775, true)) {
            foreach (glob($prefix . '*.php') ?: [] as $old) { // older versions of this file only
                @unlink($old);
            }
            $tmp = $cache . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, '<?php return ' . var_export($json, true) . ';') !== false) {
                @rename($tmp, $cache);
            }
        }
        return $json;
    }
}
