<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Security\ImageUpload;

/**
 * Home page hero (Admin → Головна сторінка → Головний блок): the logo (own upload or the default
 * /assets/img/logo.webp, shown or hidden, size), where the logo and the text stand (horizontal: left / center / right /
 * spread = logo left, text right; vertical: top / center / bottom / split = logo at the top, text at the bottom, any
 * pair), the side characters and the full-screen mode. The «download» link under them is always centred.
 * The old single position (logo_pos: center / left / right / top) is read as a pair (H_V_FROM_OLD) until saved again.
 *
 * Settings: storage/data/hero.json (a missing file = the defaults below, i.e. the layout before these settings, plus
 * full screen on). Logo uploads: public/uploads/backgrounds/logo_*.webp (PNG / WebP with transparency, re-encoded
 * by ImageUpload). On phones every position falls back to centred (CSS, see .hero--logo-* in app.css).
 */
final class HeroSettings
{
    public const H_POSITIONS = ['left', 'center', 'right', 'spread'];
    public const V_POSITIONS = ['top', 'center', 'bottom', 'split'];
    /** The old logo_pos → [horizontal, vertical]. */
    private const H_V_FROM_OLD = ['center' => ['center', 'center'], 'left' => ['left', 'center'], 'right' => ['right', 'center'], 'top' => ['center', 'split']];
    public const SIZES = ['s', 'm', 'l'];
    public const DEFAULT_LOGO = 'img/logo.webp';
    public const LOGO_MAX = 5 * 1024 * 1024;
    /** Header (navbar) logo: the default file, the home logo above, or an own upload (header_logo). */
    public const HEADER_MODES = ['default', 'hero', 'own'];
    public const HEADER_MAX = 2 * 1024 * 1024;
    private const DEFAULTS = ['logo' => '', 'logo_show' => true, 'logo_pos' => 'center', 'pos_h' => '', 'pos_v' => '', 'logo_size' => 'm', 'chars' => true, 'full' => true,
        'header' => 'default', 'header_logo' => '', 'web_url' => 'https://play.snmo.fun'];

    private static ?array $cache = null;

    /** @return array{logo: string, logo_show: bool, pos_h: string, pos_v: string, logo_size: string, chars: bool, full: bool} */
    public static function settings(): array
    {
        if (self::$cache === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = array_merge(self::DEFAULTS, is_array($s) ? $s : []);
            $logo = (string) $s['logo'];
            [$oldH, $oldV] = self::H_V_FROM_OLD[$s['logo_pos']] ?? ['center', 'center'];
            self::$cache = [
                'logo' => self::isLogoName($logo) && is_file(self::dir() . '/' . $logo) ? $logo : '',
                'logo_show' => (bool) $s['logo_show'],
                'pos_h' => in_array($s['pos_h'], self::H_POSITIONS, true) ? (string) $s['pos_h'] : $oldH,
                'pos_v' => in_array($s['pos_v'], self::V_POSITIONS, true) ? (string) $s['pos_v'] : $oldV,
                'logo_size' => in_array($s['logo_size'], self::SIZES, true) ? (string) $s['logo_size'] : 'm',
                'chars' => (bool) $s['chars'],
                'full' => (bool) $s['full'],
                'header' => in_array($s['header'], self::HEADER_MODES, true) ? (string) $s['header'] : 'default',
                // The game's web version («Грати в браузері» on the home page and in the cabinet); '' = no button
                'web_url' => self::cleanUrl((string) $s['web_url']),
                'header_logo' => preg_match('/^hlogo_[a-f0-9]{16}\.(webp|png)$/', (string) $s['header_logo']) && is_file(self::dir() . '/' . $s['header_logo']) ? (string) $s['header_logo'] : '',
            ];
        }
        return self::$cache;
    }

    public static function logoUrl(): string
    {
        $logo = self::settings()['logo'];
        return $logo === '' ? asset(self::DEFAULT_LOGO) : SiteBackground::DIR . '/' . $logo;
    }

    /** Navbar logo (every page, site and admin): 'hero' = the home logo, 'own' = its own upload, else the default file. */
    public static function headerLogoUrl(): string
    {
        $s = self::settings();
        return match (true) {
            $s['header'] === 'hero' => self::logoUrl(),
            $s['header'] === 'own' && $s['header_logo'] !== '' => SiteBackground::DIR . '/' . $s['header_logo'],
            default => asset(self::DEFAULT_LOGO),
        };
    }

