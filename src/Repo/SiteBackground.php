<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Security\ImageUpload;

/**
 * Site background (Admin → Налаштування сайту → Фон): the image behind every page and the home hero (default
 * /assets/img/hero.webp) and an optional muted looping video in the home hero.
 *
 * Settings: storage/data/background.json. Files: public/uploads/backgrounds/ (bg_*.webp images, re-encoded by
 * ImageUpload; bgv_*.mp4|webm videos, checked by their signature). A chosen image is applied through
 * public/uploads/backgrounds/site-bg.css (:root --site-bg, read by app.css), because the CSP allows no inline styles.
 * The video may also be a direct https URL (when the PHP upload limit is too small for the file).
 */
final class SiteBackground
{
    public const DIR = '/uploads/backgrounds';
    public const DEFAULT_IMAGE = '/assets/img/hero.webp?v=2';
    public const IMAGE_MAX = 10 * 1024 * 1024;
    public const VIDEO_MAX = 200 * 1024 * 1024;
    private const CSS = 'site-bg.css';

    private static ?array $cache = null;

    /** @return array{image: string, video: string, video_mobile: bool} */
    public static function settings(): array
    {
        if (self::$cache === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $image = (string) ($s['image'] ?? '');
            $video = (string) ($s['video'] ?? '');
            self::$cache = [
                'image' => self::isImageName($image) && is_file(self::dir() . '/' . $image) ? $image : '',
                'video' => self::isVideoName($video) && is_file(self::dir() . '/' . $video) || self::isVideoUrl($video) ? $video : '',
                'video_mobile' => (bool) ($s['video_mobile'] ?? false),
            ];
        }
        return self::$cache;
    }

    /** Background image URL (the uploaded one or hero.webp). */
    public static function imageUrl(): string
    {
        $image = self::settings()['image'];
        return $image === '' ? self::DEFAULT_IMAGE : self::DIR . '/' . $image;
    }

    /** Home hero video URL, '' = none. */
    public static function videoUrl(): string
    {
        $video = self::settings()['video'];
        return $video === '' || self::isVideoUrl($video) ? $video : self::DIR . '/' . $video;
    }

    /** <link> href of the stylesheet that sets the chosen image, null = the default from app.css. */
    public static function cssUrl(): ?string
    {
        $file = self::dir() . '/' . self::CSS;
        return self::settings()['image'] !== '' && is_file($file) ? self::DIR . '/' . self::CSS . '?v=' . filemtime($file) : null;
    }

    /** Uploaded background images, newest first: list of file names. */
    public static function images(): array
    {
        $files = glob(self::dir() . '/bg_*.webp') ?: [];
        usort($files, static fn ($a, $b) => filemtime($b) <=> filemtime($a));
        return array_values(array_filter(array_map('basename', $files), [self::class, 'isImageName']));
    }

    /** Uploaded videos: list of file names. */
    public static function videos(): array
    {
        return array_values(array_filter(array_map('basename', glob(self::dir() . '/bgv_*') ?: []), [self::class, 'isVideoName']));
    }

    /** The smaller of PHP's upload_max_filesize and post_max_size, in bytes. */
    public static function phpUploadLimit(): int
    {
        $bytes = static function (string $v): int {
            $v = trim($v);
            $n = (int) $v;
            return match (strtolower(substr($v, -1))) {
                'g' => $n * 1024 ** 3,
                'm' => $n * 1024 ** 2,
                'k' => $n * 1024,
                default => $n,
            };
        };
        $limits = array_filter([$bytes((string) ini_get('upload_max_filesize')), $bytes((string) ini_get('post_max_size'))], static fn ($n) => $n > 0);
        return $limits === [] ? 0 : min($limits);
    }

    /** @return string the saved file name */
    public static function uploadImage(array $file): string
    {
        $name = ImageUpload::save($file, self::dir(), 'bg', self::IMAGE_MAX, 3840);
        self::write(['image' => $name]);
        return $name;
    }

