<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Security\ImageUpload;

/**
 * Site icon (Admin → Головна сторінка → Іконка сайту). Default: /favicon.svg. An upload (PNG / WebP / ICO, up to 1 MB)
 * is fitted into a square on a transparent background and saved by GD as PNGs 16, 32, 48 and 180 (apple-touch-icon)
 * plus a favicon .ico holding the 16 / 32 / 48 PNGs, all named fav_<hex>_* in public/uploads/backgrounds/ (a new
 * name per upload, so browsers fetch it at once). SVG is not accepted: an uploaded SVG can carry scripts.
 * Settings: storage/data/favicon.json. Used by layout.php on every page (site and admin).
 */
final class SiteIcon
{
    public const MAX = 1024 * 1024;
    public const SIZES = [16, 32, 48, 180, 192, 512]; // 192 and 512: the installed-site (PWA) icon
    private const DEFAULT = '/favicon.svg';

    private static ?string $cache = null;

    /** Current upload id (hex), '' = the default. */
    public static function id(): string
    {
        if (self::$cache === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $id = (string) ($s['id'] ?? '');
            self::$cache = preg_match('/^[a-f0-9]{16}$/', $id) && is_file(self::dir() . "/fav_{$id}.ico") ? $id : '';
        }
        return self::$cache;
    }

    /** @return list<array{rel: string, href: string, type?: string, sizes?: string}> the <link> tags for <head> */
    public static function links(): array
    {
        $id = self::id();
        if ($id === '') {
            return [['rel' => 'icon', 'href' => self::DEFAULT . '?v=' . (int) @filemtime(BASE_PATH . '/public' . self::DEFAULT), 'type' => 'image/svg+xml']];
        }
        $base = SiteBackground::DIR . "/fav_{$id}";
        return [
            ['rel' => 'icon', 'href' => "{$base}.ico", 'sizes' => '16x16 32x32 48x48'],
            ['rel' => 'icon', 'href' => "{$base}_32.png", 'type' => 'image/png', 'sizes' => '32x32'],
            ['rel' => 'apple-touch-icon', 'href' => "{$base}_180.png", 'sizes' => '180x180'],
        ];
    }

    /** Preview URL for the admin page. */
    public static function previewUrl(): string
    {
        $id = self::id();
        return $id === '' ? self::DEFAULT : SiteBackground::DIR . "/fav_{$id}_180.png";
    }

    /** @return string the new id */
    public static function upload(array $file): string
    {
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException(ImageUpload::ERR_SIZE);
        }
        if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
        if ((int) $file['size'] > self::MAX) {
            throw new RuntimeException(ImageUpload::ERR_SIZE);
        }
        $data = (string) file_get_contents((string) $file['tmp_name']);
        if (str_starts_with($data, "\0\0\1\0")) {
            $data = self::pngFromIco($data);
        }
        $info = @getimagesizefromstring($data);
        if ($info === false || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_JPEG, IMAGETYPE_GIF], true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 16_000_000) {
            throw new RuntimeException(ImageUpload::ERR_TYPE);
        }
        $src = @imagecreatefromstring($data);
        if ($src === false) {
            throw new RuntimeException(ImageUpload::ERR_TYPE);
        }
        if (!is_dir(self::dir()) && !@mkdir(self::dir(), 0775, true) && !is_dir(self::dir())) {
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
        $id = bin2hex(random_bytes(8));
        $pngs = [];
        foreach (self::SIZES as $size) {
            $png = self::square($src, $size);
            if (@file_put_contents(self::dir() . "/fav_{$id}_{$size}.png", $png) === false) {
                throw new RuntimeException(ImageUpload::ERR_UPLOAD);
            }
            $pngs[$size] = $png;
        }
        imagedestroy($src);
        if (@file_put_contents(self::dir() . "/fav_{$id}.ico", self::ico([16 => $pngs[16], 32 => $pngs[32], 48 => $pngs[48]])) === false) {
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
        $old = self::id();
        self::write($id);
        self::drop($old);
        return $id;
    }

    public static function reset(): void
    {
        $old = self::id();
        self::write('');
        self::drop($old);
    }

    /** The image fitted into a size × size square, transparent around it, as PNG bytes. */
    private static function square(\GdImage $src, int $size): string
    {
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = $size / max($w, $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($size, $size);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
        imagecopyresampled($dst, $src, intdiv($size - $nw, 2), intdiv($size - $nh, 2), 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagepng($dst, null, 9);
        imagedestroy($dst);
        return (string) ob_get_clean();
    }

    /** An .ico with PNG images inside (read by every current browser and Windows Vista+). */
    private static function ico(array $pngs): string
    {
        $head = pack('vvv', 0, 1, count($pngs));
        $dir = '';
        $body = '';
        $offset = 6 + 16 * count($pngs);
        foreach ($pngs as $size => $png) {
            $dir .= pack('CCCCvvVV', $size >= 256 ? 0 : $size, $size >= 256 ? 0 : $size, 0, 0, 1, 32, strlen($png), $offset);
            $body .= $png;
            $offset += strlen($png);
        }
        return $head . $dir . $body;
    }

    /** The biggest PNG image stored in an .ico (GD cannot read old BMP-style icons: those are refused as "type"). */
    private static function pngFromIco(string $ico): string
    {
        $n = unpack('v', $ico, 4)[1];
        $best = '';
        $bestSize = -1;
        for ($i = 0; $i < min($n, 64); $i++) {
            $e = @unpack('Cw/Ch/x2/x4/Vlen/Voff', $ico, 6 + 16 * $i);
            if ($e === false) {
                break;
            }
            $img = substr($ico, $e['off'], $e['len']);
            $size = ($e['w'] ?: 256) * ($e['h'] ?: 256);
            if (str_starts_with($img, "\x89PNG") && $size > $bestSize) {
                $best = $img;
                $bestSize = $size;
            }
        }
        if ($best === '') {
            throw new RuntimeException(ImageUpload::ERR_TYPE);
        }
        return $best;
    }

    private static function drop(string $id): void
    {
        if ($id === '' || $id === self::id()) {
            return;
        }
        foreach (array_merge(["fav_{$id}.ico"], array_map(static fn ($s) => "fav_{$id}_{$s}.png", self::SIZES)) as $f) {
            @unlink(self::dir() . '/' . $f);
        }
    }

    private static function write(string $id): void
    {
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['id' => $id]), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
    }

    private static function dir(): string
    {
        return BASE_PATH . '/public' . SiteBackground::DIR;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/favicon.json';
    }
}
