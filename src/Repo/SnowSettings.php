<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;

/**
 * Falling snow over the site (Admin → Сайт → Сніг): on/off, an optional date range, how much and how it falls, where it
 * shows. Drawn by app.js on a canvas that never takes clicks; visitors who ask the system for less motion get none, and
 * players can switch it off for themselves (a small button, remembered in their browser) when the admin allows it.
 * Settings: storage/data/snow.json.
 */
final class SnowSettings
{
    public const DEFAULTS = [
        'on' => false,
        'from' => '',          // Y-m-d, '' = no start date
        'to' => '',            // Y-m-d (inclusive), '' = no end date
        'count' => 80,         // flakes on a computer screen; phones get about half
        'size_min' => 2,       // px
        'size_max' => 5,
        'speed' => 1.0,        // fall speed multiplier
        'wind' => 0.3,         // sideways drift: negative = to the left
        'opacity' => 0.8,
        'color' => '#ffffff',
        'where' => 'all',      // all | home (the home page only)
        'phones' => true,
        'game' => false,       // also in the game client's web view
        'toggle' => true,      // players may turn it off for themselves
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            self::$cache = self::clean(is_array($s) ? $s : []);
        }
        return self::$cache;
    }

    /** The settings the page script gets, or null when no snow should fall on this page. */
    public static function forPage(string $path, bool $game): ?array
    {
        $s = self::all();
        if (!$s['on'] || ($game && !$s['game']) || ($s['where'] === 'home' && $path !== '/')) {
            return null;
        }
        $today = date('Y-m-d');
        if (($s['from'] !== '' && $today < $s['from']) || ($s['to'] !== '' && $today > $s['to'])) {
            return null;
        }
        return ['count' => $s['count'], 'min' => $s['size_min'], 'max' => $s['size_max'], 'speed' => $s['speed'], 'wind' => $s['wind'],
            'opacity' => $s['opacity'], 'color' => $s['color'], 'phones' => $s['phones'], 'toggle' => $s['toggle']];
    }

    public static function save(array $in): array
    {
        $s = self::clean([
            'on' => !empty($in['on']), 'from' => (string) ($in['from'] ?? ''), 'to' => (string) ($in['to'] ?? ''),
            'count' => $in['count'] ?? null, 'size_min' => $in['size_min'] ?? null, 'size_max' => $in['size_max'] ?? null,
            'speed' => $in['speed'] ?? null, 'wind' => $in['wind'] ?? null, 'opacity' => $in['opacity'] ?? null,
            'color' => (string) ($in['color'] ?? ''), 'where' => (string) ($in['where'] ?? ''),
            'phones' => !empty($in['phones']), 'game' => !empty($in['game']), 'toggle' => !empty($in['toggle']),
        ]);
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($s, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = $s;
        return $s;
    }

    /** Out-of-range values are pulled into the bounds, unknown ones get the default. */
    private static function clean(array $s): array
    {
        $d = self::DEFAULTS;
        $num = static fn ($v, $def, $min, $max) => is_numeric($v) ? max($min, min($max, $v + 0)) : $def;
        $date = static fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
        $out = [
            'on' => (bool) ($s['on'] ?? $d['on']),
            'from' => $date($s['from'] ?? ''),
            'to' => $date($s['to'] ?? ''),
            'count' => (int) $num($s['count'] ?? null, $d['count'], 5, 400),
            'size_min' => (int) $num($s['size_min'] ?? null, $d['size_min'], 1, 20),
            'size_max' => (int) $num($s['size_max'] ?? null, $d['size_max'], 1, 20),
            'speed' => round((float) $num($s['speed'] ?? null, $d['speed'], 0.1, 5), 2),
            'wind' => round((float) $num($s['wind'] ?? null, $d['wind'], -3, 3), 2),
            'opacity' => round((float) $num($s['opacity'] ?? null, $d['opacity'], 0.1, 1), 2),
            'color' => is_string($s['color'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $s['color']) ? strtolower($s['color']) : $d['color'],
            'where' => in_array($s['where'] ?? '', ['all', 'home'], true) ? $s['where'] : $d['where'],
            'phones' => (bool) ($s['phones'] ?? $d['phones']),
            'game' => (bool) ($s['game'] ?? $d['game']),
            'toggle' => (bool) ($s['toggle'] ?? $d['toggle']),
        ];
        if ($out['size_max'] < $out['size_min']) {
            $out['size_max'] = $out['size_min'];
        }
        return $out;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/snow.json';
    }
}
