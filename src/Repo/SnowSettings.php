<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Security\ImageUpload;

/**
 * Falling particles over the site (Admin → Сайт → Ефекти): snow by default, other shapes or the admin's own pictures.
 * On/off, an optional date range, how much and how it falls, where it shows. Drawn by app.js on a canvas that never
 * takes clicks; visitors who ask the system for less motion get none, and players can switch it off for themselves (a
 * small button, remembered in their browser) when the admin allows it.
 * Settings: storage/data/snow.json; own pictures: public/uploads/effects/eff_<id>.png (re-encoded, at most 128 px).
 */
final class SnowSettings
{
    /** dot = round flakes, flake / crystal = snowflakes, mix = all three, star, heart, leaf, custom = the uploaded pictures. */
    public const SHAPES = ['dot', 'flake', 'crystal', 'mix', 'star', 'heart', 'leaf', 'custom'];
    public const MAX_IMAGES = 6;
    public const MAX_UPLOAD = 1024 * 1024;
    private const DIR = '/uploads/effects';

    public const DEFAULTS = [
        'on' => false,
        'from' => '',          // Y-m-d, '' = no start date
        'to' => '',            // Y-m-d (inclusive), '' = no end date
        'shape' => 'dot',
        'spin' => true,        // shapes turn slowly while falling (not round flakes)
        'images' => [],        // ids of the uploaded pictures (shape custom: a random one per particle)
        'count' => 80,         // particles on a computer screen; phones get about half
        'size_min' => 2,       // px
        'size_max' => 5,
        'speed' => 1.0,        // fall speed multiplier
        'wind' => 0.3,         // sideways drift: negative = to the left
        'opacity' => 0.8,
        'color' => '#ffffff',  // not for pictures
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

    /** Public URLs of the uploaded pictures. @return array<string, string> id => url */
    public static function imageUrls(): array
    {
        $out = [];
        foreach (self::all()['images'] as $id) {
            $out[$id] = self::DIR . '/eff_' . $id . '.png';
        }
        return $out;
    }

    /** What the page script gets (also the admin preview), shape 'custom' without pictures falls back to round flakes. */
    public static function script(array $s): array
    {
        $images = array_values(self::imageUrls());
        return ['shape' => $s['shape'] === 'custom' && $images === [] ? 'dot' : $s['shape'], 'spin' => $s['spin'], 'images' => $images,
            'count' => $s['count'], 'min' => $s['size_min'], 'max' => $s['size_max'], 'speed' => $s['speed'], 'wind' => $s['wind'],
            'opacity' => $s['opacity'], 'color' => $s['color'], 'phones' => $s['phones'], 'toggle' => $s['toggle']];
    }

    /** The settings the page script gets, or null when nothing should fall on this page. */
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
        return self::script($s);
    }

    public static function save(array $in): array
    {
        return self::write(self::clean([
            'on' => !empty($in['on']), 'from' => (string) ($in['from'] ?? ''), 'to' => (string) ($in['to'] ?? ''),
            'shape' => (string) ($in['shape'] ?? ''), 'spin' => !empty($in['spin']), 'images' => self::all()['images'],
            'count' => $in['count'] ?? null, 'size_min' => $in['size_min'] ?? null, 'size_max' => $in['size_max'] ?? null,
            'speed' => $in['speed'] ?? null, 'wind' => $in['wind'] ?? null, 'opacity' => $in['opacity'] ?? null,
            'color' => (string) ($in['color'] ?? ''), 'where' => (string) ($in['where'] ?? ''),
            'phones' => !empty($in['phones']), 'game' => !empty($in['game']), 'toggle' => !empty($in['toggle']),
        ]));
    }

    /**
     * Adds a picture (PNG / WebP / GIF / JPEG up to 1 MB): re-encoded as PNG with transparency, at most 128 px on the long
     * side. Throws RuntimeException: upload, size, type (ImageUpload), limit. Returns its id.
     */
    public static function upload(array $file): string
    {
        $s = self::all();
        if (count($s['images']) >= self::MAX_IMAGES) {
            throw new RuntimeException('limit');
        }
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException(ImageUpload::ERR_SIZE);
        }
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
        if ((int) $file['size'] > self::MAX_UPLOAD) {
            throw new RuntimeException(ImageUpload::ERR_SIZE);
        }
        $data = (string) file_get_contents((string) $file['tmp_name']);
        $info = @getimagesizefromstring($data);
        if ($info === false || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_JPEG, IMAGETYPE_GIF], true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 16_000_000) {
            throw new RuntimeException(ImageUpload::ERR_TYPE);
        }
        $src = @imagecreatefromstring($data);
        if ($src === false) {
            throw new RuntimeException(ImageUpload::ERR_TYPE);
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $k = min(1, 128 / max($w, $h));
        $nw = max(1, (int) round($w * $k));
        $nh = max(1, (int) round($h * $k));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $dir = BASE_PATH . '/public' . self::DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
        $id = bin2hex(random_bytes(8));
        if (!@imagepng($dst, "$dir/eff_$id.png", 9)) {
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
        imagedestroy($src);
        imagedestroy($dst);
        $s['images'][] = $id;
        self::write($s);
        return $id;
    }

    public static function removeImage(string $id): void
    {
        $s = self::all();
        if (!in_array($id, $s['images'], true)) {
            throw new RuntimeException('not_found');
        }
        $s['images'] = array_values(array_diff($s['images'], [$id]));
        self::write($s);
        @unlink(BASE_PATH . '/public' . self::DIR . '/eff_' . $id . '.png');
    }

    private static function write(array $s): array
    {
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
        $images = array_values(array_filter((array) ($s['images'] ?? []), static fn ($id) => is_string($id) && preg_match('/^[0-9a-f]{16}$/', $id)
            && is_file(BASE_PATH . '/public' . self::DIR . '/eff_' . $id . '.png')));
        $out = [
            'on' => (bool) ($s['on'] ?? $d['on']),
            'from' => $date($s['from'] ?? ''),
            'to' => $date($s['to'] ?? ''),
            'shape' => in_array($s['shape'] ?? '', self::SHAPES, true) ? $s['shape'] : $d['shape'],
            'spin' => (bool) ($s['spin'] ?? $d['spin']),
            'images' => array_slice($images, 0, self::MAX_IMAGES),
            'count' => (int) $num($s['count'] ?? null, $d['count'], 5, 400),
            'size_min' => (int) $num($s['size_min'] ?? null, $d['size_min'], 1, 48),
            'size_max' => (int) $num($s['size_max'] ?? null, $d['size_max'], 1, 48),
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
