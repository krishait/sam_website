<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Lang;
use Sam\Security\HtmlSanitizer;

/**
 * Rules / Privacy / About texts (footer links, registration form). The old site's texts ship in data/info_pages.json;
 * what the admin edits is saved over them in storage/data/info_pages.json. HTML is cleaned on save and on read.
 */
final class InfoPages
{
    public const PAGES = ['rules', 'privacy', 'about'];
    public const LANGS = ['uk', 'en', 'ru'];

    private static ?array $cache = null;

    /** @return array{title: string, html: string} in the current language (falls back to uk, then en) */
    public static function get(string $page): array
    {
        $all = self::all();
        foreach ([Lang::locale(), 'uk', 'en'] as $l) {
            $p = $all[$page][$l] ?? null;
            if ($p !== null && trim($p['html']) !== '') {
                return ['title' => $p['title'] !== '' ? $p['title'] : t('info.' . $page), 'html' => HtmlSanitizer::clean($p['html'])];
            }
        }
        return ['title' => t('info.' . $page), 'html' => ''];
    }

    /** @return array<string, array<string, array{title: string, html: string}>> page => lang => text */
    public static function all(): array
    {
        if (self::$cache === null) {
            $defaults = json_decode((string) @file_get_contents(BASE_PATH . '/data/info_pages.json'), true);
            $saved = json_decode((string) @file_get_contents(self::file()), true);
            $out = [];
            foreach (self::PAGES as $page) {
                foreach (self::LANGS as $l) {
                    $p = $saved[$page][$l] ?? $defaults[$page][$l] ?? [];
                    $out[$page][$l] = ['title' => (string) ($p['title'] ?? ''), 'html' => (string) ($p['html'] ?? '')];
                }
            }
            self::$cache = $out;
        }
        return self::$cache;
    }

    /** Saves every page/language from the admin form ($in[page][lang][title|html]). */
    public static function save(array $in): void
    {
        $out = self::all();
        foreach (self::PAGES as $page) {
            foreach (self::LANGS as $l) {
                if (!isset($in[$page][$l]) || !is_array($in[$page][$l])) {
                    continue;
                }
                $out[$page][$l] = [
                    'title' => mb_substr(trim(strip_tags((string) ($in[$page][$l]['title'] ?? ''))), 0, 120),
                    'html' => HtmlSanitizer::clean((string) ($in[$page][$l]['html'] ?? '')),
                ];
            }
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/info_pages.json';
    }
}
