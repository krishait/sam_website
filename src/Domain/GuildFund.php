<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\CharacterRepo;

/**
 * Guild fund (cabinet → Guild bonuses → «Фонд гільдії»): every period a guild that holds guild war territories has a
 * pool of coins — the sum of the amounts the admin set for its territories (Admin → Бонуси гільдій → Фонд гільдії) —
 * split equally between all its members: share = pool / members (as of the last game export). An account takes its
 * part once per period per server: the share times its characters in that guild that qualify (same days in the guild
 * and level as the guild bonuses), so with every member taking it the guild gets the whole pool and never more.
 * Coins: G-Coins, or B-Coins of the guild's server. Settings: storage/data/guild_fund.json. Claims share the table and
 * the period of the guild bonuses (guild_reward_claims, row_key 'fund'): no new SQL.
 *
 * «Only the first capture» (first_only): a territory gives its amount to a guild only once, for the first time this
 * guild takes it on the server, and only in the period of that capture and the next one. Captures are recorded by
 * Guilds::rebuild() on every game export (storage/data/guild_captures-<server>.json: map id => guild id => the time it
 * was first seen as the owner; 0 = it held the map before the record started, which never counts). Such claims are one
 * row per territory: row_key 'fund', period 'F<map>.<capture period>' (e.g. F52.26W48).
 * «One reward per territory» (territory_once, implies first_only): once members of a guild have taken the fund of a
 * territory on a server, no other guild gets anything for that territory there any more (the guild that got it can
 * still finish taking its shares in its window). Only claims made with first captures count (the 'F…' rows).
 */
final class GuildFund
{
    public const ROW = 'fund';
    public const MAX_AMOUNT = 10_000_000;

    private static ?array $settings = null;

