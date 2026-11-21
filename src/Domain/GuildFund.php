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
 */
final class GuildFund
{
    public const ROW = 'fund';
    public const MAX_AMOUNT = 10_000_000;

    private static ?array $settings = null;

    /** @return array{on: bool, currency: string, amounts: array<string, int>} amounts: territory map id => coins per period */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $amounts = [];
            foreach (array_keys(Guilds::TERRITORIES) as $k) {
                $amounts[(string) $k] = max(0, min(self::MAX_AMOUNT, (int) ($s['amounts'][(string) $k] ?? 0)));
            }
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'currency' => ($s['currency'] ?? '') === 'bcoins' ? 'bcoins' : 'coins', 'amounts' => $amounts];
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
        $data = ['on' => !empty($in['on']), 'currency' => ($in['currency'] ?? '') === 'bcoins' ? 'bcoins' : 'coins', 'amounts' => $amounts];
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
            $pool = self::pool($m['guild']['terr_keys']);
            if ($pool <= 0) {
                continue;
            }
            $id = $server . ':' . $m['guild']['id'];
            if (!isset($out[$id])) {
                $members = max(1, (int) (Guilds::find($server, $m['guild']['id'])['count'] ?? 1));
                $out[$id] = ['server' => $server, 'guild' => $m['guild'], 'pool' => $pool, 'members' => $members, 'share' => intdiv($pool, $members),
                    'chars' => [], 'waiting' => [], 'claimed' => $claimed[$server] ?? null];
            }
            $entry = $c + ['member' => $m['member']];
            $ok = GuildRewards::qualifies($m['member']);
            $ok === true ? $out[$id]['chars'][] = $entry : $out[$id]['waiting'][] = $entry + ['why' => $ok];
        }
        foreach ($out as &$g) {
            $g['amount'] = $g['share'] * count($g['chars']);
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
        if ($g['amount'] <= 0) {
            throw new GuildRewardException('small');
        }
        $userId = (int) $user['id'];
        $reward = $g['reward'];
        Db::get()->transaction(static function (Db $db) use ($userId, $server, $char, $g, $reward): void {
            try {
                $db->exec(
                    'INSERT INTO guild_reward_claims (user_id, server_id, row_key, period, character_id, league_id) VALUES (?, ?, ?, ?, ?, ?)',
                    [$userId, $server, self::ROW, GuildRewards::period(), (string) $char['CharacterId'], $g['guild']['id']]
                );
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

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/guild_fund.json';
    }
}
