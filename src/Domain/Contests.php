<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\Lang;

/**
 * Weekly growth contests (/contests, Admin → Змагання): per server and ISO week (Monday 00:00 - Sunday 23:59 site time zone), who
 * grew the most in power, levels or achievement points, from the character snapshots (Snapshots: the week's first
 * values to the newest, or to the next week's first once the week is over). A character first seen during the week counts
 * from then.
 *
 * One entry per account and category: its best character. Accounts not on the site, banned or frozen accounts, accounts the
 * admin excluded and characters below min_level are left out. Prizes per place range (RANGES) like the VIP gifts.
 *
 * A finished week is frozen once (the first role import or page view after it, contest_weeks primary key): the top SHOWN
 * places per category go to contest_results, prize places as 'pending'. Nothing is given until the admin confirms
 * (Admin → Змагання → deliver); a row can be excluded before that (no prize, the other places stay). Winners are notified.
 * Settings: storage/data/contests.json. Tables: sql_contests.sql.
 */
final class Contests
{
    public const CATEGORIES = ['power' => 'power', 'level' => 'level', 'ap' => 'ap'];
    public const RANGES = ['1' => [1, 1], '2' => [2, 2], '3' => [3, 3], '4-10' => [4, 10]];
    public const MAX_REWARDS = 3;
    public const SHOWN = 20;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Snapshots::ready() && Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'contest_results'"
        ) !== null;
    }

    public static function enabled(): bool
    {
        return self::ready() && self::settings()['on'] && self::categories() !== [] && self::settings()['servers'] !== [];
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{on: bool, servers: list<int>, min_level: int, excluded: list<int>, categories: array<string, array{on: bool, rewards: array<string, list<array>>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $cats = [];
            foreach (array_keys(self::CATEGORIES) as $c) {
                $row = (array) ($s['categories'][$c] ?? []);
                $rewards = [];
                foreach (array_keys(self::RANGES) as $range) {
                    $rewards[$range] = array_values(array_filter((array) ($row['rewards'][$range] ?? []), 'is_array'));
                }
                $cats[$c] = ['on' => (bool) ($row['on'] ?? true), 'rewards' => $rewards];
            }
            self::$settings = [
                'on' => (bool) ($s['on'] ?? false),
                'servers' => array_values(array_map('intval', (array) ($s['servers'] ?? [1]))),
                'min_level' => max(0, (int) ($s['min_level'] ?? 30)),
                'excluded' => array_values(array_map('intval', (array) ($s['excluded'] ?? []))),
                'categories' => $cats,
            ];
        }
        return self::$settings;
    }

    /** Admin form → contests.json. Excluded accounts: ids or logins, comma / space separated. @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $servers = array_values(array_unique(array_filter(array_map('intval', (array) ($in['servers'] ?? [])), static fn ($n) => $n > 0)));
        $minLevel = (int) ($in['min_level'] ?? 0);
        if ($minLevel < 0 || $minLevel > 1000) {
            $bad[] = t('contest.min_level');
        }
        $excluded = [];
        foreach (preg_split('/[\s,;]+/', trim((string) ($in['excluded'] ?? ''))) ?: [] as $w) {
            if ($w === '') {
                continue;
            }
            $id = ctype_digit($w) ? (int) Db::get()->value('SELECT id FROM user WHERE id = ?', [(int) $w])
                : (int) Db::get()->value('SELECT id FROM user WHERE username = ?', [$w]);
            if ($id > 0) {
                $excluded[] = $id;
            } else {
                $bad[] = t('contest.excluded') . ': ' . $w;
            }
        }
        $cats = [];
        foreach (array_keys(self::CATEGORIES) as $c) {
            $row = (array) ($in['categories'][$c] ?? []);
            $rewards = [];
            foreach (array_keys(self::RANGES) as $range) {
                $rewards[$range] = [];
                foreach (array_slice(array_values(array_filter((array) ($row['rewards'][$range] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                    $reward = BattlePass::reward($r, $bad, t('contest.cat_' . $c) . ' ' . $range, 1);
                    if ($reward !== null) {
                        $rewards[$range][] = $reward;
                    }
                }
            }
            $cats[$c] = ['on' => !empty($row['on']), 'rewards' => $rewards];
        }
        if ($bad) {
            return $bad;
        }
        $data = ['on' => !empty($in['on']), 'servers' => $servers, 'min_level' => $minLevel, 'excluded' => array_values(array_unique($excluded)), 'categories' => $cats];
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

    /** Categories that are on. @return list<string> */
    public static function categories(): array
    {
        return array_keys(array_filter(self::settings()['categories'], static fn ($c) => $c['on']));
    }

    /** Prizes of a place in a category ([] = none). */
    public static function prizeFor(string $category, int $place): array
    {
        foreach (self::RANGES as $range => [$from, $to]) {
            if ($place >= $from && $place <= $to) {
                return self::settings()['categories'][$category]['rewards'][$range] ?? [];
            }
        }
        return [];
    }

    /**
     * Standings of a week (live for the current one): one row per account, best character, gain > 0, ordered.
     * @return list<array{place: int, user_id: int, character_id: string, name: string, gain: int, value: int}>
     */
    public static function standings(int $cluster, string $week, string $category): array
    {
        static $cache = [];
        $key = "$cluster|$week";
        if (!isset($cache[$key])) {
            $cache[$key] = self::compute($cluster, $week);
        }
        return $cache[$key][$category] ?? [];
    }

    /** The account's row in a standing, or null. */
    public static function placeOf(array $standing, int $userId): ?array
    {
        foreach ($standing as $r) {
            if ($r['user_id'] === $userId) {
                return $r;
            }
        }
        return null;
    }

    /** Freezes every finished week of the contest servers that is not frozen yet (the last 2 weeks are looked at). */
    public static function freezeDue(): void
    {
        if (!self::enabled()) {
            return;
        }
        foreach (self::settings()['servers'] as $cluster) {
            foreach ([14, 7] as $daysAgo) {
                $week = Snapshots::weekKey(time() - $daysAgo * 86400);
                if (Snapshots::end('week', $week) <= time() - 1800) { // half an hour for the first import of the new week
                    self::freeze($cluster, $week);
                }
            }
        }
    }

    /** Freezes one week of one server (once). @return bool true when frozen now */
    public static function freeze(int $cluster, string $week): bool
    {
        $db = Db::get();
        // The week's own snapshots must exist, or the week ran before the snapshots did: nothing to freeze.
        if ($db->value("SELECT 1 FROM char_snapshots WHERE cluster = ? AND kind = 'week' AND period = ? LIMIT 1", [$cluster, $week]) === null) {
            return false;
        }
        $all = self::compute($cluster, $week);
        $winners = [];
        $done = $db->transaction(static function (Db $db) use ($cluster, $week, $all, &$winners): bool {
            if ($db->exec('INSERT IGNORE INTO contest_weeks (week, cluster) VALUES (?, ?)', [$week, $cluster]) === 0) {
                return false;
            }
            foreach ($all as $category => $rows) {
                foreach (array_slice($rows, 0, self::SHOWN) as $r) {
                    $prize = self::prizeFor($category, $r['place']);
                    $db->exec(
                        'INSERT INTO contest_results (week, cluster, category, place, user_id, character_id, character_name, gain, value, rewards, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$week, $cluster, $category, $r['place'], $r['user_id'], $r['character_id'], mb_substr($r['name'], 0, 64), $r['gain'], $r['value'],
                            $prize ? json_encode($prize) : '', $prize ? 'pending' : 'none']
                    );
                    if ($prize) {
                        $winners[] = [$r['user_id'], $category, $r['place']];
                    }
                }
            }
            return true;
        });
        foreach ($done ? $winners : [] as [$userId, $category, $place]) {
            Notifications::notify($userId, 'success', 'contest.notify_place', ['place' => $place, 'cat' => self::catName($category)], '/contests');
        }
        return $done;
    }

    /** Frozen weeks, newest first, with their results. @return list<array{week: string, cluster: int, frozen_at: string, delivered_at: ?string, delivered_by: ?string, results: array<string, list<array>>}> */
    public static function frozen(?int $cluster = null, int $limit = 8): array
    {
        if (!self::ready()) {
            return [];
        }
        $db = Db::get();
        $weeks = $db->all('SELECT * FROM contest_weeks' . ($cluster !== null ? ' WHERE cluster = ' . $cluster : '') . ' ORDER BY week DESC, cluster LIMIT ' . max(1, $limit));
        foreach ($weeks as &$w) {
            $w['results'] = [];
            foreach ($db->all('SELECT r.*, u.username FROM contest_results r LEFT JOIN user u ON u.id = r.user_id WHERE r.week = ? AND r.cluster = ? ORDER BY r.category, r.place',
                [$w['week'], $w['cluster']]) as $r) {
                $r['rewards'] = $r['rewards'] !== '' ? (array) json_decode($r['rewards'], true) : [];
                $w['results'][$r['category']][] = $r;
            }
        }
        return $weeks;
    }

    /** Excludes a prize row from the delivery (or puts it back). Only before the week is delivered. */
    public static function setExcluded(string $week, int $cluster, string $category, int $place, bool $excluded): void
    {
        // A moderator does not decide about his own prize row.
        \Sam\Admin\ModPerms::denySelf([(int) Db::get()->value('SELECT user_id FROM contest_results WHERE week = ? AND cluster = ? AND category = ? AND place = ?',
            [$week, $cluster, $category, $place])]);
        Db::get()->exec(
            "UPDATE contest_results r JOIN contest_weeks w ON w.week = r.week AND w.cluster = r.cluster AND w.delivered_at IS NULL
                SET r.status = ? WHERE r.week = ? AND r.cluster = ? AND r.category = ? AND r.place = ? AND r.status IN ('pending', 'excluded')",
            [$excluded ? 'excluded' : 'pending', $week, $cluster, $category, $place]
        );
    }

    /**
     * Gives the pending prizes of a frozen week (admin confirmation), once: the week row is locked and marked in the same
     * transaction. @return int prizes given
     */
    public static function deliver(string $week, int $cluster, string $admin): int
    {
        $given = [];
        Db::get()->transaction(static function (Db $db) use ($week, $cluster, $admin, &$given): void {
            $w = $db->one('SELECT * FROM contest_weeks WHERE week = ? AND cluster = ? FOR UPDATE', [$week, $cluster]);
            if ($w === null || $w['delivered_at'] !== null) {
                throw new RuntimeException('already delivered or not frozen');
            }
            foreach ($db->all("SELECT * FROM contest_results WHERE week = ? AND cluster = ? AND status = 'pending' FOR UPDATE", [$week, $cluster]) as $r) {
                // A moderator among the winners: an admin confirms this week (the transaction rolls back, nothing given).
                \Sam\Admin\ModPerms::denySelf([(int) $r['user_id']]);
                VipRewards::grant($db, (int) $r['user_id'], (array) json_decode((string) $r['rewards'], true));
                $db->exec("UPDATE contest_results SET status = 'delivered', delivered_at = NOW() WHERE week = ? AND cluster = ? AND category = ? AND place = ?",
                    [$week, $cluster, $r['category'], $r['place']]);
                $given[] = $r;
            }
            $db->exec('UPDATE contest_weeks SET delivered_at = NOW(), delivered_by = ? WHERE week = ? AND cluster = ?', [mb_substr($admin, 0, 100), $week, $cluster]);
        });
        foreach ($given as $r) {
            Notifications::notify((int) $r['user_id'], 'success', 'contest.notify_prize', ['place' => (int) $r['place'], 'cat' => self::catName((string) $r['category'])], '/inventory');
        }
        return count($given);
    }

    /** Delivered prizes of an account for Admin → user → item operations (shaped like UserAdmin::itemLog rows). */
    public static function adminRows(int $userId): array
    {
        if (!self::ready()) {
            return [];
        }
        $out = [];
        foreach (Db::get()->all("SELECT * FROM contest_results WHERE user_id = ? AND status = 'delivered' ORDER BY delivered_at DESC", [$userId]) as $r) {
            foreach ((array) json_decode((string) $r['rewards'], true) as $rw) {
                $out[] = ['id' => 0, 'item_id' => $rw['type'] === 'item' ? (int) $rw['item'] : 0, 'item_ingame_id' => '', 'quantity' => (int) $rw['amount'],
                    'action_type' => 'contest', 'source' => (string) $r['category'], 'currency_used' => $rw['type'] === 'item' ? '' : \Sam\Controller\BattlePassController::rewardLabel($rw),
                    'price_paid' => null, 'character_id' => (string) $r['character_id'], 'cluster' => (int) $r['cluster'], 'transaction_date' => (string) $r['delivered_at'],
                    'archived' => 0, 'server_response' => $r['week'] . ' · #' . $r['place'] . ' · ' . $r['character_name']];
            }
        }
        return $out;
    }

    public static function catName(string $category): string
    {
        return t('contest.cat_' . $category);
    }

    public static function serverName(int $cluster): string
    {
        return (string) (Config::get('servers.' . $cluster) ?? '#' . $cluster);
    }

    /** All categories' standings of a week of a server. @return array<string, list<array>> */
    private static function compute(int $cluster, string $week): array
    {
        $s = self::settings();
        $pairs = Snapshots::forCluster($cluster, 'week', $week);
        if ($pairs === []) {
            return [];
        }
        $db = Db::get();
        $accounts = array_values(array_unique(array_column($pairs, 'account_id')));
        $users = [];
        foreach (array_chunk($accounts, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach ($db->all("SELECT id, userId, usertype, ban, ban_until FROM user WHERE userId IN ($in)", $chunk) as $u) {
                $banned = (int) $u['usertype'] === \Sam\Repo\UserRepo::ROLE_FROZEN
                    || ((int) $u['ban'] === 1 && ($u['ban_until'] === null || strtotime((string) $u['ban_until']) > time()));
                if (!$banned && !in_array((int) $u['id'], $s['excluded'], true)) {
                    $users[(string) $u['userId']] = (int) $u['id'];
                }
            }
        }
        $ids = array_column($pairs, 'character_id');
        $names = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach ($db->all("SELECT CharacterId, HostPlayerName, CharacterName FROM characters WHERE ServerClusterId = ? AND CharacterId IN ($in)", [(string) $cluster, ...$chunk]) as $c) {
                $names[(string) $c['CharacterId']] = char_name($c);
            }
        }
        $out = [];
        foreach (self::CATEGORIES as $category => $field) {
            $best = [];
            foreach ($pairs as $p) {
                $userId = $users[$p['account_id']] ?? null;
                if ($userId === null || (int) $p['end']['level'] < $s['min_level']) {
                    continue;
                }
                $gain = Snapshots::gain($p, $field);
                $value = (int) $p['end'][$field];
                if ($gain > 0 && (!isset($best[$userId]) || [$gain, $value] > [$best[$userId]['gain'], $best[$userId]['value']])) {
                    $best[$userId] = ['user_id' => $userId, 'character_id' => $p['character_id'], 'name' => $names[$p['character_id']] ?? '#' . $p['character_id'],
                        'gain' => $gain, 'value' => $value];
                }
            }
            usort($best, static fn ($a, $b) => [$b['gain'], $b['value'], $a['user_id']] <=> [$a['gain'], $a['value'], $b['user_id']]);
            foreach ($best as $i => &$r) {
                $r = ['place' => $i + 1] + $r;
            }
            unset($r);
            $out[$category] = $best;
        }
        return $out;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/contests.json';
    }
}
