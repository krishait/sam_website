<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;

/**
 * Pictures the old site keeps in its uploads/ folder (gallery, guides): served by /legacy-file?p=uploads/...,
 * images only, confined to <legacy.site_dir>/uploads.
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
        // @: with open_basedir (aaPanel) the old site folder may be off-limits; then the picture is simply missing.
        $dir = @realpath(rtrim((string) Config::get('legacy.site_dir', dirname(BASE_PATH) . '/sam'), '/\\') . '/uploads');
        if ($dir === false) {
            return null;
        }
        $file = @realpath($dir . '/' . substr($path, strlen('uploads/')));
        if ($file === false || !str_starts_with($file, $dir . DIRECTORY_SEPARATOR) || !@is_file($file) || @filesize($file) > ($video ? 200_000_000 : self::MAX_BYTES)) {
            return null;
        }
        return $file;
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