    public static function pickImage(string $name): void
    {
        if (!in_array($name, self::images(), true)) {
            throw new RuntimeException('not_found');
        }
        self::write(['image' => $name]);
    }

    public static function resetImage(): void
    {
        self::write(['image' => '']);
    }

    /** Deletes an uploaded image that is not the current background. */
    public static function deleteImage(string $name): void
    {
        if (!in_array($name, self::images(), true) || $name === self::settings()['image']) {
            throw new RuntimeException('in_use');
        }
        @unlink(self::dir() . '/' . $name);
    }

    /**
     * An mp4 / webm upload, recognised by its signature (not by the name or the browser's type).
     * @return string the saved file name
     */
    public static function uploadVideo(array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException(ImageUpload::ERR_SIZE);
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
        if ((int) $file['size'] > self::VIDEO_MAX) {
            throw new RuntimeException(ImageUpload::ERR_SIZE);
        }
        $head = (string) file_get_contents((string) $file['tmp_name'], false, null, 0, 16);
        $ext = match (true) {
            strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp' => 'mp4',
            str_starts_with($head, "\x1A\x45\xDF\xA3") => 'webm',
            default => null,
        };
        if ($ext === null) {
            throw new RuntimeException(ImageUpload::ERR_TYPE);
        }
        if (!is_dir(self::dir()) && !@mkdir(self::dir(), 0775, true) && !is_dir(self::dir())) {
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
        $name = 'bgv_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!@move_uploaded_file((string) $file['tmp_name'], self::dir() . '/' . $name)) {
            throw new RuntimeException(ImageUpload::ERR_UPLOAD);
        }
        $old = self::settings()['video'];
        self::write(['video' => $name]);
        self::dropVideoFile($old);
        return $name;
    }

    public static function setVideoUrl(string $url): void
    {
        $url = trim($url);
        if (!self::isVideoUrl($url)) {
            throw new RuntimeException('url');
        }
        $old = self::settings()['video'];
        self::write(['video' => $url]);
        self::dropVideoFile($old);
    }

    public static function removeVideo(): void
    {
        $old = self::settings()['video'];
        self::write(['video' => '']);
        self::dropVideoFile($old);
    }

    public static function setVideoMobile(bool $on): void
    {
        self::write(['video_mobile' => $on]);
    }

    public static function isVideoUrl(string $v): bool
    {
        return (bool) preg_match('~^https://[^\s<>"\'()\\\\]{3,500}$~i', $v);
    }

    private static function isImageName(string $n): bool
    {
        return (bool) preg_match('/^bg_[a-f0-9]{16}\.webp$/', $n);
    }

    private static function isVideoName(string $n): bool
    {
        return (bool) preg_match('/^bgv_[a-f0-9]{16}\.(mp4|webm)$/', $n);
    }

    /** An uploaded video file that is no longer used is removed (videos are big). */
    private static function dropVideoFile(string $old): void
    {
        if (self::isVideoName($old) && $old !== self::settings()['video']) {
            @unlink(self::dir() . '/' . $old);
        }
    }

    private static function write(array $changes): void
    {
        $out = array_merge(self::settings(), $changes);
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
        // The stylesheet with the chosen image (names are bg_<hex>.webp, nothing to escape).
        $css = self::dir() . '/' . self::CSS;
        if ($out['image'] === '') {
            @unlink($css);
        } else {
            if (!is_dir(self::dir())) {
                @mkdir(self::dir(), 0775, true);
            }
            if (@file_put_contents($css, ':root { --site-bg: url("' . self::DIR . '/' . $out['image'] . '"); }' . "\n", LOCK_EX) === false) {
                throw new RuntimeException('Cannot write ' . $css);
            }
        }
    }

    private static function dir(): string
    {
        return BASE_PATH . '/public' . self::DIR;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/background.json';
    }
}
