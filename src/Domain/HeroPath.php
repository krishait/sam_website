<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;

/**
 * «Шлях героя» (Admin → Шлях героя): one-time rewards for every character that reaches a level (default steps
 * 10/20/40/60/80/100), on every server. Given at once when the game reports the level (hestia → GameEvents →
 * GameProgress), to the account that owns the character; items go by mail to that very character (send queue), or wait
 * in «Не доставлені» when it can not be reached. Only levels reached live after the feature was switched on count
 * (enabled_at): nothing for levels a character had before, and nothing from the hourly import alone.
 * Settings: storage/data/hero_path.json; claims: hero_path_claims (sql_game_rewards.sql, one row per character and level).
 */
final class HeroPath
{
    public const MAX_STEPS = 10;
    public const MAX_REWARDS = 2;
    public const DEFAULT_LEVELS = [10, 20, 40, 60, 80, 100];

    private static ?array $settings = null;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'hero_path_claims'"
        ) !== null;
    }

    /** @return array{on: bool, enabled_at: int, steps: list<array{level: int, rewards: list<array>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $steps = array_values(array_filter((array) ($s['steps'] ?? []), static fn ($x) => is_array($x) && (int) ($x['level'] ?? 0) > 0 && !empty($x['rewards'])));
            usort($steps, static fn ($a, $b) => (int) $a['level'] <=> (int) $b['level']);
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'enabled_at' => (int) ($s['enabled_at'] ?? 0), 'steps' => $steps];
        }
        return self::$settings;
    }

    public static function enabled(): bool
    {
        return self::settings()['on'] && self::settings()['steps'] !== [] && self::ready();
    }

    /**
     * A character went from $from to $to at $t (game time): the steps in between, each once per character, to the site
     * account $userId. @return list<int> levels given
     */
    public static function reached(int $userId, int $cluster, string $characterId, int $from, int $to, int $t): array
    {
        $s = self::settings();
        if (!self::enabled() || $to <= $from || $t < $s['enabled_at']) {
            return [];
        }
        $given = [];
        $ref = $cluster . ':' . $characterId;
        foreach ($s['steps'] as $step) {
            $level = (int) $step['level'];
            if ($level <= $from || $level > $to) {
                continue;
            }
            $ok = Db::get()->transaction(static function (Db $db) use ($userId, $cluster, $characterId, $level, $step, $ref): bool {
                try {
                    $db->exec('INSERT INTO hero_path_claims (cluster_id, character_id, level, user_id) VALUES (?, ?, ?, ?)', [$cluster, $characterId, $level, $userId]);
                } catch (\mysqli_sql_exception $e) {
                    if ($e->getCode() === 1062) {
                        return false; // that character already had this step
                    }
                    throw $e;
                }
                VipRewards::grant($db, $userId, $step['rewards'], 'free', 'HeroPath:' . $level, $ref);
                return true;
            });
            if ($ok) {
                $given[] = $level;
                Notifications::notify($userId, 'gift', 'hero.notify', ['n' => $level, 'reward' => self::label($step['rewards'])], '/cabinet/characters');
            }
        }
        return $given;
    }

    /** The account's steps per character for the cabinet: [ref => [level => claimed_at]]. */
    public static function claims(int $userId): array
    {
        if (!self::ready()) {
            return [];
        }
        $out = [];
        foreach (Db::get()->all('SELECT cluster_id, character_id, level, claimed_at FROM hero_path_claims WHERE user_id = ?', [$userId]) as $r) {
            $out[$r['cluster_id'] . ':' . $r['character_id']][(int) $r['level']] = (string) $r['claimed_at'];
        }
        return $out;
    }

    /** Admin: how many steps were given, per level. @return array<int, int> */
    public static function given(): array
    {
        if (!self::ready()) {
            return [];
        }
        return array_map('intval', array_column(Db::get()->all('SELECT level, COUNT(*) AS n FROM hero_path_claims GROUP BY level'), 'n', 'level'));
    }

    public static function label(array $rewards): string
    {
        return implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $rewards));
    }

    /** Admin form. @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $steps = [];
        foreach (array_slice(array_values(array_filter((array) ($in['steps'] ?? []), 'is_array')), 0, self::MAX_STEPS) as $i => $s) {
            $label = t('hero.step_n', ['n' => $i + 1]);
            $rewards = [];
            foreach (array_slice(array_values(array_filter((array) ($s['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                $reward = BattlePass::reward($r, $bad, $label, 1);
                if ($reward !== null) {
                    $rewards[] = $reward;
                }
            }
            if ($rewards === []) {
                continue;
            }
            $level = (int) ($s['level'] ?? 0);
            if ($level < 2 || $level > 1000) {
                $bad[] = $label . ': ' . t('hero.level');
                continue;
            }
            $steps[] = ['level' => $level, 'rewards' => $rewards];
        }
        if (count(array_unique(array_column($steps, 'level'))) !== count($steps)) {
            $bad[] = t('hero.err_same');
        }
        if ($bad) {
            return $bad;
        }
        usort($steps, static fn ($a, $b) => $a['level'] <=> $b['level']);
        $on = !empty($in['on']);
        $was = self::settings();
        // Switched on now: only levels reached from now on count (no rewards for what characters already have).
        $enabledAt = $on ? ($was['on'] && $was['enabled_at'] > 0 ? $was['enabled_at'] : time()) : 0;
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['on' => $on, 'enabled_at' => $enabledAt, 'steps' => $steps], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/hero_path.json';
    }
}
