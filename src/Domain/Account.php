<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Repo\UserRepo;

/** Account settings and password recovery. Errors are AccountException with key account.err_<key>. */
final class Account
{
    private const RESET_TTL = 3600;          // reset link lives 1 hour
    private const RESET_COOLDOWN = 300;      // one letter per 5 minutes per account
    public const AVATAR_DIR = '/uploads/avatars';
    private const LEGACY_DEFAULT_PHOTO = 'uploads/player_m.gif';   // the old site's "no photo" value
    private const LEGACY_MAX_BYTES = 5_000_000;

    public static function updateProfile(array $user, string $displayName, bool $notifyNewLogin): void
    {
        $displayName = trim(preg_replace('/\s+/u', ' ', $displayName) ?? '');
        if ($displayName !== '' && (mb_strlen($displayName) > 30 || !preg_match('/^[\p{L}\p{N} _.\-]+$/u', $displayName))) {
            throw new AccountException('display_name');
        }
        Db::get()->exec(
            'UPDATE user SET realName = ?, notify_on_new_login = ? WHERE id = ?',
            [$displayName === '' ? null : $displayName, $notifyNewLogin ? 1 : 0, (int) $user['id']]
        );
    }

    public static function changePassword(array $user, string $current, string $new, string $confirm): void
    {
        // Google/Telegram accounts have no password yet: they may set one without the old one.
        if (self::hasPassword($user) && !self::checkPassword($user, $current)) {
            throw new AccountException('wrong_password');
        }
        self::validateNewPassword($new, $confirm);
        UserRepo::updatePassword((int) $user['id'], Auth::hashPassword($new));
        // Every "remember me" on other devices stops working.
        Db::get()->exec('DELETE FROM auth_tokens WHERE user_id = ?', [(int) $user['id']]);
    }

    public static function hasPassword(array $user): bool
    {
        return (string) ($user['password'] ?? '') !== '';
    }

    public static function checkPassword(array $user, string $password): bool
    {
        $stored = (string) ($user['password'] ?? '');
        return $stored !== '' && str_starts_with($stored, '$2y$') && password_verify($password, $stored);
    }

    public static function validateNewPassword(string $new, string $confirm): void
    {
        if (strlen($new) < 8 || strlen($new) > 72) {
            throw new AccountException('password_rules');
        }
        if (!hash_equals($new, $confirm)) {
            throw new AccountException('password_mismatch');
        }
    }

    // ---------- Two-factor ----------

