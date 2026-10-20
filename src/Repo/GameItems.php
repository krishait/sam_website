<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Lang;

/**
 * Every item that exists in the game (data/game_items.json, built by bin/build_game_items.php from data_base.bytes).
 * Entry: n = names by language (en, ru, zhcn), q = quality 0-7, i = site icon path or null, s = max stack, t = data type.
 */
final class GameItems
{
    /** Game quality (grey, white, green, blue, purple, orange, red, pink) -> site rarity. */
    private const RARITY = ['common', 'common', 'uncommon', 'rare', 'epic', 'legendary', 'mythic', 'overlord'];

    private static ?array $items = null;

    /** @return array<int, array<string, mixed>> */
    public static function all(): array
    {
        if (self::$items === null) {
            $json = json_decode((string) @file_get_contents(self::file()), true);
            self::$items = is_array($json['items'] ?? null) ? $json['items'] : [];
        }
        return self::$items;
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
            'rarity' => self::RARITY[(int) ($it['q'] ?? 0)] ?? 'common',
            'stack' => max(1, (int) ($it['s'] ?? 1)),
            'type' => (string) ($it['t'] ?? ''),
        ];
    }
}
