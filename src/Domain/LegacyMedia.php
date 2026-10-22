<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;

/**
 * Files the old site kept in its uploads/ folder (gallery, guides, chat, profile photos): served by
 * /legacy-file?p=uploads/..., images (and gallery videos) only. Looked up in every folder of uploadDirs(), so the
 * site keeps working when the old site folder is moved or removed after copying its uploads/ next to sam_v3.
 */
final class LegacyMedia
{
    private const MAX_BYTES = 20_000_000;

    public static function url(string $path): string
    {
        return '/legacy-file?p=' . rawurlencode(ltrim($path, '/'));
    }

    /** Absolute file for an "uploads/..." path, or null. */
    public static function file(string $path, bool $video = false): ?string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        $ext = $video ? 'mp4|webm' : 'jpe?g|png|gif|webp';
        if (!preg_match('#^uploads/[\w\-./ ]{1,200}\.(' . $ext . ')$#i', $path) || str_contains($path, '..')) {
            return null;
        }
        return self::find(substr($path, strlen('uploads/')), $video ? 200_000_000 : self::MAX_BYTES);
    }

    /**
     * Folders that may hold the old uploads, in this order: legacy.uploads_dirs from config.php, else
     * <legacy.site_dir>/uploads (the old site), sam_v3/public/uploads and sam_v3/storage/uploads (a copy).
     * @return list<string> existing folders (realpath)
     */
    public static function uploadDirs(): array
    {
        static $dirs = null;
        if ($dirs === null) {
            $list = Config::get('legacy.uploads_dirs');
            if (!is_array($list) || $list === []) {
                $list = [
                    rtrim((string) Config::get('legacy.site_dir', dirname(BASE_PATH) . '/sam'), '/\\') . '/uploads',
                    BASE_PATH . '/public/uploads',
                    BASE_PATH . '/storage/uploads',
                ];
            }
            $dirs = [];
            foreach ($list as $d) {
                // @: with open_basedir (aaPanel) a folder outside the site may be off-limits: it is skipped.
                $real = @realpath((string) $d);
                if ($real !== false && @is_dir($real)) {
                    $dirs[] = $real;
                }
            }
            $dirs = array_values(array_unique($dirs));
        }
        return $dirs;
    }

    /** First existing file "<dir>/$relative" (a path under uploads/) inside one of uploadDirs(), or null. */
    public static function find(string $relative, int $maxBytes): ?string
    {
        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }
        foreach (self::uploadDirs() as $dir) {
            $file = @realpath($dir . '/' . $relative);
            if ($file !== false && str_starts_with($file, $dir . DIRECTORY_SEPARATOR) && @is_file($file) && @filesize($file) <= $maxBytes) {
                return $file;
            }
        }
        return null;
    }

    /** video/mp4 or video/webm by the file's first bytes, null for anything else. */
    public static function videoType(string $file): ?string
    {
        $head = (string) @file_get_contents($file, false, null, 0, 12);
        if (strlen($head) === 12 && substr($head, 4, 4) === 'ftyp') {
            return 'video/mp4';
        }
        return str_starts_with($head, "\x1A\x45\xDF\xA3") ? 'video/webm' : null;
    }

    /** Links to the old site's uploads in stored HTML (http://snmo.fun/uploads/..., uploads/...) go through the local route. */
    public static function rewriteHtml(string $html): string
    {
        return (string) preg_replace_callback(
            '~\b(src|href)="(?:https?://(?:www\.)?snmo\.fun)?/?(uploads/[^"?#]+)"~i',
            static fn (array $m): string => $m[1] . '="' . htmlspecialchars(self::url(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')), ENT_QUOTES) . '"',
            $html
        );
    }
}