    public static function newTotpSecret(): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $s = '';
        foreach (str_split(random_bytes(20)) as $byte) {
            $s .= $alphabet[ord($byte) & 31];
        }
        return $s;
    }

    public static function totpUri(array $user, string $secret): string
    {
        $issuer = (string) Config::get('app.name', 'Sword and Magic');
        return 'otpauth://totp/' . rawurlencode($issuer . ':' . $user['username'])
            . '?secret=' . $secret . '&issuer=' . rawurlencode($issuer) . '&digits=6&period=30';
    }

    /** method: 0 off, 1 e-mail codes, 2 authenticator app (same values as the old site). */
    public static function setTwoFactor(array $user, int $method, ?string $secret): void
    {
        Db::get()->exec(
            'UPDATE user SET two_factor_method = ?, two_factor_secret = ?, two_factor_code = NULL, two_factor_expiry = NULL WHERE id = ?',
            [$method, $method === 2 ? $secret : null, (int) $user['id']]
        );
    }

    // ---------- Password recovery ----------

    /**
     * Creates a reset link. Returns null (and does nothing visible) when the e-mail is unknown
     * or a letter was sent recently, so the form never reveals which e-mails exist.
     * @return array{user: array, token: string}|null
     */
    public static function startReset(string $email): ?array
    {
        $user = Db::get()->one(
            'SELECT id, username, email, last_reset_request, password, google_id, telegram_id FROM user WHERE email = ? LIMIT 1',
            [mb_strtolower(trim($email))]
        );
        if ($user === null) {
            return null;
        }
        $last = $user['last_reset_request'] ? strtotime((string) $user['last_reset_request']) : 0;
        if ($last && time() - $last < self::RESET_COOLDOWN) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        // Only a hash is stored: someone reading the DB cannot use a pending link.
        Db::get()->exec(
            'UPDATE user SET reset_token = ?, reset_token_expiry = ?, last_reset_request = NOW() WHERE id = ?',
            [hash('sha256', $token), date('Y-m-d H:i:s', time() + self::RESET_TTL), (int) $user['id']]
        );
        return ['user' => $user, 'token' => $token];
    }

    public static function userForResetToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $row = Db::get()->one('SELECT id, username, reset_token_expiry FROM user WHERE reset_token = ? LIMIT 1', [hash('sha256', $token)]);
        if ($row === null || strtotime((string) $row['reset_token_expiry']) < time()) {
            return null;
        }
        return $row;
    }

    public static function finishReset(string $token, string $new, string $confirm): void
    {
        $user = self::userForResetToken($token);
        if ($user === null) {
            throw new AccountException('reset_invalid');
        }
        self::validateNewPassword($new, $confirm);
        $db = Db::get();
        $db->transaction(static function (Db $db) use ($user, $new, $token): void {
            $changed = $db->exec(
                'UPDATE user SET password = ?, reset_token = NULL, reset_token_expiry = NULL WHERE id = ? AND reset_token = ?',
                [Auth::hashPassword($new), (int) $user['id'], hash('sha256', $token)]
            );
            if ($changed !== 1) {
                throw new AccountException('reset_invalid');
            }
            $db->exec('DELETE FROM auth_tokens WHERE user_id = ?', [(int) $user['id']]);
        });
    }

    // ---------- Avatar ----------

    /**
     * Accepts JPEG/PNG/GIF/WebP up to 2 MB, re-encodes it to a 256x256 WebP/PNG with GD
     * (this drops anything hidden in the file) and stores it under public/uploads/avatars.
     */
    public static function saveAvatar(array $user, array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new AccountException('avatar_upload');
        }
        if ((int) $file['size'] > 2 * 1024 * 1024) {
            throw new AccountException('avatar_size');
        }
        if (!function_exists('imagecreatefromstring')) {
            throw new AccountException('avatar_upload');
        }
        $info = @getimagesize((string) $file['tmp_name']);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
            || $info[0] > 6000 || $info[1] > 6000) {
            throw new AccountException('avatar_type');
        }
        $src = @imagecreatefromstring((string) file_get_contents((string) $file['tmp_name']));
        if ($src === false) {
            throw new AccountException('avatar_type');
        }

        // Center crop to a square, scale to 256 px.
        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $dst = imagecreatetruecolor(256, 256);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), 256, 256, $side, $side);
        imagedestroy($src);

        $dir = BASE_PATH . '/public' . self::AVATAR_DIR;
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $ext = function_exists('imagewebp') ? 'webp' : 'png';
        $name = (int) $user['id'] . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $ok = $ext === 'webp' ? imagewebp($dst, $dir . '/' . $name, 85) : imagepng($dst, $dir . '/' . $name, 6);
        imagedestroy($dst);
        if (!$ok) {
            throw new AccountException('avatar_upload');
        }

        $path = ltrim(self::AVATAR_DIR, '/') . '/' . $name;
        self::setPhoto($user, $path);
        return $path;
    }

    /** A picture from the avatar picker: a stock one ("stock:<file>") or a photo another player uses (same path, no copy). */
    public static function pickAvatar(array $user, string $choice): void
    {
        $path = AvatarGallery::resolveChoice($choice);
        if ($path === null) {
            throw new AccountException('avatar_pick');
        }
        self::setPhoto($user, $path);
    }

    private static function setPhoto(array $user, string $path): void
    {
        $old = (string) ($user['photo'] ?? '');
        $db = Db::get();
        $db->exec('UPDATE user SET photo = ? WHERE id = ?', [$path, (int) $user['id']]);
        // The user's own upload is deleted once nobody uses it any more (others may have picked it from the gallery).
        if ($old !== $path && str_starts_with($old, ltrim(self::AVATAR_DIR, '/') . '/' . (int) $user['id'] . '_')
            && $db->value('SELECT 1 FROM user WHERE photo = ? LIMIT 1', [$old]) === null) {
            @unlink(BASE_PATH . '/public/' . $old);
        }
    }

    /**
     * Public URL of the avatar, or null when the user has none.
     * Photos uploaded on the old site ("uploads/<file>") are served by /avatar/{id} from the old site's folder.
     */
    public static function avatarUrl(?string $photo, int $userId = 0): ?string
    {
        $photo = (string) $photo;
        if (preg_match('#^uploads/avatars/\d+_[a-f0-9]{12}\.(webp|png)$#', $photo) && is_file(BASE_PATH . '/public/' . $photo)) {
            return '/' . $photo;
        }
        // Stock avatars: the old site stored them as uploads/avatars/<file>; the same files ship in assets/img/avatars.
        if (preg_match('#^uploads/avatars/([\w.-]+)$#', $photo, $m) && AvatarGallery::isStock($m[1])) {
            return AvatarGallery::stockUrl($m[1]);
        }
        if ($userId > 0 && self::legacyAvatarFile($photo) !== null) {
            return '/avatar/' . $userId . '?v=' . substr(hash('sha256', $photo), 0, 10);
        }
        return null;
    }

    /** Avatar URL with the default picture as fallback. */
    public static function avatarOrDefault(array $user): string
    {
        return self::avatarUrl($user['photo'] ?? null, (int) ($user['id'] ?? 0)) ?? asset('img/ui/avatar.webp');
    }

    /** Absolute path of an old-site photo, only inside <legacy.site_dir>/uploads and only raster image names. */
    public static function legacyAvatarFile(string $photo): ?string
    {
        if (!str_starts_with($photo, 'uploads/') || $photo === self::LEGACY_DEFAULT_PHOTO || str_contains($photo, '..')
            || !preg_match('/\.(jpe?g|png|gif|webp)$/i', $photo)) {
            return null;
        }
        // @: with open_basedir (aaPanel) the old site folder may be off-limits; then old photos are simply not shown.
        $dir = @realpath(rtrim((string) Config::get('legacy.site_dir', dirname(BASE_PATH) . '/sam'), '/\\') . '/uploads');
        if ($dir === false) {
            return null;
        }
        $file = @realpath($dir . '/' . substr($photo, strlen('uploads/')));
        if ($file === false || !str_starts_with($file, $dir . DIRECTORY_SEPARATOR) || !@is_file($file) || @filesize($file) > self::LEGACY_MAX_BYTES) {
            return null;
        }
        return $file;
    }
}
