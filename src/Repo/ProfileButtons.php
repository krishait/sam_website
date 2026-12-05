<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;

/**
 * Buttons of the profile card in the cabinet and the extra buttons of the rating page (Admin → Головна сторінка → Кнопки
 * кабінету й рейтингу): each profile button can be hidden and put into a category; categories show as separate rows
 * with a caption, in this order. A button also needs its feature to be on (quests, contests…), as before.
 * Settings: storage/data/buttons.json {"profile": {key: {"on": bool, "cat": string}}, "rating": {key: bool}}.
 */
final class ProfileButtons
{
    public const CATEGORIES = ['account', 'rewards', 'events', 'social'];
    /** key => [href, icon, label key, default category] in their order. */
    public const BUTTONS = [
        'settings' => ['/settings', '&#9881;', 'nav.settings', 'account'],
        'password' => ['/settings#password', '&#128274;', 'settings.change_password', 'account'],
        'characters' => ['/cabinet/characters', '&#129485;', 'cabinet.characters', 'account'],
        'undelivered' => ['/inventory', '&#128230;', 'nav.inventory', 'account'],
        'bonus_center' => ['/bonuses', '&#127873;', 'nav.bonuses', 'rewards'],
        'vip' => ['/cabinet/vip-rewards', '&#128081;', 'vip.rewards_title', 'rewards'],
        'guild' => ['/cabinet/guild-rewards', '&#9873;', 'gbonus.title', 'rewards'],
        'rating_rewards' => ['/cabinet/rating-rewards', '&#127894;', 'rrew.title', 'rewards'],
        'quests' => ['/cabinet/quests', '&#127919;', 'quest.title', 'rewards'],
        'badges' => ['/cabinet/badges', '&#127941;', 'badge.title', 'rewards'],
        'wheel' => ['/wheel', '&#127905;', 'wheel.title', 'events'],
        'contests' => ['/contests', '&#127942;', 'pbtn.contests', 'events'],
        'elections' => ['/elections', '&#128499;', 'elect.title', 'events'],
        'predictions' => ['/predictions', '&#128302;', 'pbtn.predictions', 'events'],
        'referrals' => ['/cabinet/referrals', '&#128140;', 'ref.title', 'social'],
        'mentor' => ['/cabinet/mentor', '&#129309;', 'mentor.title', 'social'],
        'social_bonus' => ['/cabinet/social', '&#128227;', 'sbonus.title', 'social'],
    ];
    /** Shown in the cabinet's first row, always open; every other button is under «Ще розділи» (folded, by category). */
    public const PRIMARY = ['bonus_center', 'characters', 'undelivered', 'settings'];
    /** Extra buttons on the rating page. */
    public const RATING = ['contests', 'predictions'];

    private static ?array $cache = null;

    private static function settings(): array
    {
        if (self::$cache === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $profile = [];
            foreach (self::BUTTONS as $k => [, , , $cat]) {
                $p = (array) ($s['profile'][$k] ?? []);
                $profile[$k] = ['on' => (bool) ($p['on'] ?? true), 'cat' => in_array($p['cat'] ?? '', self::CATEGORIES, true) ? (string) $p['cat'] : $cat];
            }
            $rating = [];
            foreach (self::RATING as $k) {
                $rating[$k] = (bool) ($s['rating'][$k] ?? true);
            }
            self::$cache = ['profile' => $profile, 'rating' => $rating];
        }
        return self::$cache;
    }

    /** @return array{on: bool, cat: string} */
    public static function profile(string $key): array
    {
        return self::settings()['profile'][$key] ?? ['on' => true, 'cat' => 'account'];
    }

    public static function rating(string $key): bool
    {
        return self::settings()['rating'][$key] ?? true;
    }

    /**
     * Rows for the cabinet: category => list of [key, href, icon, label], from the buttons that are on in the admin and
     * whose feature is available ($available: key => true).
     * @return array<string, list<array{0: string, 1: string, 2: string, 3: string}>>
     */
    public static function rows(array $available): array
    {
        $rows = array_fill_keys(self::CATEGORIES, []);
        foreach (self::BUTTONS as $k => [$href, $icon, $label]) {
            $p = self::profile($k);
            if ($p['on'] && !empty($available[$k])) {
                $rows[$p['cat']][] = [$k, $href, $icon, t($label)];
            }
        }
        return array_filter($rows);
    }

    public static function save(array $profile, array $rating): void
    {
        $out = ['profile' => [], 'rating' => []];
        foreach (self::BUTTONS as $k => $def) {
            $cat = (string) ($profile[$k]['cat'] ?? $def[3]);
            $out['profile'][$k] = ['on' => !empty($profile[$k]['on']), 'cat' => in_array($cat, self::CATEGORIES, true) ? $cat : $def[3]];
        }
        foreach (self::RATING as $k) {
            $out['rating'][$k] = !empty($rating[$k]);
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($out, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/buttons.json';
    }
}
