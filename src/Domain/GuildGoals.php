<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\CharacterRepo;

/**
 * Weekly guild goals (cabinet → Guild bonuses, guild pages, Admin → Guild bonuses): the same goals for every guild, each
 * a type and a target the whole guild reaches together in an ISO week (site time zone), from the character snapshots (Snapshots):
 * the guild = the characters whose newest snapshot has its league id.
 *   power      - the members' power growth added up        power_pct - that growth in % of their power at the week's start
 *   levels     - levels gained, added up                    active    - members in the game this week
 *   treasury   - gifts to the guild treasury this week
 * When the guild reaches a goal, every member account whose character is in the guild for at least min_days claims the
 * goal's rewards (like the VIP gifts) once per server and week - in whatever guild (guild_goal_claims, sql_guild_goals.sql).
 * Settings: storage/data/guild_goals.json.
 */
final class GuildGoals
{
    public const TYPES = ['power', 'power_pct', 'levels', 'active', 'treasury'];
    public const MAX_GOALS = 10;
    public const MAX_REWARDS = 2;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Snapshots::ready() && Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'guild_goal_claims'"
        ) !== null;
    }

    public static function enabled(): bool
    {
        return self::ready() && self::settings()['on'] && self::active() !== [];
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{on: bool, min_days: int, goals: list<array{id: string, on: bool, type: string, target: int, rewards: list<array>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $goals = [];
            foreach ((array) ($s['goals'] ?? self::defaults()) as $g) {
                if (is_array($g) && in_array($g['type'] ?? '', self::TYPES, true) && preg_match('/^[a-z0-9]{1,16}$/', (string) ($g['id'] ?? ''))) {
                    $goals[] = ['id' => (string) $g['id'], 'on' => (bool) ($g['on'] ?? false), 'type' => (string) $g['type'],
                        'target' => max(1, (int) ($g['target'] ?? 1)), 'rewards' => array_values(array_filter((array) ($g['rewards'] ?? []), 'is_array'))];
                }
            }
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'min_days' => max(0, (int) ($s['min_days'] ?? 3)), 'goals' => $goals];
        }
        return self::$settings;
    }

    /** Admin form → guild_goals.json. Rows without a type are dropped. @return list<string> bad fields */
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
            $label = t('ggoal.goal') . ' ' . ($i + 1);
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
        $minDays = (int) ($in['min_days'] ?? 3);
        if ($minDays < 0 || $minDays > 365) {
            $bad[] = t('gbonus.min_days');
        }
        if (count($goals) > self::MAX_GOALS) {
            $bad[] = t('quest.err_many', ['n' => self::MAX_GOALS]);
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        $data = ['on' => !empty($in['on']), 'min_days' => $minDays, 'goals' => $goals];
        if (@file_put_contents(self::file(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /** Goals players see: on and with a reward. @return list<array> */
    public static function active(): array
    {
        return array_values(array_filter(self::settings()['goals'], static fn ($g) => $g['on'] && $g['rewards'] !== []));
    }

    /**
     * A guild's progress this week per goal. @return list<array> each goal + progress (int), done (bool), and the guild's
     * members counted (members)
     */
    public static function progress(int $cluster, string $leagueId): array
    {
        $week = Snapshots::weekKey();
        $stats = self::stats($cluster, $week)[$leagueId] ?? ['power' => 0, 'base' => 0, 'levels' => 0, 'active' => 0, 'members' => 0];
        $treasury = null;
        $out = [];
        foreach (self::active() as $g) {
            $value = match ($g['type']) {
                'power' => $stats['power'],
                'power_pct' => $stats['base'] > 0 ? intdiv($stats['power'] * 100, $stats['base']) : 0,
                'levels' => $stats['levels'],
                'active' => $stats['active'],
                'treasury' => $treasury ??= self::treasuryGifts($cluster, $leagueId, $week),
            };
            $out[] = $g + ['progress' => $value, 'done' => $value >= $g['target'], 'members' => $stats['members']];
        }
        return $out;
    }

    /**
     * The guilds of the account's characters with their goals: progress, claimed, and the character that claims (in the
     * guild for min_days) or the days it still needs. @return list<array{key: string, server: int, guild: array, goals: list<array>, char: ?array, wait: int}>
     */
    public static function overview(array $user): array
    {
        if (!self::enabled()) {
            return [];
        }
        $claimed = self::claimed((int) $user['id']);
        $guilds = [];
        foreach (CharacterRepo::forAccount((string) $user['userId']) as $c) {
            $server = (int) $c['ServerClusterId'];
            $m = Guilds::membership($server, (string) $c['CharacterId']);
            if ($m === null) {
                continue;
            }
            $key = $server . ':' . $m['guild']['id'];
            $guilds[$key] ??= ['key' => $key, 'server' => $server, 'guild' => $m['guild'], 'char' => null, 'wait' => PHP_INT_MAX];
            $wait = self::daysToWait($m['member']);
            if ($wait === 0) {
                $guilds[$key]['char'] ??= $c;
            }
            $guilds[$key]['wait'] = min($guilds[$key]['wait'], $wait);
        }
        foreach ($guilds as &$g) {
            $g['goals'] = array_map(static fn ($goal) => $goal + ['claimed' => $claimed[$g['server'] . ':' . $goal['id']] ?? null],
                self::progress($g['server'], (string) $g['guild']['id']));
        }
        unset($g);
        return array_values($guilds);
    }

    /** Goals the account could claim now (cabinet badge). */
    public static function claimableCount(array $user): int
    {
        $n = 0;
        foreach (self::overview($user) as $g) {
            foreach ($g['char'] ? $g['goals'] : [] as $goal) {
                $n += $goal['done'] && $goal['claimed'] === null ? 1 : 0;
            }
        }
        return $n;
    }

    /**
     * Claims a reached goal through one of the account's characters ("<server>:<id>"). Throws GuildRewardException: off,
     * row (no such goal), character, guild, wait, not_done, claimed. @return array{goal: array, rewards: list<array>}
     */
    public static function claim(array $user, string $goalId, string $character): array
    {
        if (!self::enabled()) {
            throw new GuildRewardException('off');
        }
        $char = CharacterRepo::ownedBy((string) $user['userId'], $character);
        if ($char === null) {
            throw new GuildRewardException('character');
        }
        $server = (int) $char['ServerClusterId'];
        $m = Guilds::membership($server, (string) $char['CharacterId']);
        if ($m === null) {
            throw new GuildRewardException('guild');
        }
        if (self::daysToWait($m['member']) > 0) {
            throw new GuildRewardException('wait');
        }
        $goal = null;
        foreach (self::progress($server, (string) $m['guild']['id']) as $g) {
            $goal = $g['id'] === $goalId ? $g : $goal;
        }
        if ($goal === null) {
            throw new GuildRewardException('row');
        }
        if (!$goal['done']) {
            throw new GuildRewardException('not_done');
        }
        $userId = (int) $user['id'];
        Db::get()->transaction(static function (Db $db) use ($userId, $server, $goal, $m, $char): void {
            try {
                $db->exec('INSERT INTO guild_goal_claims (user_id, server_id, week, goal_id, league_id, character_id) VALUES (?, ?, ?, ?, ?, ?)',
                    [$userId, $server, Snapshots::weekKey(), $goal['id'], (string) $m['guild']['id'], (string) $char['CharacterId']]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new GuildRewardException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $goal['rewards']);
        });
        return ['goal' => $goal, 'rewards' => $goal['rewards']];
    }

    /** Days a member still has to be in the guild (0 = may claim). */
    private static function daysToWait(array $member): int
    {
        $days = self::settings()['min_days'];
        $since = (int) ($member['j'] ?? 0);
        if ($days === 0) {
            return 0;
        }
        if ($since === 0) {
            return $days;
        }
        return max(0, (int) ceil(($since + $days * 86400 - time()) / 86400));
    }

    /** Per guild of a server this week: power growth, start power, levels gained, members in the game, members. */
    private static function stats(int $cluster, string $week): array
    {
        static $cache = [];
        if (isset($cache["$cluster|$week"])) {
            return $cache["$cluster|$week"];
        }
        $start = Snapshots::start('week', $week);
        $out = [];
        foreach (Snapshots::forCluster($cluster, 'week', $week) as $p) {
            $league = (string) $p['end']['league_id'];
            if ($league === '') {
                continue;
            }
            $s = &$out[$league];
            $s ??= ['power' => 0, 'base' => 0, 'levels' => 0, 'active' => 0, 'members' => 0];
            $s['power'] += Snapshots::gain($p, 'power');
            $s['base'] += (int) $p['base']['power'];
            $s['levels'] += Snapshots::gain($p, 'level');
            $s['active'] += (int) $p['end']['last_login'] >= $start ? 1 : 0;
            $s['members']++;
            unset($s);
        }
        return $cache["$cluster|$week"] = $out;
    }

    private static function treasuryGifts(int $cluster, string $leagueId, string $week): int
    {
        return GuildTreasury::ready() ? (int) Db::get()->value(
            "SELECT COUNT(*) FROM guild_treasury_log WHERE server_id = ? AND league_id = ? AND action = 'donate' AND created_at >= ?",
            [$cluster, $leagueId, date('Y-m-d H:i:s', Snapshots::start('week', $week))]
        ) : 0;
    }

    /** @return array<string, string> "<server>:<goal>" => claimed_at, this week */
    private static function claimed(int $userId): array
    {
        $out = [];
        foreach (Db::get()->all('SELECT server_id, goal_id, claimed_at FROM guild_goal_claims WHERE user_id = ? AND week = ?', [$userId, Snapshots::weekKey()]) as $r) {
            $out[$r['server_id'] . ':' . $r['goal_id']] = (string) $r['claimed_at'];
        }
        return $out;
    }

    private static function defaults(): array
    {
        return [
            ['id' => 'gactive', 'type' => 'active', 'target' => 10],
            ['id' => 'gpower', 'type' => 'power_pct', 'target' => 3],
            ['id' => 'glevels', 'type' => 'levels', 'target' => 20],
        ];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/guild_goals.json';
    }
}
