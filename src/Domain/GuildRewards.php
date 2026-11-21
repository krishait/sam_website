<?php
declare(strict_types=1);

namespace Sam\Domain;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\CharacterRepo;

/**
 * Guild bonuses (cabinet → Guild bonuses): rewards for the members of guilds that hold a guild war territory, one row per
 * war map, plus a row "no territory" for members of guilds that hold none. Set by the admin (Admin → Guild bonuses,
 * storage/data/guild_rewards.json): per row up to MAX_REWARDS rewards like the VIP gifts (G-Coins, premium days, site
 * items), on/off; the period (weekly from Monday 00:00 (site time zone), or daily), and who may claim: a character in the guild for
 * at least min_days (league_join_time) with at least min_level.
 *
 * Guilds, ranks and territories come from the game exports (Guilds), up to an hour old. An account claims a row once per
 * period per server, through one of its characters that qualifies; items are sent to that character like the VIP gifts.
 * Table guild_reward_claims (sql_guild_rewards.sql): primary key (user_id, server_id, row_key, period), inserted in the
 * same transaction as the rewards, so a double click, two tabs or two characters never claim a row twice.
 */
final class GuildRewards
{
    public const MAX_REWARDS = 3;
    public const NONE = 'none';

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'guild_reward_claims'"
        ) !== null;
    }

    /** Row keys in display order: the war maps, then "none". @return list<string> */
    public static function rowKeys(): array
    {
        return [...array_map('strval', array_keys(Guilds::TERRITORIES)), self::NONE];
    }

    public static function rowName(string $key): string
    {
        return $key === self::NONE ? t('gbonus.row_none') : Guilds::territoryName((int) $key);
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{period: string, min_days: int, min_level: int, rows: array<string, array{on: bool, rewards: list<array>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $rows = [];
            foreach (self::rowKeys() as $k) {
                $r = (array) ($s['rows'][$k] ?? []);
                $rows[$k] = ['on' => (bool) ($r['on'] ?? false), 'rewards' => array_values(array_filter((array) ($r['rewards'] ?? []), 'is_array'))];
            }
            self::$settings = [
                'period' => ($s['period'] ?? 'weekly') === 'daily' ? 'daily' : 'weekly',
                'min_days' => max(0, (int) ($s['min_days'] ?? 3)),
                'min_level' => max(0, (int) ($s['min_level'] ?? 0)),
                'rows' => $rows,
            ];
        }
        return self::$settings;
    }

    /** Admin form → guild_rewards.json. @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $rows = [];
        foreach (self::rowKeys() as $k) {
            $row = (array) ($in['rows'][$k] ?? []);
            $label = self::rowName($k);
            $rewards = [];
            foreach (array_slice(array_values(array_filter((array) ($row['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                $reward = BattlePass::reward($r, $bad, $label, 1);
                if ($reward !== null) {
                    $rewards[] = $reward;
                }
            }
            $rows[$k] = ['on' => !empty($row['on']), 'rewards' => $rewards];
        }
        $minDays = (int) ($in['min_days'] ?? 3);
        $minLevel = (int) ($in['min_level'] ?? 0);
        if ($minDays < 0 || $minDays > 365) {
            $bad[] = t('gbonus.min_days');
        }
        if ($minLevel < 0 || $minLevel > 1000) {
            $bad[] = t('gbonus.min_level');
        }
        if ($bad) {
            return $bad;
        }
        $data = ['period' => ($in['period'] ?? '') === 'daily' ? 'daily' : 'weekly', 'min_days' => $minDays, 'min_level' => $minLevel, 'rows' => $rows];
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /** The current period: "2026-W44" (weekly, ISO week in the site time zone) or "2026-10-27" (daily). */
    public static function period(?DateTimeImmutable $now = null): string
    {
        $now = ($now ?? new DateTimeImmutable('now'))->setTimezone(app_tz());
        return self::settings()['period'] === 'daily' ? $now->format('Y-m-d') : $now->format('o-\WW');
    }

    /**
     * The period of a row: Purgatory Island (Purgatory::KEYS) by its two-week battle cycle ("C20261108" = the battle
     * that opened it) when the schedule is set, every other row by period(). Old claims keep their old period strings.
     */
    public static function periodFor(string $rowKey, ?DateTimeImmutable $now = null): string
    {
        if (Purgatory::isPurgatory($rowKey) && ($c = Purgatory::cycleKey($now?->getTimestamp())) !== null) {
            return $c;
        }
        return self::period($now);
    }

    /** When a row can be claimed again: the next Purgatory battle for its rows, else nextReset(). */
    public static function nextResetFor(string $rowKey): DateTimeImmutable
    {
        return Purgatory::isPurgatory($rowKey) ? (Purgatory::nextBattle() ?? self::nextReset()) : self::nextReset();
    }

    /** When the next period starts (midnight (site time zone) / next Monday). */
    public static function nextReset(): DateTimeImmutable
    {
        $now = new DateTimeImmutable('now', app_tz());
        return self::settings()['period'] === 'daily' ? $now->modify('tomorrow') : $now->modify('next monday')->setTime(0, 0);
    }

    /**
     * What the account can get now, per server it has guild characters on.
     * @return list<array{server: int, key: string, name: string, rewards: list<array>, claimed: ?string, chars: list<array>, waiting: list<array>}>
     *   chars: characters that qualify for the row (claim through one), waiting: in the guild but not yet (days/level)
     */
    public static function overview(array $user): array
    {
        $s = self::settings();
        $claimed = self::claimed((int) $user['id']);
        $rows = [];
        foreach (CharacterRepo::forAccount((string) $user['userId']) as $c) {
            $server = (int) $c['ServerClusterId'];
            $m = Guilds::membership($server, (string) $c['CharacterId']);
            if ($m === null) {
                continue;
            }
            $keys = $m['guild']['terr_keys'] ? array_map('strval', $m['guild']['terr_keys']) : [self::NONE];
            $ok = self::qualifies($m['member']);
            foreach ($keys as $k) {
                if (!($s['rows'][$k]['on'] ?? false) || $s['rows'][$k]['rewards'] === []) {
                    continue;
                }
                $id = $server . ':' . $k;
                $rows[$id] ??= ['server' => $server, 'key' => $k, 'name' => self::rowName($k), 'rewards' => $s['rows'][$k]['rewards'],
                    'claimed' => $claimed[$id] ?? null, 'chars' => [], 'waiting' => []];
                $entry = $c + ['guild' => $m['guild']['name'], 'member' => $m['member']];
                if ($ok === true) {
                    $rows[$id]['chars'][] = $entry;
                } else {
                    $rows[$id]['waiting'][] = $entry + ['why' => $ok];
                }
            }
        }
        return array_values($rows);
    }

    /** Rows the account could claim now (for the cabinet's button badge). */
    public static function claimableCount(array $user): int
    {
        if (!self::ready()) {
            return 0;
        }
        return count(array_filter(self::overview($user), static fn ($r) => $r['claimed'] === null && $r['chars'] !== []));
    }

    /**
     * Claims a row for this period through one of the account's characters ("<server>:<CharacterId>"), which must
     * qualify for it now. Throws GuildRewardException: off, row, character, guild, wait, claimed.
     * @return array{rewards: list<array>, sent: list<array>, kept: list<array>, character: array, name: string}
     */
    public static function claim(array $user, string $rowKey, string $character): array
    {
        if (!self::ready()) {
            throw new GuildRewardException('off');
        }
        $row = self::settings()['rows'][$rowKey] ?? null;
        if ($row === null || !$row['on'] || $row['rewards'] === []) {
            throw new GuildRewardException('row');
        }
        $char = CharacterRepo::ownedBy((string) $user['userId'], $character);
        if ($char === null) {
            throw new GuildRewardException('character');
        }
        $server = (int) $char['ServerClusterId'];
        $m = Guilds::membership($server, (string) $char['CharacterId']);
        $keys = $m === null ? [] : ($m['guild']['terr_keys'] ? array_map('strval', $m['guild']['terr_keys']) : [self::NONE]);
        if (!in_array($rowKey, $keys, true)) {
            throw new GuildRewardException('guild');
        }
        if (self::qualifies($m['member']) !== true) {
            throw new GuildRewardException('wait');
        }
        $userId = (int) $user['id'];
        $rewards = $row['rewards'];
        Db::get()->transaction(static function (Db $db) use ($userId, $server, $rowKey, $char, $m, $rewards): void {
            try {
                $db->exec(
                    'INSERT INTO guild_reward_claims (user_id, server_id, row_key, period, character_id, league_id) VALUES (?, ?, ?, ?, ?, ?)',
                    [$userId, $server, $rowKey, self::periodFor($rowKey), (string) $char['CharacterId'], $m['guild']['id']]
                );
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) { // duplicate key: this period's row is taken
                    throw new GuildRewardException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $rewards);
        });
        return ['rewards' => $rewards, 'character' => $char, 'name' => self::rowName($rowKey)] + VipRewards::deliver($user, $char, $rewards, 'guild');
    }

    /** true, or why not yet: ['days' => n left] / ['level' => needed]. Also used by the guild fund (GuildFund). */
    public static function qualifies(array $member): array|bool
    {
        $s = self::settings();
        if ($s['min_level'] > 0 && (int) ($member['l'] ?? 0) < $s['min_level']) {
            return ['level' => $s['min_level']];
        }
        $since = (int) ($member['j'] ?? 0);
        $need = $since + $s['min_days'] * 86400;
        if ($s['min_days'] > 0 && ($since === 0 || $need > time())) {
            return ['days' => $since === 0 ? $s['min_days'] : (int) ceil(($need - time()) / 86400)];
        }
        return true;
    }

    /** @return array<string, string> "<server>:<row>" => claimed_at, this period */
    private static function claimed(int $userId): array
    {
        if (!self::ready()) {
            return [];
        }
        $out = [];
        // Each row by its own period: the Purgatory rows by their two-week battle cycle, the rest by the weekly / daily one.
        $periods = array_values(array_unique([self::period(), Purgatory::cycleKey() ?? self::period()]));
        $in = implode(',', array_fill(0, count($periods), '?'));
        foreach (Db::get()->all("SELECT server_id, row_key, period, claimed_at FROM guild_reward_claims WHERE user_id = ? AND period IN ($in)", [$userId, ...$periods]) as $r) {
            if ((string) $r['period'] === self::periodFor((string) $r['row_key'])) {
                $out[$r['server_id'] . ':' . $r['row_key']] = (string) $r['claimed_at'];
            }
        }
        return $out;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/guild_rewards.json';
    }
}