    /** @return array{on: bool, currency: string, first_only: bool, territory_once: bool, amounts: array<string, int>} amounts: territory map id => coins per period */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $amounts = [];
            foreach (array_keys(Guilds::TERRITORIES) as $k) {
                $amounts[(string) $k] = max(0, min(self::MAX_AMOUNT, (int) ($s['amounts'][(string) $k] ?? 0)));
            }
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'currency' => ($s['currency'] ?? '') === 'bcoins' ? 'bcoins' : 'coins',
                'first_only' => (bool) ($s['first_only'] ?? false) || (bool) ($s['territory_once'] ?? false),
                'territory_once' => (bool) ($s['territory_once'] ?? false), 'amounts' => $amounts];
        }
        return self::$settings;
    }

    /** Admin form. @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $amounts = [];
        foreach (array_keys(Guilds::TERRITORIES) as $k) {
            $raw = trim((string) ($in['amounts'][(string) $k] ?? ''));
            $n = $raw === '' ? 0 : (int) $raw;
            if (!preg_match('/^\d*$/', $raw) || $n > self::MAX_AMOUNT) {
                $bad[] = Guilds::territoryName($k);
                continue;
            }
            $amounts[(string) $k] = $n;
        }
        if ($bad) {
            return $bad;
        }
        $data = ['on' => !empty($in['on']), 'currency' => ($in['currency'] ?? '') === 'bcoins' ? 'bcoins' : 'coins',
            'first_only' => !empty($in['first_only']) || !empty($in['territory_once']), 'territory_once' => !empty($in['territory_once']),
            'amounts' => $amounts];
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($data, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    public static function enabled(): bool
    {
        return self::settings()['on'] && GuildRewards::ready() && array_sum(self::settings()['amounts']) > 0;
    }

    /** The pool of a guild for one period (its territories' amounts). */
    public static function pool(array $terrKeys): int
    {
        $a = self::settings()['amounts'];
        return array_sum(array_map(static fn ($k) => $a[(string) $k] ?? 0, $terrKeys));
    }

    /** The reward type of the coins for a server: 'coins' (G-Coins) or 'bcoins<server>'. */
    public static function rewardType(int $server): string
    {
        return self::settings()['currency'] === 'bcoins' ? 'bcoins' . $server : 'coins';
    }

    /**
     * The account's guilds with a fund, per server.
     * @return list<array{server: int, guild: array, pool: int, members: int, share: int, chars: list<array>, waiting: list<array>, amount: int, reward: array, claimed: ?string}>
     *   chars: the account's characters in the guild that qualify; amount: what it gets now (share × chars)
     */
    public static function overview(array $user): array
    {
        if (!self::enabled()) {
            return [];
        }
        $claimed = self::claimed((int) $user['id']);
        $out = [];
        foreach (CharacterRepo::forAccount((string) $user['userId']) as $c) {
            $server = (int) $c['ServerClusterId'];
            $m = Guilds::membership($server, (string) $c['CharacterId']);
            if ($m === null || $m['guild']['terr_keys'] === []) {
                continue;
            }
            $fresh = self::settings()['first_only'] ? self::freshCaptures($server, (string) $m['guild']['id'], $m['guild']['terr_keys']) : null;
            $pool = self::pool($fresh === null ? $m['guild']['terr_keys'] : array_keys($fresh));
            if ($pool <= 0) {
                continue;
            }
            $id = $server . ':' . $m['guild']['id'];
            if (!isset($out[$id])) {
                $members = max(1, (int) (Guilds::find($server, $m['guild']['id'])['count'] ?? 1));
                $out[$id] = ['server' => $server, 'guild' => $m['guild'], 'pool' => $pool, 'members' => $members, 'share' => intdiv($pool, $members),
                    'chars' => [], 'waiting' => [], 'claimed' => $claimed[$server] ?? null, 'fresh' => $fresh, 'claim_keys' => []];
            }
            $entry = $c + ['member' => $m['member']];
            $ok = GuildRewards::qualifies($m['member']);
            $ok === true ? $out[$id]['chars'][] = $entry : $out[$id]['waiting'][] = $entry + ['why' => $ok];
        }
        $taken = self::settings()['first_only'] && $out !== [] ? self::claimedCaptures((int) $user['id']) : [];
        $amounts = self::settings()['amounts'];
        foreach ($out as &$g) {
            if ($g['fresh'] !== null) { // first captures: a share for every territory not taken yet
                $g['share'] = 0;
                $g['claimed'] = null;
                $last = null;
                foreach ($g['fresh'] as $k => $ts) {
                    $key = self::captureKey((int) $k, $ts);
                    if (isset($taken[$g['server']][$key])) {
                        $last = max((string) $last, $taken[$g['server']][$key]);
                        continue;
                    }
                    $g['claim_keys'][] = $key;
                    $g['share'] += intdiv($amounts[(string) $k] ?? 0, $g['members']);
                }
                if ($g['claim_keys'] === []) {
                    $g['claimed'] = $last;
                    $g['share'] = intdiv($g['pool'], $g['members']); // what it was, for the numbers on the card
                }
            }
            $g['amount'] = $g['share'] * count($g['chars']);
            $g['until'] = self::until($g);
            $g['reward'] = ['type' => self::rewardType($g['server']), 'amount' => $g['amount']];
        }
        unset($g);
        return array_values($out);
    }

    public static function claimableCount(array $user): int
    {
        return count(array_filter(self::overview($user), static fn ($g) => $g['claimed'] === null && $g['amount'] > 0));
    }

    /**
     * Takes the account's part of a guild's fund through one of its characters ("<server>:<CharacterId>").
     * Throws GuildRewardException: off, character, guild, wait, small, claimed.
     * @return array{reward: array, guild: string, chars: int, share: int}
     */
    public static function claim(array $user, string $character): array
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
        $g = null;
        foreach (self::overview($user) as $row) {
            if ($m !== null && $row['server'] === $server && $row['guild']['id'] === $m['guild']['id']) {
                $g = $row;
            }
        }
        if ($g === null) {
            throw new GuildRewardException('guild');
        }
        if ($g['chars'] === []) {
            throw new GuildRewardException('wait');
        }
        if ($g['fresh'] !== null && $g['claim_keys'] === []) {
            throw new GuildRewardException('claimed'); // every first capture of this guild is taken already
        }
        if ($g['amount'] <= 0) {
            throw new GuildRewardException('small');
        }
        $userId = (int) $user['id'];
        $reward = $g['reward'];
        Db::get()->transaction(static function (Db $db) use ($userId, $server, $char, $g, $reward): void {
            try {
                // One row per period, or with first_only one per first capture (the key stops a second claim of it).
                foreach ($g['fresh'] === null ? [GuildRewards::period()] : $g['claim_keys'] as $period) {
                    $db->exec(
                        'INSERT INTO guild_reward_claims (user_id, server_id, row_key, period, character_id, league_id) VALUES (?, ?, ?, ?, ?, ?)',
                        [$userId, $server, self::ROW, $period, (string) $char['CharacterId'], $g['guild']['id']]
                    );
                }
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) { // this period's part is taken (double click, two tabs)
                    throw new GuildRewardException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, [$reward]);
        });
        return ['reward' => $reward, 'guild' => $g['guild']['name'], 'chars' => count($g['chars']), 'share' => $g['share']];
    }

    /** @return array<int, string> server => claimed_at, this period */
    private static function claimed(int $userId): array
    {
        $out = [];
        foreach (Db::get()->all('SELECT server_id, claimed_at FROM guild_reward_claims WHERE user_id = ? AND row_key = ? AND period = ?',
            [$userId, self::ROW, GuildRewards::period()]) as $r) {
            $out[(int) $r['server_id']] = (string) $r['claimed_at'];
        }
        return $out;
    }

    /**
     * Called by Guilds::rebuild() with the owners of a server's territories (map id => guild id, guilds of the list only).
     * The first record of a server is the baseline: today's owners and every guild that ever took a territory's guild
     * bonus there are marked as "held before" (0), so turning first_only on never pays for old captures.
     */
    public static function noteOwners(int $cluster, array $owners): void
    {
        if ($owners === []) {
            return; // no territory file, or it could not be read: nothing is known, nothing is recorded
        }
        $file = self::capturesFile($cluster);
        $baseline = !is_file($file);
        $t = $baseline ? [] : self::readCaptures($cluster);
        $changed = $baseline;
        foreach ($owners as $k => $guild) {
            if (!isset($t[(string) $k][(string) $guild])) {
                $t[(string) $k][(string) $guild] = $baseline ? 0 : time();
                $changed = true;
            }
        }
        if ($baseline && GuildRewards::ready()) {
            foreach (Db::get()->all("SELECT DISTINCT row_key, league_id FROM guild_reward_claims WHERE server_id = ? AND row_key REGEXP '^[0-9]+$'", [$cluster]) as $r) {
                $t[(string) $r['row_key']][(string) $r['league_id']] ??= 0;
            }
        }
        if (!$changed) {
            return;
        }
        $dir = dirname($file);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents($file, json_encode(['at' => time(), 'terr' => $t], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . $file);
        }
        self::$captures[$cluster] = $t;
    }

    /** @var array<int, array<string, array<string, int>>> server => map id => guild id => first seen */
    private static array $captures = [];

    private static function readCaptures(int $cluster): array
    {
        $d = json_decode((string) @file_get_contents(self::capturesFile($cluster)), true);
        return is_array($d['terr'] ?? null) ? $d['terr'] : [];
    }

    /**
     * Territories of $terrKeys this guild took for the first time in this period or the one before.
     * @return array<int, int> map id => time of the capture
     */
    private static function freshCaptures(int $server, string $guildId, array $terrKeys): array
    {
        $t = self::$captures[$server] ??= self::readCaptures($server);
        $now = new \DateTimeImmutable('now');
        $open = [GuildRewards::period($now), GuildRewards::period($now->modify(GuildRewards::settings()['period'] === 'daily' ? '-1 day' : '-7 days'))];
        $rewarded = self::settings()['territory_once'] ? self::rewardedTerritories($server) : [];
        $out = [];
        foreach ($terrKeys as $k) {
            $ts = (int) ($t[(string) $k][$guildId] ?? 0);
            if (isset($rewarded[(int) $k]) && !isset($rewarded[(int) $k][$guildId])) {
                continue; // another guild has got this territory's reward already
            }
            if ($ts > 0 && in_array(GuildRewards::period(new \DateTimeImmutable('@' . $ts)), $open, true)) {
                $out[(int) $k] = $ts;
            }
        }
        return $out;
    }

    /**
     * When the account's part of this guild's fund can no longer be taken: the end of the period, or with first
     * captures the end of the earliest open window (a capture of this period is open one more period).
     */
    private static function until(array $g): int
    {
        $reset = GuildRewards::nextReset()->getTimestamp();
        if ($g['fresh'] === null || $g['claim_keys'] === []) {
            return $reset;
        }
        $span = GuildRewards::settings()['period'] === 'daily' ? 86400 : 7 * 86400;
        $now = GuildRewards::period();
        $ends = [];
        foreach ($g['fresh'] as $k => $ts) {
            if (in_array(self::captureKey((int) $k, $ts), $g['claim_keys'], true)) {
                $ends[] = GuildRewards::period(new \DateTimeImmutable('@' . $ts)) === $now ? $reset + $span : $reset;
            }
        }
        return $ends ? min($ends) : $reset;
    }

    /** Claim period of a first capture: "F<map>.<its period without the century and dashes>", at most 10 characters. */
    private static function captureKey(int $map, int $ts): string
    {
        return 'F' . $map . '.' . str_replace('-', '', substr(GuildRewards::period(new \DateTimeImmutable('@' . $ts)), 2));
    }

    /** @var array<int, array<int, array<string, true>>> */
    private static array $rewarded = [];

    /** Territories of a server whose first-capture fund someone has taken. @return array<int, array<string, true>> map id => guild ids */
    private static function rewardedTerritories(int $server): array
    {
        if (!isset(self::$rewarded[$server])) {
            self::$rewarded[$server] = [];
            foreach (Db::get()->all("SELECT DISTINCT period, league_id FROM guild_reward_claims WHERE server_id = ? AND row_key = ? AND period LIKE 'F%'",
                [$server, self::ROW]) as $r) {
                if (preg_match('/^F(\d+)\./', (string) $r['period'], $m)) {
                    self::$rewarded[$server][(int) $m[1]][(string) $r['league_id']] = true;
                }
            }
        }
        return self::$rewarded[$server];
    }

    /** @return array<int, array<string, string>> server => capture key => claimed_at */
    private static function claimedCaptures(int $userId): array
    {
        $out = [];
        foreach (Db::get()->all("SELECT server_id, period, claimed_at FROM guild_reward_claims WHERE user_id = ? AND row_key = ? AND period LIKE 'F%'",
            [$userId, self::ROW]) as $r) {
            $out[(int) $r['server_id']][(string) $r['period']] = (string) $r['claimed_at'];
        }
        return $out;
    }

    private static function capturesFile(int $cluster): string
    {
        return BASE_PATH . '/storage/data/guild_captures-' . $cluster . '.json';
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/guild_fund.json';
    }
}