    public static function setHeaderMode(string $mode): void
    {
        self::write(['header' => in_array($mode, self::HEADER_MODES, true) ? $mode : 'default']);
    }

    /** Own navbar logo: PNG / WebP with transparency, re-encoded (new name each time); switches the mode to 'own'. */
    public static function uploadHeaderLogo(array $file): string
    {
        $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException(ImageUpload::ERR_SIZE);
        }
        $info = $err === UPLOAD_ERR_OK ? @getimagesize((string) $file['tmp_name']) : false;
        if ($info !== false && !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException(ImageUpload::ERR_TYPE);
        }
        $name = ImageUpload::save($file, self::dir(), 'hlogo', self::HEADER_MAX, 800);
        $old = self::settings()['header_logo'];
        self::write(['header' => 'own', 'header_logo' => $name]);
        if ($old !== '' && $old !== $name) {
            @unlink(self::dir() . '/' . $old);
        }
        return $name;
    }

    /** Back to the default navbar logo; an own upload is removed. */
    public static function resetHeader(): void
    {
        $old = self::settings()['header_logo'];
        self::write(['header' => 'default', 'header_logo' => '']);
        if ($old !== '') {
            @unlink(self::dir() . '/' . $old);
        }
    }

    /** Hero section classes for the chosen layout. */
    public static function classes(): string
    {
        $s = self::settings();
        $out = ['hero', 'hero--h-' . $s['pos_h'], 'hero--v-' . $s['pos_v'], 'hero--logo-' . $s['logo_size']];
        if ($s['full']) {
            $out[] = 'hero--full';
        }
        if (!$s['logo_show']) {
            $out[] = 'hero--no-logo';
        }
        if (!$s['chars']) {
            $out[] = 'hero--no-chars';
        }
        return implode(' ', $out);
    }

    /** Admin form: position, size and the three switches. @return array the saved settings */
    public static function save(array $in): array
    {
        return self::write([
            'logo_show' => !empty($in['logo_show']),
            'pos_h' => in_array($in['pos_h'] ?? '', self::H_POSITIONS, true) ? (string) $in['pos_h'] : 'center',
            'pos_v' => in_array($in['pos_v'] ?? '', self::V_POSITIONS, true) ? (string) $in['pos_v'] : 'center',
            'logo_size' => in_array($in['logo_size'] ?? '', self::SIZES, true) ? (string) $in['logo_size'] : 'm',
            'chars' => !empty($in['chars']),
            'full' => !empty($in['full']),
            'web_url' => self::cleanUrl(trim((string) ($in['web_url'] ?? ''))),
        ]);
    }

    /** The game's web version, or '' when the admin left it empty. */
    public static function webUrl(): string
    {
        return self::settings()['web_url'];
    }

    /** An http(s) address only (anything else = no button). */
    private static function cleanUrl(string $url): string
    {
        return preg_match('#^https?://[^\s"<>]{3,300}$#i', $url) ? $url : '';
    }

    /** PNG or WebP only (a logo needs transparency); the previous uploaded logo is removed. @return string file name */
    public static function uploadLogo(array $file): string
    {
        $info = ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK ? @getimagesize((string) $file['tmp_name']) : false;
        if (($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE) {
            throw new RuntimeException(ImageUpload::ERR_SIZE);
        }
        if ($info !== false && !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException(ImageUpload::ERR_TYPE);
        }
        $name = ImageUpload::save($file, self::dir(), 'logo', self::LOGO_MAX, 1600);
        $old = self::settings()['logo'];
        self::write(['logo' => $name]);
        if ($old !== '' && $old !== $name) {
            @unlink(self::dir() . '/' . $old);
        }
        return $name;
    }

    public static function resetLogo(): void
    {
        $old = self::settings()['logo'];
        self::write(['logo' => '']);
        if ($old !== '') {
            @unlink(self::dir() . '/' . $old);
        }
    }

    private static function isLogoName(string $n): bool
    {
        return (bool) preg_match('/^logo_[a-f0-9]{16}\.(webp|png)$/', $n);
    }

    private static function write(array $changes): array
    {
        $out = array_merge(self::settings(), $changes);
        unset($out['logo_pos']); // replaced by pos_h / pos_v
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
        return self::settings();
    }

    private static function dir(): string
    {
        return BASE_PATH . '/public' . SiteBackground::DIR;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/hero.json';
    }
}
