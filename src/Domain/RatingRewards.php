<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Repo\CharacterRepo;

/**
 * Weekly rating rewards (Admin → Нагороди за рейтинг, cabinet → Нагороди за рейтинг): for each rating board the admin
 * turns on (power, level, flowers, mounts, equipment, guilds) rewards by place tiers ("places 1", "2–3", "4–10"…, up to
 * place 100). When a week is over the standings of every server are frozen once (the first role import of the new week,
 * or the first visit of the cabinet page, from the last game data) into storage/data/rating_results/<week>.json together
 * with the tiers of that moment, so changing the rewards later does not change a finished week.
 *
 * Characters: the account of a placed character takes the reward (one per board and server, its best place).
 * Guilds: every account with a character among the guild's members at the freeze takes its guild's reward (members
 * that joined fewer days ago than the guild bonuses' «days in guild» do not count). Rewards like the VIP gifts
 * (G-Coins, B-Coins, premium, items into the site inventory). They can be taken during the following week.
 * Table rating_reward_claims (sql_rewards_v2.sql): the primary key stops double claims.
 */
final class RatingRewards
{
    /** Boards: the rating page's sorts. */
    public const BOARDS = ['power', 'level', 'flowers', 'mounts', 'equip', 'guilds'];
    public const MAX_TIERS = 5;
    public const MAX_REWARDS = 2;
    public const MAX_PLACE = 100;

    private const CHAR_SORTS = ['power' => 'CAST(HostPlayerFightPower AS UNSIGNED)', 'level' => 'CAST(HostPlayerLevel AS UNSIGNED)', 'flowers' => 'CAST(HostPlayerFlowers AS UNSIGNED)'];

