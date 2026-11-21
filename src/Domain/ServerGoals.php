<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\CharacterRepo;

/**
 * Server goals (Admin → Ціль сервера, cabinet card): weekly goals the whole server reaches together in an ISO week (site
 * time zone), from the character snapshots (Snapshots) of every character of the server:
 *   power    - power growth added up            levels   - levels gained, added up
 *   active   - characters in the game this week  playtime - hours played, added up
 * When the server reaches a goal, every account with a character on that server that was in the game this week (it
 * took part) takes the goal's rewards (like the VIP gifts) once per server and week. Progress is cached for 10 minutes
 * (storage/data/server_goals/c<cluster>-<week>.json), so the cabinet stays fast. Settings: storage/data/server_goals.json;
 * claims: server_goal_claims (sql_rewards_v2.sql).
 */
final class ServerGoals
{
    public const TYPES = ['power', 'levels', 'active', 'playtime'];
    public const MAX_GOALS = 6;
    public const MAX_REWARDS = 2;
    private const CACHE = 600;

    private static ?array $settings = null;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Snapshots::ready() && Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'server_goal_claims'"
        ) !== null;
    }

    /** @return array{on: bool, goals: list<array{id: string, on: bool, type: string, target: int, rewards: list<array>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $goals = [];
            foreach ((array) ($s['goals'] ?? []) as $g) {
                if (is_array($g) && in_array($g['type'] ?? '', self::TYPES, true) && preg_match('/^[a-z0-9]{1,16}$/', (string) ($g['id'] ?? ''))) {
                    $goals[] = ['id' => (string) $g['id'], 'on' => (bool) ($g['on'] ?? false), 'type' => (string) $g['type'],
                        'target' => max(1, (int) ($g['target'] ?? 1)), 'rewards' => array_values(array_filter((array) ($g['rewards'] ?? []), 'is_array'))];
                }
            }
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'goals' => $goals];
        }
        return self::$settings;
    }

    /** Goals players see. @return list<array> */
    public static function active(): array
    {
        return array_values(array_filter(self::settings()['goals'], static fn ($g) => $g['on'] && $g['rewards'] !== []));
    }

    public static function enabled(): bool
    {
        return self::settings()['on'] && self::active() !== [] && self::ready();
    }

    /** Admin form. Rows without a type are dropped. @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $goals = [];
        $ids = [];
        foreach (array_values(array_filter((array) ($in['goals'] ?? []), 'is_array')) as $i => $g) {
            $type = (string) ($g['type'] ?? '');
            if ($type === '' || $type === 'none') {
                continue;
            }
            $label = t('sgoal.goal_n', ['n' => $i + 1]);
            $target = (int) ($g['target'] ?? 0);
            if (!in_array($type, self::TYPES, true) || $target < 1 || $target > 2_000_000_000) {
                $bad[] = $label;
                continue;
            }
            $rewards = [];
            foreach (array_slice(array_values(array_filter((array) ($g['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                $reward = BattlePass::reward($r, $bad, $label, 1);
                if ($reward !== null) {
                    $rewards[] = $reward;
                }
            }
            $id = preg_match('/^[a-z0-9]{1,16}$/', (string) ($g['id'] ?? '')) && !isset($ids[$g['id']]) ? (string) $g['id'] : bin2hex(random_bytes(4));
            $ids[$id] = true;
            $goals[] = ['id' => $id, 'on' => !empty($g['on']), 'type' => $type, 'target' => $target, 'rewards' => $rewards];
        }
        if (count($goals) > self::MAX_GOALS) {
            $bad[] = t('quest.err_many', ['n' => self::MAX_GOALS]);
        }
        if ($bad) {
            return $bad;
        }
        self::write(self::file(), ['on' => !empty($in['on']), 'goals' => $goals]);
        self::$settings = null;
        return [];
    }

    /** The server's numbers this week: power, levels, active, playtime (hours), players (characters counted). */
    public static function stats(int $cluster): array
    {
        static $mem = [];
        $week = Snapshots::weekKey();
        if (isset($mem["$cluster|$week"])) {
            return $mem["$cluster|$week"];
        }
        $file = BASE_PATH . '/storage/data/server_goals/c' . $cluster . '-' . $week . '.json';
        $c = json_decode((string) @file_get_contents($file), true);
        if (is_array($c) && (int) ($c['at'] ?? 0) > time() - self::CACHE) {
            return $mem["$cluster|$week"] = $c;
        }
        $start = Snapshots::start('week', $week);
        $s = ['at' => time(), 'power' => 0, 'levels' => 0, 'active' => 0, 'playtime' => 0, 'players' => 0];
        $seconds = 0;
        foreach (Snapshots::forCluster($cluster, 'week', $week) as $p) {
            $s['power'] += Snapshots::gain($p, 'power');
            $s['levels'] += Snapshots::gain($p, 'level');
            $s['active'] += (int) $p['end']['last_login'] >= $start ? 1 : 0;
            $seconds += Snapshots::gain($p, 'playtime');
            $s['players']++;
        }
        $s['playtime'] = intdiv($seconds, 3600);
        try {
            self::write($file, $s);
            foreach (glob(dirname($file) . '/c*-*.json') ?: [] as $old) { // older weeks
                if (!str_ends_with($old, '-' . $week . '.json')) {
                    @unlink($old);
                }
            }
        } catch (RuntimeException) {
            // no cache then; the numbers are still right
        }
        return $mem["$cluster|$week"] = $s;
    }

    /** Goals of a server with progress and done. @return list<array> */
    public static function progress(int $cluster): array
    {
        $s = self::stats($cluster);
        return array_map(static fn ($g) => $g + ['progress' => (int) $s[$g['type']], 'done' => (int) $s[$g['type']] >= $g['target']], self::active());
    }

    /**
     * The account's servers with their goals, whether it took part this week (a character in the game) and what it took.
     * @return list<array{server: int, goals: list<array>, joined: bool}>
     */
    public static function overview(array $user): array
    {
        if (!self::enabled()) {
            return [];
        }
        $start = Snapshots::start('week', Snapshots::weekKey());
        $servers = [];
        foreach (CharacterRepo::forAccount((string) $user['userId']) as $c) {
            $servers[(int) $c['ServerClusterId']] ??= false;
        }
        foreach (Snapshots::forAccount((string) $user['userId'], 'week', Snapshots::weekKey()) as $p) {
            if ((int) $p['end']['last_login'] >= $start && isset($servers[(int) $p['cluster']])) {
                $servers[(int) $p['cluster']] = true;
            }
        }
        $claimed = [];
        foreach (Db::get()->all('SELECT server_id, goal_id, claimed_at FROM server_goal_claims WHERE user_id = ? AND week = ?', [(int) $user['id'], Snapshots::weekKey()]) as $r) {
            $claimed[$r['server_id'] . ':' . $r['goal_id']] = (string) $r['claimed_at'];
        }
        $out = [];
        ksort($servers);
        foreach ($servers as $server => $joined) {
            $goals = array_map(static fn ($g) => $g + ['claimed' => $claimed[$server . ':' . $g['id']] ?? null], self::progress($server));
            $out[] = ['server' => $server, 'goals' => $goals, 'joined' => $joined];
        }
        return $out;
    }

    public static function claimableCount(array $user): int
    {
        $n = 0;
        foreach (self::overview($user) as $s) {
            foreach ($s['joined'] ? $s['goals'] : [] as $g) {
                $n += $g['done'] && $g['claimed'] === null ? 1 : 0;
            }
        }
        return $n;
    }

    /** Throws GuildRewardException: off, row, wait (did not play this week), not_done, claimed. */
    public static function claim(array $user, int $server, string $goalId): array
    {
        if (!self::enabled()) {
            throw new GuildRewardException('off');
        }
        $entry = null;
        foreach (self::overview($user) as $s) {
            $entry = $s['server'] === $server ? $s : $entry;
        }
        $goal = null;
        foreach ($entry['goals'] ?? [] as $g) {
            $goal = $g['id'] === $goalId ? $g : $goal;
        }
        if ($goal === null) {
            throw new GuildRewardException('row');
        }
        if (!$entry['joined']) {
            throw new GuildRewardException('wait');
        }
        if (!$goal['done']) {
            throw new GuildRewardException('not_done');
        }
        $userId = (int) $user['id'];
        Db::get()->transaction(static function (Db $db) use ($userId, $server, $goal): void {
            try {
                $db->exec('INSERT INTO server_goal_claims (user_id, server_id, week, goal_id) VALUES (?, ?, ?, ?)', [$userId, $server, Snapshots::weekKey(), $goal['id']]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new GuildRewardException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $goal['rewards']);
        });
        return $goal;
    }

    private static function write(string $file, array $data): void
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . $file);
        }
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/server_goals.json';
    }
}
