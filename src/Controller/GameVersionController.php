<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\Request;
use Sam\Repo\SiteSettings;

/**
 * GET /api/game/version - the latest game client for the "Update" icon on the game login screen.
 * Takes the newest file from public/assets/download/<platform>/ (names like sam3.0.2.apk, sam3.0.2.7z)
 * or the version + link from Admin -> Home page, whichever is newer.
 */
final class GameVersionController
{
    private const PLATFORMS = [
        'android' => ['dir' => 'android', 'ext' => 'apk', 'version' => 'android_version', 'url' => 'android_apk'],
        'windows' => ['dir' => 'windows', 'ext' => '7z|zip|exe', 'version' => 'windows_version', 'url' => 'windows_url'],
    ];

    public function show(Request $request): void
    {
        $out = ['ok' => true];
        foreach (self::PLATFORMS as $platform => $p) {
            $best = self::latestFile($p['dir'], $p['ext']);
            $adminVersion = SiteSettings::get($p['version']);
            $adminUrl = SiteSettings::get($p['url']);
            if ($adminVersion !== '' && $adminUrl !== '' && ($best === null || version_compare($adminVersion, $best['version'], '>='))) {
                $best = ['version' => $adminVersion, 'url' => $adminUrl];
            }
            $out[$platform] = $best ?? ['version' => '', 'url' => ''];
        }
        $out['android']['play'] = SiteSettings::get('android_play');
        header('Cache-Control: no-store');
        json_response($out);
    }

    /** @return array{version: string, url: string}|null */
    private static function latestFile(string $dir, string $ext): ?array
    {
        $path = BASE_PATH . '/public/assets/download/' . $dir;
        $best = null;
        foreach ((array) @scandir($path) as $name) {
            if (!is_string($name) || !preg_match('/^sam(\d+(?:\.\d+)+)\.(?:' . $ext . ')$/i', $name, $m) || !is_file($path . '/' . $name)) {
                continue;
            }
            if ($best === null || version_compare($m[1], $best['version'], '>')) {
                $best = ['version' => $m[1], 'url' => '/assets/download/' . $dir . '/' . rawurlencode($name)];
            }
        }
        return $best;
    }
}
