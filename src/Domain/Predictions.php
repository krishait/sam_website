<?php
declare(strict_types=1);

namespace Sam\Domain;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Sam\Core\Db;

/**
 * Guild war predictions (/predictions, Admin → Прогнози): before the weekly guild war closes (close_day / close_hour,
 * site time zone), a logged-in player picks for each held territory of a server the guild that will hold it after the war. From
 * resolve_after hours after the close the week is resolved once (the first page view or role import then): the owners of
 * the newest territory export (Guilds) are kept in prediction_results, every right pick wins the rewards (like the VIP
 * gifts, given at once with a notification), the others lose. Tables: sql_predictions.sql. Settings: storage/data/predictions.json.
 *
 * Mode 'stakes' (the default now, sql_predictions_stakes.sql): a pick is a stake of stake_min..stake_max B-Coins of that
 * server, taken at once, one per territory and week (no change after); a right pick pays stake × multiplier, a wrong one
 * loses the stake, a territory without an owner after the war (no result) gives the stake back. Mode 'free': picks cost
 * nothing and a right one wins the rewards (the old way). Old free picks (stake 0) are always judged the old way.
 */
final class Predictions
{
    public const MAX_REWARDS = 2;
    public const GUILDS = 40;

    /** The stake columns exist (sql_predictions_stakes.sql). */
    public static function stakesReady(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'predictions' AND COLUMN_NAME = 'stake'") !== null;
    }

    public static function stakes(): bool
    {
        return self::settings()['mode'] === 'stakes' && self::stakesReady();
    }

