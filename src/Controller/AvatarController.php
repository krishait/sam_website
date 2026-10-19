<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Domain\Account;
use Sam\Repo\UserRepo;

/** Serves photos that users uploaded on the old site (they live in the old site's uploads folder). */
final class AvatarController
{
    private const TYPES = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp'];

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
}
