<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\Account;
use Sam\Domain\AvatarGallery;
use Sam\Repo\UserRepo;

/** Serves photos that users uploaded on the old site (they live in the old site's uploads folder). */
final class AvatarController
{
    private const TYPES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp'];

    /** Staff: players' photos offered in the avatar picker, with a hide/show toggle. */
    public function admin(Request $request): void
    {
        render('admin/avatars', ['title' => t('avatars.admin_title'), 'items' => AvatarGallery::players(true)]);
    }

    public function adminToggle(Request $request): never
    {
        $hash = $request->input('hash');
        $hide = $request->input('hide') === '1';
        AvatarGallery::setHidden($hash, $hide);
        Audit::log($hide ? 'avatar_hide' : 'avatar_show', null, ['hash' => $hash]);
        Session::flash('success', t('admin.done'));
        redirect('/admin/avatars');
    }

    public function legacy(Request $request, string $id): void
    {
        $user = ctype_digit($id) ? UserRepo::find((int) $id) : null;
        $file = $user ? Account::legacyAvatarFile((string) $user['photo']) : null;
        // The content decides the type, never the file name: anything but a real raster image is refused.
        $info = $file ? @getimagesize($file) : false;
        if (!$info || !isset(self::TYPES[$info[2]])) {
            throw new HttpException(404);
        }
        header('Content-Type: ' . self::TYPES[$info[2]]);
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: public, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($file);
    }

    private function thumbnail(string $file, int $width): ?string
    {
        $dir = BASE_PATH . '/storage/cache/thumbs';
        $out = $dir . '/' . sha1($file . '|' . $width) . '.webp';
        if (is_file($out) && filemtime($out) >= filemtime($file)) {
            return $out;
        }
        if (!function_exists('imagewebp') || (!is_dir($dir) && !@mkdir($dir, 0775, true))) {
            return null;
        }
        $src = @imagecreatefromstring((string) file_get_contents($file));
        if ($src === false) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        if ($w <= $width) {
            imagedestroy($src);
            return null;
        }
        $nh = max(1, (int) round($h * $width / $w));
        $dst = imagecreatetruecolor($width, $nh);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $nh, $w, $h);
        $ok = @imagewebp($dst, $out, 78);
        imagedestroy($src);
        imagedestroy($dst);
        return $ok ? $out : null;
    }

    /** Pictures from the old site's uploads/ (gallery, guides). Public, like they were on the old site. */
    public function legacyFile(Request $request): void
    {
        $p = $request->query('p');
        $file = \Sam\Domain\LegacyMedia::file($p);
        $info = $file ? @getimagesize($file) : false;
        $type = $info && isset(self::TYPES[$info[2]]) ? self::TYPES[$info[2]] : null;
        if ($type === null) {
            // Videos of the old gallery (mp4/webm), recognised by their first bytes.
            $file = \Sam\Domain\LegacyMedia::file($p, true);
            $type = $file ? \Sam\Domain\LegacyMedia::videoType($file) : null;
        }
        if ($type === null) {
            throw new HttpException(404);
        }
        // ?w=480: a cached WebP preview for the gallery grid instead of the full-size original.
        if ($request->query('w') === '480' && str_starts_with($type, 'image/') && $type !== 'image/gif') {
            $thumb = $this->thumbnail($file, 480);
            if ($thumb !== null) {
                [$file, $type] = [$thumb, 'image/webp'];
            }
        }
        header('Content-Type: ' . $type);
        header('Content-Length: ' . filesize($file));
        header('Cache-Control: public, max-age=604800');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($file);
    }
}
