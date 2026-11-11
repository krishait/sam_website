<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Security\ImageUpload;

/**
 * Hero class videos on the home page («Класи героїв», Admin → Головна сторінка → Відео класів).
 *
 * Per class (1-6, as on the home page) three slots: 'main' (the look of the character, looped) and 'a1' / 'a2'
 * (attacks of an element, played once, then back to 'main'). Each slot: file (mp4 / webm), poster (webp, a frame
 * grabbed in the admin's browser) and, for attacks, an element key (ELEMENTS, translated as «Атака: Вогонь»).
 * Files: public/uploads/classes/c<n>_<slot>_<hex>.(mp4|webm|webp), a new name per upload. MP4 files are rewritten
 * with the index (moov) in front ("faststart", lossless), so playback starts before the whole file is loaded.
 * Settings: storage/data/class_videos.json. No SQL. The videos are not in git (big): see DEPLOY.md.
 */
final class ClassVideos
{
    public const DIR = '/uploads/classes';
    public const SLOTS = ['main', 'a1', 'a2'];
    public const CLASSES = [1, 2, 3, 4, 5, 6];
    public const ELEMENTS = ['fire', 'water', 'wind', 'ice', 'light', 'dark', 'earth', 'thunder', 'poison', 'none'];
    public const VIDEO_MAX = 200 * 1024 * 1024;

    private static ?array $cache = null;

    /** @return array<int, array<string, array{file: string, poster: string, element: string}>> */
    public static function all(): array
    {
        if (self::$cache === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $out = [];
            foreach (self::CLASSES as $c) {
                foreach (self::SLOTS as $slot) {
                    $v = (array) ($s[$c][$slot] ?? []);
                    $file = (string) ($v['file'] ?? '');
                    $poster = (string) ($v['poster'] ?? '');
                    $out[$c][$slot] = [
                        'file' => self::isName($file, 'mp4|webm') && is_file(self::dir() . '/' . $file) ? $file : '',
                        'poster' => self::isName($poster, 'webp') && is_file(self::dir() . '/' . $poster) ? $poster : '',
                        'element' => in_array($v['element'] ?? '', self::ELEMENTS, true) ? (string) $v['element'] : 'none',
                    ];
                }
            }
            self::$cache = $out;
        }
        return self::$cache;
    }

    /** Home page data for a class: null when it has no main video (the static art is shown then). */
    public static function forClass(int $class): ?array
    {
        $v = self::all()[$class] ?? null;
        if ($v === null || $v['main']['file'] === '') {
            return null;
        }
        $out = [];
        foreach (self::SLOTS as $slot) {
            if ($v[$slot]['file'] === '') {
                continue;
            }
            $out[$slot] = [
                'src' => self::url($v[$slot]['file']),
                'type' => str_ends_with($v[$slot]['file'], '.webm') ? 'video/webm' : 'video/mp4',
                'poster' => $v[$slot]['poster'] !== '' ? self::url($v[$slot]['poster']) : '',
                'element' => $v[$slot]['element'],
            ];
        }
        return $out;
    }

    public static function url(string $name): string
    {
        return self::DIR . '/' . $name;
    }

    /**
     * A new video for a slot (an upload, or a local file for the import script when $move is false).
     * @return string the stored file name
     */
    public static function setVideo(int $class, string $slot, string $path, bool $uploaded = true): string
    {
        self::check($class, $slot);
        $size = (int) @filesize($path);
        if ($size < 1 || $size > self::VIDEO_MAX) {
            throw new RuntimeException(ImageUpload::ERR_SIZE);
        }
        $head = (string) file_get_contents($path, false, null, 0, 16);
        $ext = match (true) {
            strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp' => 'mp4',
            str_starts_with($head, "\x1A\x45\xDF\xA3") => 'webm',
            default => throw new RuntimeException(ImageUpload::ERR_TYPE),
        };
        self::ensureDir();
        $name = "c{$class}_{$slot}_" . bin2hex(random_bytes(8)) . ".{$ext}";
        $dest = self::dir() . '/' . $name;
        $ok = $ext === 'mp4' ? Mp4Faststart::copy($path, $dest) : ($uploaded ? @move_uploaded_file($path, $dest) : @copy($path, $dest));
        if (!$ok) {
            @unlink($dest);
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
        $old = self::all()[$class][$slot];
        self::write($class, $slot, ['file' => $name, 'poster' => '']);
        self::drop($old['file']);
        self::drop($old['poster']);
        return $name;
    }

    /** Poster frame (a JPEG / PNG / WebP from the admin's browser), re-encoded to WebP. */
    public static function setPoster(int $class, string $slot, array $file): string
    {
        self::check($class, $slot);
        if (self::all()[$class][$slot]['file'] === '') {
            throw new RuntimeException('no_video');
        }
        self::ensureDir();
        $name = ImageUpload::save($file, self::dir(), "c{$class}_{$slot}p", 4 * 1024 * 1024, 1280);
        $old = self::all()[$class][$slot]['poster'];
        self::write($class, $slot, ['poster' => $name]);
        self::drop($old);
        return $name;
    }

    /** Poster from a local image file (import script), re-encoded to WebP like an upload. */
    public static function setPosterFromPath(int $class, string $slot, string $path): string
    {
        self::check($class, $slot);
        $src = @imagecreatefromstring((string) @file_get_contents($path));
        if ($src === false || self::all()[$class][$slot]['file'] === '') {
            throw new RuntimeException(ImageUpload::ERR_TYPE);
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, 1280 / max($w, $h));
        $dst = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
        self::ensureDir();
        $name = "c{$class}_{$slot}p_" . bin2hex(random_bytes(8)) . '.webp';
        if (!@imagewebp($dst, self::dir() . '/' . $name, 82)) {
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
        $old = self::all()[$class][$slot]['poster'];
        self::write($class, $slot, ['poster' => $name]);
        self::drop($old);
        return $name;
    }

    public static function setElement(int $class, string $slot, string $element): void
    {
        self::check($class, $slot);
        self::write($class, $slot, ['element' => in_array($element, self::ELEMENTS, true) ? $element : 'none']);
    }

    public static function remove(int $class, string $slot): void
    {
        self::check($class, $slot);
        $old = self::all()[$class][$slot];
        self::write($class, $slot, ['file' => '', 'poster' => '']);
        self::drop($old['file']);
        self::drop($old['poster']);
    }

    private static function check(int $class, string $slot): void
    {
        if (!in_array($class, self::CLASSES, true) || !in_array($slot, self::SLOTS, true)) {
            throw new RuntimeException('slot');
        }
    }

    private static function isName(string $n, string $ext): bool
    {
        return (bool) preg_match('/^c[1-6]_(main|a1|a2)p?_[a-f0-9]{16}\.(' . $ext . ')$/', $n);
    }

    private static function drop(string $name): void
    {
        if ($name !== '' && self::isName($name, 'mp4|webm|webp')) {
            @unlink(self::dir() . '/' . $name);
        }
    }

    private static function write(int $class, string $slot, array $changes): void
    {
        $all = self::all();
        $all[$class][$slot] = array_merge($all[$class][$slot], $changes);
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($all, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
    }

    private static function ensureDir(): void
    {
        if (!is_dir(self::dir()) && !@mkdir(self::dir(), 0775, true) && !is_dir(self::dir())) {
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
    }

    private static function dir(): string
    {
        return BASE_PATH . '/public' . self::DIR;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/class_videos.json';
    }
}
