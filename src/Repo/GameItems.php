<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Lang;

/**
 * Every item that exists in the game (data/game_items.json, built by bin/build_game_items.php from data_base.bytes).
 * Entry: n = names by language (en, ru, zhcn), q = quality 0-7, i = site icon path or null, s = max stack, t = data type,
 * eq = equipment base stats (required level, hp, damage, defence, hit, dodge, power, gem sockets, suit id).
 * The same file has mount names ("mounts", by the mount_tid of listrolemount) and suit names ("suits").
 */
final class GameItems
{
    /** Game quality (grey, white, green, blue, purple, orange, red, pink) -> site rarity. */
    private const RARITY = ['common', 'common', 'uncommon', 'rare', 'epic', 'legendary', 'mythic', 'overlord'];

    private static ?array $data = null;

    /** @return array<int, array<string, mixed>> */
    public static function all(): array
    {
        return self::data()['items'];
    }

    /** The item's type in the game ("equipment", "gem" ...), or null when the game has no such item. */
    public static function typeOf(int $id): ?string
    {
        $t = self::data()['items'][$id]['t'] ?? null;
        return is_string($t) && $t !== '' ? $t : null;
    }

    /** Mount name by mount_tid (listrolemount), or null when the game data has none. */
    public static function mountName(int $id): ?string
    {
        $n = self::pick((array) (self::data()['mounts'][$id]['n'] ?? []));
        return $n === '' ? null : $n;
    }

    private static function data(): array
    {
        if (self::$data === null) {
            $json = json_decode((string) @file_get_contents(self::file()), true);
            self::$data = [
                'items' => is_array($json['items'] ?? null) ? $json['items'] : [],
                'mounts' => is_array($json['mounts'] ?? null) ? $json['mounts'] : [],
                'suits' => is_array($json['suits'] ?? null) ? $json['suits'] : [],
            ];
        }
        return self::$data;
    }

    /** Name in the page language, else en, ru, zhcn (the game has no Ukrainian names). */
    private static function pick(array $names): string
    {
        foreach ([Lang::locale(), 'en', 'ru', 'zhcn'] as $lang) {
            if (($names[$lang] ?? '') !== '') {
                return (string) $names[$lang];
            }
        }
        return '';
    }

    public static function file(): string
    {
        return BASE_PATH . '/data/game_items.json';
    }

    public static function find(int $id): ?array
    {
        $it = self::all()[$id] ?? null;
        return $it === null ? null : self::present($id, $it);
    }

    /** By id (exact or prefix) or by a part of the name in any language. @return list<array<string, mixed>> */
    public static function search(string $q, int $limit = 30): array
    {
        $q = mb_strtolower(trim($q));
        if ($q === '') {
            return [];
        }
        $exact = [];
        $rest = [];
        foreach (self::all() as $id => $it) {
            $sid = (string) $id;
            if ($sid === $q) {
                $exact[] = self::present((int) $id, $it);
                continue;
            }
            $hit = ctype_digit($q) && str_starts_with($sid, $q);
            if (!$hit) {
                foreach ($it['n'] ?? [] as $name) {
                    if (str_contains(mb_strtolower((string) $name), $q)) {
                        $hit = true;
                        break;
                    }
                }
            }
            if ($hit) {
                $rest[] = self::present((int) $id, $it);
                if (count($rest) >= $limit) {
                    break;
                }
            }
        }
        return array_slice([...$exact, ...$rest], 0, $limit);
    }

    /** @return array{id: int, name: string, alt: string, icon: string, rarity: string, stack: int, type: string} */
    /**
     * The admin item picker: game items filtered by text (id or any name), type, quality and «has a site icon», a page
     * at a time. @return array{items: list<array>, total: int}
     */
    public static function browse(string $q, string $type, string $rarity, bool $withIcon, int $offset, int $limit): array
    {
        $q = mb_strtolower(trim($q));
        $out = [];
        $total = 0;
        foreach (self::all() as $id => $it) {
            if ($type !== '' && (string) ($it['t'] ?? '') !== $type) {
                continue;
            }
            if ($rarity !== '' && (self::RARITY[(int) ($it['q'] ?? 0)] ?? 'common') !== $rarity) {
                continue;
            }
            if ($withIcon && ShopRepo::iconPath((string) ($it['i'] ?? '')) === null) {
                continue;
            }
            if ($q !== '') {
                $hit = str_starts_with((string) $id, $q);
                foreach ($hit ? [] : ($it['n'] ?? []) as $name) {
                    if (str_contains(mb_strtolower((string) $name), $q)) {
                        $hit = true;
                        break;
                    }
                }
                if (!$hit) {
                    continue;
                }
            }
            if ($total >= $offset && count($out) < $limit) {
                $out[] = self::present((int) $id, $it);
            }
            $total++;
        }
        return ['items' => $out, 'total' => $total];
    }

    /** Item types of the game data with their counts, for the picker's filter. @return array<string, int> */
    public static function types(): array
    {
        $out = [];
        foreach (self::all() as $it) {
            $t = (string) ($it['t'] ?? '');
            if ($t !== '') {
                $out[$t] = ($out[$t] ?? 0) + 1;
            }
        }
        ksort($out);
        return $out;
    }

    private static function present(int $id, array $it): array
    {
        $names = (array) ($it['n'] ?? []);
        $name = '';
        $nameLang = '';
        foreach ([Lang::locale(), 'en', 'ru', 'zhcn'] as $lang) {
            if (($names[$lang] ?? '') !== '') {
                $name = (string) $names[$lang];
                $nameLang = $lang;
                break;
            }
        }
        // The game has no Ukrainian names: show the other common language as a hint.
        $altLang = $nameLang === 'ru' ? 'en' : 'ru';
        $alt = (string) ($names[$altLang] ?? '');
        return [
            'id' => $id,
            'name' => $name !== '' ? $name : '#' . $id,
            'alt' => $alt !== $name ? $alt : '',
            'icon' => ShopRepo::iconUrl($it['i'] ?? null),
            // For the admin shop form: names per site language (uk takes the English name: the game has no Ukrainian)
            // and the icon as stored in shop_items.icon (null when the site has no picture for it).
            'names' => ['uk' => (string) ($names['en'] ?? $names['ru'] ?? ''), 'en' => (string) ($names['en'] ?? ''), 'ru' => (string) ($names['ru'] ?? '')],
            'icon_path' => ShopRepo::iconPath((string) ($it['i'] ?? '')),
            'rarity' => self::RARITY[(int) ($it['q'] ?? 0)] ?? 'common',
            'stack' => max(1, (int) ($it['s'] ?? 1)),
            'type' => (string) ($it['t'] ?? ''),
            'stats' => is_array($it['eq'] ?? null) ? $it['eq'] + ['suit_name' => (int) ($it['eq']['suit'] ?? 0) > 0 ? self::pick((array) (self::data()['suits'][$it['eq']['suit']]['n'] ?? [])) : ''] : null,
        ];
    }
}
