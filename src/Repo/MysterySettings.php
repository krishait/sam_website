<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Config;
use Sam\Domain\BattlePass;

/**
 * The mystery case (Admin → Бонусні кейси → Таємний кейс): what it drops.
 *  - mode 'auto' (the old behaviour, the default): any item for sale outside the excluded categories, every item the
 *    same chance or weighted by its rarity;
 *  - mode 'list': the admin's prizes (an item × count, G-Coins, B-Coins of a server, premium days), each with a weight.
 * Saved in storage/data/mystery.json; before the first save config.php cases.mystery applies.
 */
final class MysterySettings
{
    public const RARITIES = ['common', 'uncommon', 'rare', 'epic', 'legendary', 'mythic', 'overlord'];
    public const MAX_PRIZES = 40;
    private const DEFAULT_EXCLUDED = ['gems', 'blessings', 'other', 'vipshop', 'test', 'siteitem'];

    private static ?array $cache = null;

    /** @return array{mode: string, exclude: list<string>, weights: array<string, int>, prizes: list<array>} */
    public static function all(): array
    {
        if (self::$cache === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $saved = is_array($s);
            $s = $saved ? $s : [];
            $exclude = $saved ? (array) ($s['exclude'] ?? []) : (array) Config::get('cases.mystery.exclude_categories', self::DEFAULT_EXCLUDED);
            $weights = $saved ? (array) ($s['weights'] ?? []) : (array) Config::get('cases.mystery.rarity_weights', []);
            self::$cache = [
                'mode' => ($s['mode'] ?? 'auto') === 'list' ? 'list' : 'auto',
                'exclude' => array_values(array_map('strval', $exclude)),
                'weights' => array_filter(array_map('intval', array_intersect_key($weights, array_flip(self::RARITIES))), static fn ($w) => $w > 0),
                'prizes' => array_values(array_filter((array) ($s['prizes'] ?? []), static fn ($p) => is_array($p) && (int) ($p['weight'] ?? 0) > 0)),
            ];
        }
        return self::$cache;
    }

    /** @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $mode = ($in['mode'] ?? '') === 'list' ? 'list' : 'auto';
        $exclude = array_values(array_intersect(ShopCategories::keys(), array_map('strval', (array) ($in['exclude'] ?? []))));
        $weights = [];
        foreach (self::RARITIES as $r) {
            $w = (int) ($in['weights'][$r] ?? 0);
            if ($w < 0 || $w > 1_000_000) {
                $bad[] = t('rarity.' . $r);
            } elseif ($w > 0) {
                $weights[$r] = $w;
            }
        }
        $prizes = [];
        foreach (array_slice(array_values(array_filter((array) ($in['prizes'] ?? []), 'is_array')), 0, self::MAX_PRIZES) as $i => $p) {
            $label = t('mystery.prize_n', ['n' => $i + 1]);
            $reward = BattlePass::reward($p, $bad, $label, 1);
            if ($reward === null) {
                continue;
            }
            $weight = (int) ($p['weight'] ?? 0);
            if ($weight < 1 || $weight > 1_000_000) {
                $bad[] = $label . ': ' . t('mystery.weight');
                continue;
            }
            $prizes[] = $reward + ['weight' => $weight];
        }
        if ($mode === 'list' && $prizes === []) {
            $bad[] = t('mystery.need_prizes');
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['mode' => $mode, 'exclude' => $exclude, 'weights' => $weights, 'prizes' => $prizes], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
        return [];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/mystery.json';
    }
}
