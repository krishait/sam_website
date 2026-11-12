<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Config;

/**
 * Bonus cases (Admin → Бонусні кейси): G-Coins of the daily / weekly / premium case for players without and with an
 * active premium, and «best of two rolls». The case counters themselves are refilled outside this site (as before).
 * Saved in storage/data/cases.json; before the first save the values are config.php 'cases.rewards' (or the old
 * site's numbers), so nothing changes until the admin edits them.
 */
final class CaseSettings
{
    public const TYPES = ['daily', 'weekly', 'premium'];
    /** [min, max] for normal players, then for premium (the old site's numbers). */
    public const DEFAULT_REWARDS = [
        'daily' => [[20, 40], [40, 80]],
        'weekly' => [[200, 250], [400, 450]],
        'premium' => [[400, 450], [600, 650]],
    ];

    private static ?array $cache = null;

    /** @return array{rewards: array<string, array{0: array{0: int, 1: int}, 1: array{0: int, 1: int}}>, best_of_two: bool} */
    public static function all(): array
    {
        if (self::$cache === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $rewards = [];
            foreach (self::TYPES as $type) {
                $r = $s['rewards'][$type] ?? Config::get('cases.rewards.' . $type, self::DEFAULT_REWARDS[$type]);
                $rewards[$type] = self::valid($r) ? [array_map('intval', $r[0]), array_map('intval', $r[1])] : self::DEFAULT_REWARDS[$type];
            }
            self::$cache = ['rewards' => $rewards, 'best_of_two' => (bool) ($s['best_of_two'] ?? true)];
        }
        return self::$cache;
    }

    /** [min, max] of a case for a player with (true) or without premium. @return array{0: int, 1: int} */
    public static function range(string $type, bool $premium): array
    {
        return self::all()['rewards'][$type][$premium ? 1 : 0];
    }

    /** @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $rewards = [];
        foreach (self::TYPES as $type) {
            $r = [];
            foreach ([0, 1] as $p) {
                $min = (int) ($in['rewards'][$type][$p][0] ?? -1);
                $max = (int) ($in['rewards'][$type][$p][1] ?? -1);
                if ($min < 0 || $max < $min || $max > 1_000_000) {
                    $bad[] = t('cases.' . $type) . ($p ? ' (' . t('cabinet.premium') . ')' : '');
                }
                $r[$p] = [$min, $max];
            }
            $rewards[$type] = $r;
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['rewards' => $rewards, 'best_of_two' => !empty($in['best_of_two'])], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$cache = null;
        return [];
    }

    private static function valid(mixed $r): bool
    {
        return is_array($r) && isset($r[0][0], $r[0][1], $r[1][0], $r[1][1]) && (int) $r[0][0] <= (int) $r[0][1] && (int) $r[1][0] <= (int) $r[1][1];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/cases.json';
    }
}
