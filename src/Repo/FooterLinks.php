<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Config;

/**
 * The social / download buttons of the footer (Admin → Сайт → Посилання у футері): an address and on/off for each.
 * Settings: storage/data/footer_links.json {"links": {"discord": {"url": "…", "on": true}, …}}; until the admin saves them
 * the addresses of config 'links' are used (shown when they have an address).
 */
final class FooterLinks
{
    /** The buttons in the footer order (label: lang links.<key>). */
    public const KEYS = ['discord', 'telegram', 'youtube', 'tiktok', 'instagram', 'facebook', 'download_apk'];

    private static ?array $cache = null;

    /** @return array<string, array{url: string, on: bool}> all buttons */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $saved = json_decode((string) @file_get_contents(self::file()), true);
        $saved = is_array($saved['links'] ?? null) ? $saved['links'] : null;
        $config = (array) Config::get('links', []);
        $out = [];
        foreach (self::KEYS as $k) {
            if ($saved !== null) {
                $url = self::cleanUrl((string) ($saved[$k]['url'] ?? ''));
                $out[$k] = ['url' => $url, 'on' => $url !== '' && !empty($saved[$k]['on'])];
            } else {
                $url = self::cleanUrl((string) ($config[$k] ?? ''));
                $out[$k] = ['url' => $url, 'on' => $url !== ''];
            }
        }
        return self::$cache = $out;
    }

    /** The footer: key => address of the buttons that are on. @return array<string, string> */
    public static function shown(): array
    {
        $out = [];
        foreach (self::all() as $k => $l) {
            if ($l['on']) {
                $out[$k] = $l['url'];
            }
        }
        return $out;
    }

    /** @param array<string, mixed> $in links[<key>][url|on] from the form. @return list<string> keys with a wrong address */
    public static function save(array $in): array
    {
        $links = [];
        $bad = [];
        foreach (self::KEYS as $k) {
            $raw = trim((string) ($in[$k]['url'] ?? ''));
            $url = self::cleanUrl($raw);
            if ($raw !== '' && $url === '') {
                $bad[] = $k;
            }
            $links[$k] = ['url' => $url, 'on' => $url !== '' && !empty($in[$k]['on'])];
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['links' => $links], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
        return $bad;
    }

    private static function cleanUrl(string $url): string
    {
        return preg_match('#^https?://[^\s"<>]{3,300}$#i', $url) ? $url : '';
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/footer_links.json';
    }
}