    /** Balance column of a server's B-Coins (stakes are only on servers 1-5, the B-Coin servers). */
    public static function currency(int $cluster): ?string
    {
        return $cluster >= 1 && $cluster <= 5 ? \Sam\Repo\BalanceRepo::coinColumnForServer($cluster) : null;
    }

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('predictions', 'prediction_results')"
        ) == 2;
    }

    public static function enabled(): bool
    {
        $s = self::settings();
        return self::ready() && $s['on'] && $s['servers'] !== [] && ($s['mode'] === 'stakes' ? self::stakesReady() : $s['rewards'] !== []);
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{on: bool, servers: list<int>, close_day: int, close_hour: int, resolve_after: int, rewards: list<array>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            self::$settings = [
                'on' => (bool) ($s['on'] ?? false),
                'servers' => array_values(array_map('intval', (array) ($s['servers'] ?? [1]))),
                'close_day' => min(7, max(1, (int) ($s['close_day'] ?? 6))),
                'close_hour' => min(23, max(0, (int) ($s['close_hour'] ?? 20))),
                'resolve_after' => min(72, max(1, (int) ($s['resolve_after'] ?? 6))),
                'rewards' => array_values(array_filter((array) ($s['rewards'] ?? []), 'is_array')),
                'mode' => ($s['mode'] ?? 'stakes') === 'free' ? 'free' : 'stakes',
                'stake_min' => max(1, (int) ($s['stake_min'] ?? 1)),
                'stake_max' => max(1, (int) ($s['stake_max'] ?? 250)),
                'multiplier' => max(1.0, min(10.0, (float) ($s['multiplier'] ?? 2))),
            ];
        }
        return self::$settings;
    }

    /** @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $rewards = [];
        foreach (array_slice(array_values(array_filter((array) ($in['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
            $reward = BattlePass::reward($r, $bad, t('pred.reward'), 1);
            if ($reward !== null) {
                $rewards[] = $reward;
            }
        }
        $data = [
            'on' => !empty($in['on']),
            'servers' => array_values(array_unique(array_filter(array_map('intval', (array) ($in['servers'] ?? [])), static fn ($n) => $n > 0))),
            'close_day' => (int) ($in['close_day'] ?? 6), 'close_hour' => (int) ($in['close_hour'] ?? 20), 'resolve_after' => (int) ($in['resolve_after'] ?? 6),
            'rewards' => $rewards,
            'mode' => ($in['mode'] ?? '') === 'free' ? 'free' : 'stakes',
            'stake_min' => (int) ($in['stake_min'] ?? 1), 'stake_max' => (int) ($in['stake_max'] ?? 250),
            'multiplier' => round((float) ($in['multiplier'] ?? 2), 2),
        ];
        if ($data['stake_min'] < 1 || $data['stake_max'] < $data['stake_min'] || $data['stake_max'] > 1_000_000 || $data['multiplier'] < 1 || $data['multiplier'] > 10) {
            $bad[] = t('pred.stakes');
        }
        if ($data['close_day'] < 1 || $data['close_day'] > 7 || $data['close_hour'] < 0 || $data['close_hour'] > 23) {
            $bad[] = t('pred.close');
        }
        if ($data['resolve_after'] < 1 || $data['resolve_after'] > 72) {
            $bad[] = t('pred.resolve_after');
        }
        if ($bad) {
            return $bad;
        }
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

    /** The ISO week whose war is open for picks or waiting to be resolved now, with its close and resolve times. */
    public static function round(?int $now = null): array
    {
        $now ??= time();
        $s = self::settings();
        $week = Snapshots::weekKey($now);
        // On the site calendar (a DST change inside the week moves plain "start + hours" by an hour).
        $close = (new DateTimeImmutable('@' . Snapshots::start('week', $week)))->setTimezone(app_tz())
            ->modify('+' . ($s['close_day'] - 1) . ' days')->setTime($s['close_hour'], 0)->getTimestamp();
        return ['week' => $week, 'close' => $close, 'resolve' => $close + $s['resolve_after'] * 3600, 'open' => $now < $close];
    }

    /**
     * A server's page: the held territories with their owner, the guilds to pick from, the account's picks of this week,
     * how many picked each guild, and the last resolved week.
     */
    public static function board(int $cluster, ?int $userId): array
    {
        $round = self::round();
        $terr = array_values(array_filter(Guilds::territories($cluster)['list'], static fn ($t) => (string) ($t['owner'] ?? '') !== ''));
        $guilds = array_map(static fn ($g) => ['id' => (string) $g['id'], 'name' => Guilds::label($g), 'power' => (int) ($g['power'] ?? 0), 'count' => (int) ($g['count'] ?? 0)], Guilds::top($cluster, self::GUILDS));
        $db = Db::get();
        $mine = $userId === null ? [] : array_column($db->all('SELECT terr_key, league_id, status' . (self::stakesReady() ? ', stake, payout' : ', 0 AS stake, 0 AS payout') . ' FROM predictions WHERE user_id = ? AND server_id = ? AND week = ?',
            [$userId, $cluster, $round['week']]), null, 'terr_key');
        $votes = [];
        $staked = []; // B-Coins staked on each guild (stakes mode), from the same query
        foreach ($db->all('SELECT terr_key, league_id, COUNT(*) AS n, ' . (self::stakesReady() ? 'COALESCE(SUM(stake), 0)' : '0') . ' AS bc FROM predictions WHERE server_id = ? AND week = ? GROUP BY terr_key, league_id', [$cluster, $round['week']]) as $v) {
            $votes[(int) $v['terr_key']][(string) $v['league_id']] = (int) $v['n'];
            $staked[(int) $v['terr_key']][(string) $v['league_id']] = (int) $v['bc'];
        }
        $lastWeek = (string) ($db->value('SELECT MAX(week) FROM prediction_results WHERE server_id = ?', [$cluster]) ?? '');
        $last = $lastWeek === '' ? [] : $db->all('SELECT terr_key, league_id FROM prediction_results WHERE server_id = ? AND week = ?', [$cluster, $lastWeek]);
        $lastMine = $userId === null || $lastWeek === '' ? [] : array_column($db->all('SELECT terr_key, status' . (self::stakesReady() ? ', stake, payout' : ', 0 AS stake, 0 AS payout') . ' FROM predictions WHERE user_id = ? AND server_id = ? AND week = ?',
            [$userId, $cluster, $lastWeek]), null, 'terr_key');
        $resolvedKeys = array_map('intval', array_column($db->all('SELECT terr_key FROM prediction_results WHERE server_id = ? AND week = ?', [$cluster, $round['week']]), 'terr_key'));
        $round['resolved'] = $resolvedKeys !== [] && array_diff(array_map(static fn ($t) => (int) $t['key'], $terr), $resolvedKeys) === [];
        // Per territory: open for picks, and for Purgatory Island (battle every other Sunday) its battle of this week.
        foreach ($terr as &$t) {
            $t += self::territoryRound((int) $t['key'], $round, $resolvedKeys);
        }
        unset($t);
        $round['open'] = $round['open'] && !$round['resolved']; // resolved already (the close moved later): no more picks
        return ['round' => $round, 'territories' => $terr, 'guilds' => $guilds, 'mine' => $mine, 'votes' => $votes, 'staked' => $staked,
            'last' => ['week' => $lastWeek, 'owners' => $last, 'mine' => $lastMine]];
    }

    /**
     * A territory in this week's round: open (picks allowed), close (when picks end), purgatory (battle every other
     * Sunday), battle (its battle of this week, null in a week without one), next (the next battle).
     * Without a Purgatory schedule (Admin → Бонуси гільдій) Purgatory Island follows the weekly round like the rest.
     */
    public static function territoryRound(int $key, array $round, array $resolvedKeys = []): array
    {
        $resolved = in_array($key, $resolvedKeys, true);
        if (!Purgatory::isPurgatory($key) || !Purgatory::isSet()) {
            return ['open' => $round['open'] && !$resolved, 'close' => $round['close'], 'purgatory' => false, 'battle' => null, 'next' => null];
        }
        $battle = Purgatory::battleInWeek($round['week']);
        return ['open' => $battle !== null && time() < $battle->getTimestamp() && !$resolved, 'close' => $battle?->getTimestamp(),
            'purgatory' => true, 'battle' => $battle, 'next' => Purgatory::nextBattle()];
    }

    /** Saves the account's pick for a territory (before the close; can be changed until then). Throws PredictionException. */
    public static function pick(array $user, int $cluster, int $terrKey, string $leagueId, int $stake = 0): void
    {
        if (!self::enabled() || !in_array($cluster, self::settings()['servers'], true)) {
            throw new PredictionException('off');
        }
        $round = self::round();
        $resolved = Db::get()->value('SELECT 1 FROM prediction_results WHERE server_id = ? AND week = ? AND terr_key = ?', [$cluster, $round['week'], $terrKey]) !== null;
        if (!self::territoryRound($terrKey, $round, $resolved ? [$terrKey] : [])['open']) {
            throw new PredictionException('closed');
        }
        $held = array_column(array_filter(Guilds::territories($cluster)['list'], static fn ($t) => (string) ($t['owner'] ?? '') !== ''), 'key');
        if (!in_array($terrKey, array_map('intval', $held), true)) {
            throw new PredictionException('territory');
        }
        if (Guilds::find($cluster, $leagueId) === null) {
            throw new PredictionException('guild');
        }
        if (self::stakes()) {
            // A stake of the server's B-Coins, taken now; one per territory and week (no change after).
            $s = self::settings();
            $currency = self::currency($cluster) ?? throw new PredictionException('currency');
            if ($stake < $s['stake_min'] || $stake > $s['stake_max']) {
                throw new PredictionException('stake');
            }
            try {
                Db::get()->transaction(static function (Db $db) use ($user, $cluster, $round, $terrKey, $leagueId, $stake, $currency): void {
                    try {
                        $db->exec('INSERT INTO predictions (user_id, server_id, week, terr_key, league_id, stake) VALUES (?, ?, ?, ?, ?, ?)',
                            [(int) $user['id'], $cluster, $round['week'], $terrKey, $leagueId, $stake]);
                    } catch (\mysqli_sql_exception $e) {
                        if ($e->getCode() === 1062) {
                            throw new PredictionException('staked');
                        }
                        throw $e;
                    }
                    \Sam\Repo\BalanceRepo::change($db, (int) $user['id'], $currency, -$stake);
                });
            } catch (\Sam\Repo\BalanceException $e) {
                throw new PredictionException($e->getMessage() === 'not_enough_funds' ? 'no_funds' : 'balance');
            }
            return;
        }
        Db::get()->exec('INSERT INTO predictions (user_id, server_id, week, terr_key, league_id) VALUES (?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE league_id = VALUES(league_id), created_at = NOW()',
            [(int) $user['id'], $cluster, $round['week'], $terrKey, $leagueId]);
    }

    /** Resolves every week whose resolve time has passed and that is not resolved yet (this and last week). Never throws. */
    public static function resolveDue(): void
    {
        if (!self::enabled()) {
            return;
        }
        try {
            // Purgatory Island has its own battle (every other Sunday) when its schedule is set: judged after it, apart.
            $purg = Purgatory::isSet() ? Purgatory::KEYS : [];
            foreach ([7, 0] as $daysAgo) {
                $round = self::round(time() - $daysAgo * 86400);
                if ($round['resolve'] > time()) {
                    continue;
                }
                foreach (self::settings()['servers'] as $cluster) {
                    self::resolve($cluster, $round['week'], $round['close'], null, $purg);
                }
            }
            self::refundStale();
            if ($purg !== [] && ($b = Purgatory::lastBattle()) !== null) {
                foreach ([$b, $b->modify('-14 days')] as $battle) {
                    if ($battle->getTimestamp() + self::settings()['resolve_after'] * 3600 > time()) {
                        continue;
                    }
                    foreach (self::settings()['servers'] as $cluster) {
                        self::resolve($cluster, $battle->format('o-\WW'), $battle->getTimestamp(), $purg, null);
                    }
                }
            }
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
        }
    }

    /**
     * Stakes still open 10 days after they were placed: the war never got a result (no territory export after it, or the
     * server was taken off the predictions): the stake goes back, once (the row is marked refunded in the same transaction).
     */
    public static function refundStale(): void
    {
        if (!self::stakesReady()) {
            return;
        }
        $db = Db::get();
        $back = [];
        $db->transaction(static function (Db $db) use (&$back): void {
            foreach ($db->all("SELECT * FROM predictions WHERE status = 'open' AND stake > 0 AND created_at < NOW() - INTERVAL 10 DAY FOR UPDATE") as $p) {
                $currency = self::currency((int) $p['server_id']);
                if ($currency === null) {
                    continue;
                }
                $db->exec("UPDATE predictions SET status = 'refunded', payout = stake WHERE user_id = ? AND server_id = ? AND week = ? AND terr_key = ?",
                    [(int) $p['user_id'], (int) $p['server_id'], $p['week'], (int) $p['terr_key']]);
                \Sam\Repo\BalanceRepo::change($db, (int) $p['user_id'], $currency, (int) $p['stake']);
                $back[] = $p;
            }
        });
        foreach ($back as $p) {
            Notifications::notify((int) $p['user_id'], 'info', 'pred.notify_refund', ['map' => Guilds::territoryName((int) $p['terr_key']), 'n' => number((int) $p['stake'])], '/predictions?server=' . (int) $p['server_id']);
        }
    }

    /**
     * One server and week: owners kept once, picks marked, winners rewarded. The owners come from a territory export made
     * after the close (an older one still shows the owners before the war: wait for the next); once kept they are reused,
     * so a second run, or a pick still open, is judged by the same owners and nobody is rewarded twice. A picked territory
     * without an owner after the war is kept with no guild: every pick on it loses. @return int right picks
     */
    public static function resolve(int $cluster, string $week, int $close, ?array $only = null, ?array $except = null): int
    {
        $db = Db::get();
        // Only some territories ($only: Purgatory Island after its battle) or all but some ($except: the weekly war).
        $cond = '';
        $keys = [];
        if ($only !== null || ($except !== null && $except !== [])) {
            $keys = array_map('intval', $only ?? $except);
            $cond = ' AND terr_key ' . ($only !== null ? 'IN' : 'NOT IN') . ' (' . implode(',', array_fill(0, count($keys), '?')) . ')';
        }
        $keep = static fn (int $k): bool => $only !== null ? in_array($k, $keys, true) : !in_array($k, $keys, true);
        if ($db->value("SELECT 1 FROM predictions WHERE server_id = ? AND week = ? AND status = 'open'$cond LIMIT 1", [$cluster, $week, ...$keys]) === null) {
            return 0;
        }
        $owners = array_column($db->all("SELECT terr_key, league_id FROM prediction_results WHERE server_id = ? AND week = ?$cond", [$cluster, $week, ...$keys]), 'league_id', 'terr_key');
        if ($owners === []) {
            $file = GameExports::path($cluster, 'listterritory');
            if (!is_file($file) || (int) filemtime($file) < $close || ($owners = Guilds::territoryOwners($cluster)) === []) {
                return 0; // no territory export since the close yet: try again later
            }
            $owners = array_filter($owners, static fn ($k) => $keep((int) $k), ARRAY_FILTER_USE_KEY);
            foreach ($db->all("SELECT DISTINCT terr_key FROM predictions WHERE server_id = ? AND week = ?$cond", [$cluster, $week, ...$keys]) as $t) {
                $owners[(int) $t['terr_key']] ??= '';
            }
        }
        $rewards = self::settings()['rewards'];
        $mult = self::settings()['multiplier'];
        $staked = self::stakesReady();
        $currency = self::currency($cluster);
        $winners = [];
        $refunds = [];
        $db->transaction(static function (Db $db) use ($cluster, $week, $owners, $rewards, $cond, $keys, $mult, $staked, $currency, &$winners, &$refunds): void {
            foreach ($owners as $key => $league) {
                $db->exec('INSERT IGNORE INTO prediction_results (server_id, week, terr_key, league_id) VALUES (?, ?, ?, ?)', [$cluster, $week, (int) $key, (string) $league]);
            }
            foreach ($db->all("SELECT * FROM predictions WHERE server_id = ? AND week = ? AND status = 'open'$cond FOR UPDATE", [$cluster, $week, ...$keys]) as $p) {
                $owner = (string) ($owners[(int) $p['terr_key']] ?? '');
                $won = $owner !== '' && $owner === (string) $p['league_id'];
                $stake = $staked ? (int) ($p['stake'] ?? 0) : 0;
                if ($stake > 0 && $currency !== null) {
                    // A stake: win = stake × multiplier, no owner after the war = no result = the stake back, else lost.
                    $status = $owner === '' ? 'refunded' : ($won ? 'won' : 'lost');
                    $payout = $status === 'refunded' ? $stake : ($won ? (int) floor($stake * $mult) : 0);
                    $db->exec('UPDATE predictions SET status = ?, payout = ? WHERE user_id = ? AND server_id = ? AND week = ? AND terr_key = ?',
                        [$status, $payout, (int) $p['user_id'], $cluster, $week, (int) $p['terr_key']]);
                    if ($payout > 0) {
                        \Sam\Repo\BalanceRepo::change($db, (int) $p['user_id'], $currency, $payout);
                    }
                    if ($status === 'won') {
                        $winners[] = ['won_payout' => $payout] + $p; // not 'payout': $p has that column (still 0 when it was read)
                    } elseif ($status === 'refunded') {
                        $refunds[] = $p;
                    }
                    continue;
                }
                $db->exec('UPDATE predictions SET status = ?, rewards = ? WHERE user_id = ? AND server_id = ? AND week = ? AND terr_key = ?',
                    [$won ? 'won' : 'lost', $won ? json_encode($rewards) : '', (int) $p['user_id'], $cluster, $week, (int) $p['terr_key']]);
                if ($won) {
                    VipRewards::grant($db, (int) $p['user_id'], $rewards);
                    $winners[] = $p;
                }
            }
        });
        foreach ($refunds as $p) {
            Notifications::notify((int) $p['user_id'], 'info', 'pred.notify_refund', ['map' => Guilds::territoryName((int) $p['terr_key']), 'n' => number((int) $p['stake'])], '/predictions?server=' . $cluster);
        }
        foreach ($winners as $p) {
            if (isset($p['won_payout'])) {
                Notifications::notify((int) $p['user_id'], 'success', 'pred.notify_won_stake', ['map' => Guilds::territoryName((int) $p['terr_key']), 'n' => number((int) $p['won_payout'])], '/predictions?server=' . $cluster);
                continue;
            }
            Notifications::notify((int) $p['user_id'], 'success', 'pred.notify_won', ['map' => Guilds::territoryName((int) $p['terr_key']),
                'reward' => implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $rewards))], '/predictions?server=' . $cluster);
        }
        return count($winners);
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/predictions.json';
    }
}
