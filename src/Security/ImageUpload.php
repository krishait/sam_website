<?php
declare(strict_types=1);

namespace Sam\Security;

use RuntimeException;

/**
 * User images (chat, gallery): only real JPEG/PNG/GIF/WebP, decoded and saved again as WebP,
 * so nothing but pixels survives (no scripts, no metadata, no polyglot files).
 */
final class ImageUpload
{
    public const ERR_UPLOAD = 'upload';
    public const ERR_SIZE = 'size';
    public const ERR_TYPE = 'type';

    /**
     * @param array $file one entry of $_FILES
     * @return string the file name written into $dir
     * @throws RuntimeException with one of the ERR_* codes as message
     */
    public static function save(array $file, string $dir, string $prefix, int $maxBytes, int $maxSide): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new RuntimeException(self::ERR_UPLOAD);
        }
        if ((int) $file['size'] > $maxBytes) {
            throw new RuntimeException(self::ERR_SIZE);
        }
        $info = @getimagesize((string) $file['tmp_name']);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40_000_000) {
            throw new RuntimeException(self::ERR_TYPE);
        }
        $src = function_exists('imagecreatefromstring') ? @imagecreatefromstring((string) file_get_contents((string) $file['tmp_name'])) : false;
        if ($src === false) {
            throw new RuntimeException(self::ERR_TYPE);
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = min(1, $maxSide / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            imagedestroy($dst);
            throw new RuntimeException(self::ERR_UPLOAD);
        }
        $ext = function_exists('imagewebp') ? 'webp' : 'png';
        $name = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        $ok = $ext === 'webp' ? @imagewebp($dst, $dir . '/' . $name, 82) : @imagepng($dst, $dir . '/' . $name, 6);
        imagedestroy($dst);
        if (!$ok) {
            throw new RuntimeException(self::ERR_UPLOAD);
        }
        return $name;
    }
}