    private static ?array $settings = null;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rating_reward_claims'"
        ) !== null;
    }

    /** @return array{on: bool, since: string, boards: array<string, array{on: bool, tiers: list<array{to: int, rewards: list<array>}>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $boards = [];
            foreach (self::BOARDS as $k) {
                $b = (array) ($s['boards'][$k] ?? []);
                $boards[$k] = ['on' => (bool) ($b['on'] ?? false), 'tiers' => array_values(array_filter((array) ($b['tiers'] ?? []), 'is_array'))];
            }
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'since' => (string) ($s['since'] ?? ''), 'boards' => $boards];
        }
        return self::$settings;
    }

    public static function enabled(): bool
    {
        $s = self::settings();
        return $s['on'] && self::ready() && array_filter($s['boards'], static fn ($b) => $b['on'] && $b['tiers']) !== [];
    }

    /** Admin form → rating_rewards.json. @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $boards = [];
        foreach (self::BOARDS as $k) {
            $b = (array) ($in['boards'][$k] ?? []);
            $tiers = [];
            foreach (array_slice(array_values(array_filter((array) ($b['tiers'] ?? []), 'is_array')), 0, self::MAX_TIERS) as $i => $tier) {
                $label = self::boardName($k) . ' · ' . t('rrew.tier_n', ['n' => $i + 1]);
                $rewards = [];
                foreach (array_slice(array_values(array_filter((array) ($tier['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                    $reward = BattlePass::reward($r, $bad, $label, 1);
                    if ($reward !== null) {
                        $rewards[] = $reward;
                    }
                }
                $to = trim((string) ($tier['to'] ?? ''));
                if ($rewards === []) {
                    continue; // an empty row
                }
                if (!ctype_digit($to) || (int) $to < 1 || (int) $to > self::MAX_PLACE) {
                    $bad[] = $label . ': ' . t('rrew.to');
                    continue;
                }
                $tiers[] = ['to' => (int) $to, 'rewards' => $rewards];
            }
            usort($tiers, static fn ($a, $b) => $a['to'] <=> $b['to']);
            if (count(array_unique(array_column($tiers, 'to'))) !== count($tiers)) {
                $bad[] = self::boardName($k) . ': ' . t('rrew.err_same_to');
            }
            $boards[$k] = ['on' => !empty($b['on']), 'tiers' => $tiers];
        }
        if ($bad) {
            return $bad;
        }
        $on = !empty($in['on']);
        $old = self::settings();
        // A week counts from the week the rewards were turned on: the week before that is never frozen with them.
        $since = $on ? ($old['on'] && $old['since'] !== '' ? $old['since'] : Snapshots::weekKey()) : '';
        self::write(self::file(), ['on' => $on, 'since' => $since, 'boards' => $boards]);
        self::$settings = null;
        return [];
    }

    public static function boardName(string $board): string
    {
        return t('rating.by_' . $board);
    }

    /** The tier of a place: its rewards and its range "4–10", or null. @return array{from: int, to: int, rewards: list<array>}|null */
    public static function tierFor(array $tiers, int $place): ?array
    {
        $from = 1;
        foreach ($tiers as $t) {
            if ($place <= $t['to']) {
                return ['from' => $from, 'to' => $t['to'], 'rewards' => $t['rewards']];
            }
            $from = $t['to'] + 1;
        }
        return null;
    }

    /** Tiers with their ranges, for the pages. @return list<array{from: int, to: int, rewards: list<array>}> */
    public static function ranges(array $tiers): array
    {
        $out = [];
        $from = 1;
        foreach ($tiers as $t) {
            $out[] = ['from' => $from, 'to' => $t['to'], 'rewards' => $t['rewards']];
            $from = $t['to'] + 1;
        }
        return $out;
    }

    /** The week whose rewards can be taken now (the last finished one). */
    public static function lastWeek(): string
    {
        return Snapshots::weekKey(time() - 7 * 86400);
    }

    /**
     * Freezes the last finished week once, when the rewards were on for it (role import of the new week, cabinet page).
     * Half an hour after Monday 00:00, so the first export of the new week is not counted for the old one.
     */
    public static function freezeDue(): void
    {
        $s = self::settings();
        $week = self::lastWeek();
        if (!self::enabled() || $s['since'] === '' || strcmp($week, $s['since']) < 0 || is_file(self::resultsFile($week))
            || Snapshots::end('week', $week) > time() - 1800) {
            return;
        }
        $dir = dirname(self::resultsFile($week));
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $lock = @fopen(self::resultsFile($week) . '.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return; // another request is freezing it
        }
        try {
            if (!is_file(self::resultsFile($week))) {
                self::write(self::resultsFile($week), self::build($week));
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
            @unlink(self::resultsFile($week) . '.lock');
        }
    }

    /** The standings of every server for the boards that are on, with their tiers. */
    public static function build(string $week): array
    {
        $out = ['week' => $week, 'at' => time(), 'servers' => []];
        foreach (self::settings()['boards'] as $board => $b) {
            if (!$b['on'] || $b['tiers'] === []) {
                continue;
            }
            $limit = max(array_column($b['tiers'], 'to'));
            foreach (array_map('intval', array_keys((array) Config::get('servers', []))) as $cluster) {
                $rows = self::standings($cluster, $board, $limit);
                if ($rows !== []) {
                    $out['servers'][$cluster][$board] = ['tiers' => $b['tiers'], 'rows' => $rows];
                }
            }
        }
        return $out;
    }

    /** One board of one server: place, ref (character / guild id), name, acc (account) or members (guild). @return list<array> */
    public static function standings(int $cluster, string $board, int $limit): array
    {
        $rows = [];
        if (isset(self::CHAR_SORTS[$board])) {
            foreach (Db::get()->all(
                'SELECT AccountID, CharacterId, HostPlayerName, CharacterName FROM characters WHERE ServerClusterId = ?
                  ORDER BY ' . self::CHAR_SORTS[$board] . ' DESC, CAST(HostPlayerFightPower AS UNSIGNED) DESC LIMIT ' . (int) $limit,
                [(string) $cluster]
            ) as $i => $c) {
                $rows[] = ['place' => $i + 1, 'ref' => (string) $c['CharacterId'], 'name' => char_name($c), 'acc' => (string) $c['AccountID']];
            }
        } elseif ($board === 'guilds') {
            foreach (Guilds::top($cluster, $limit) as $i => $g) {
                $members = [];
                foreach ((array) ($g['members'] ?? []) as $roleId => $m) {
                    if (GuildRewards::qualifies((array) $m) === true) {
                        $members[] = (string) $roleId;
                    }
                }
                $rows[] = ['place' => $i + 1, 'ref' => (string) $g['id'], 'name' => Guilds::label($g), 'members' => $members];
            }
        } elseif (in_array($board, GameRankings::BOARDS, true)) {
            $top = GameRankings::top($cluster, $board, $limit);
            $chars = [];
            if ($top !== []) {
                foreach (Db::get()->all('SELECT AccountID, CharacterId, HostPlayerName, CharacterName FROM characters WHERE ServerClusterId = ? AND CharacterId IN ('
                    . implode(',', array_fill(0, count($top), '?')) . ')', [(string) $cluster, ...array_column($top, 'id')]) as $c) {
                    $chars[(string) $c['CharacterId']] = $c;
                }
            }
            foreach ($top as $i => $t) {
                $c = $chars[$t['id']] ?? null;
                $rows[] = ['place' => $i + 1, 'ref' => (string) $t['id'], 'name' => $c ? char_name($c) : '#' . $t['id'], 'acc' => (string) ($c['AccountID'] ?? '')];
            }
        }
        return $rows;
    }

    /** The frozen results of a week, or null. */
    public static function results(string $week): ?array
    {
        $d = json_decode((string) @file_get_contents(self::resultsFile($week)), true);
        return is_array($d) ? $d : null;
    }

    /**
     * What the account won last week: per server and board its best place with the tier's rewards.
     * @return list<array{server: int, board: string, place: int, name: string, rewards: list<array>, claimed: ?string}>
     */
    public static function won(array $user): array
    {
        if (!self::ready()) {
            return [];
        }
        $week = self::lastWeek();
        $res = self::results($week);
        if ($res === null) {
            return [];
        }
        $account = (string) $user['userId'];
        $mine = [];
        foreach (CharacterRepo::forAccount($account) as $c) {
            $mine[(int) $c['ServerClusterId']][(string) $c['CharacterId']] = true;
        }
        $claimed = [];
        foreach (Db::get()->all('SELECT server_id, board, claimed_at FROM rating_reward_claims WHERE user_id = ? AND week = ?', [(int) $user['id'], $week]) as $r) {
            $claimed[$r['server_id'] . ':' . $r['board']] = (string) $r['claimed_at'];
        }
        $out = [];
        foreach ((array) $res['servers'] as $cluster => $boards) {
            foreach ((array) $boards as $board => $b) {
                foreach ((array) $b['rows'] as $row) {
                    $hit = isset($row['members'])
                        ? array_intersect($row['members'], array_keys($mine[(int) $cluster] ?? [])) !== []
                        : $account !== '' && $row['acc'] === $account;
                    $tier = $hit ? self::tierFor((array) $b['tiers'], (int) $row['place']) : null;
                    if ($tier !== null) { // rows are in place order: the first hit is the best place
                        $out[] = ['server' => (int) $cluster, 'board' => (string) $board, 'place' => (int) $row['place'], 'name' => (string) $row['name'],
                            'ref' => (string) $row['ref'], 'rewards' => $tier['rewards'], 'claimed' => $claimed[$cluster . ':' . $board] ?? null];
                        break;
                    }
                }
            }
        }
        return $out;
    }

    public static function claimableCount(array $user): int
    {
        try {
            self::freezeDue();
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
        }
        return count(array_filter(self::won($user), static fn ($w) => $w['claimed'] === null));
    }

    /**
     * Takes last week's reward of one board on one server. Throws GuildRewardException: off, row (nothing won), claimed.
     * @return array{rewards: list<array>, place: int, board: string}
     */
    public static function claim(array $user, int $server, string $board): array
    {
        if (!self::ready()) {
            throw new GuildRewardException('off');
        }
        $won = null;
        foreach (self::won($user) as $w) {
            if ($w['server'] === $server && $w['board'] === $board) {
                $won = $w;
            }
        }
        if ($won === null) {
            throw new GuildRewardException('row');
        }
        $userId = (int) $user['id'];
        Db::get()->transaction(static function (Db $db) use ($userId, $server, $board, $won): void {
            try {
                $db->exec('INSERT INTO rating_reward_claims (user_id, server_id, board, week, place, ref) VALUES (?, ?, ?, ?, ?, ?)',
                    [$userId, $server, $board, self::lastWeek(), $won['place'], $won['ref']]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new GuildRewardException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $won['rewards']);
        });
        return ['rewards' => $won['rewards'], 'place' => $won['place'], 'board' => $board];
    }

    /** Admin: last week's frozen winners with whether they took the reward. @return list<array> */
    public static function lastResults(): array
    {
        $week = self::lastWeek();
        $res = self::results($week);
        if ($res === null) {
            return [];
        }
        $claims = self::ready() ? Db::get()->all('SELECT server_id, board, COUNT(*) AS n FROM rating_reward_claims WHERE week = ? GROUP BY server_id, board', [$week]) : [];
        $n = [];
        foreach ($claims as $c) {
            $n[$c['server_id'] . ':' . $c['board']] = (int) $c['n'];
        }
        $out = [];
        foreach ((array) $res['servers'] as $cluster => $boards) {
            foreach ((array) $boards as $board => $b) {
                $winners = array_values(array_filter((array) $b['rows'], static fn ($r) => self::tierFor((array) $b['tiers'], (int) $r['place']) !== null));
                $out[] = ['server' => (int) $cluster, 'board' => (string) $board, 'winners' => $winners, 'claims' => $n[$cluster . ':' . $board] ?? 0];
            }
        }
        return $out;
    }

    private static function resultsFile(string $week): string
    {
        return BASE_PATH . '/storage/data/rating_results/' . preg_replace('/[^0-9W-]/', '', $week) . '.json';
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/rating_rewards.json';
    }

    private static function write(string $file, array $data): void
    {
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false || !@rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException('Cannot write ' . $file);
        }
    }
}
