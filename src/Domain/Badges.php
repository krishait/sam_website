<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\CharacterRepo;

/**
 * Badges (shown on the public profile, cabinet → Значки, Admin → Значки): achievements of an account, each a metric and
 * a threshold (CATALOG), from what the site already knows: the characters (level, power, rank on the server), the role
 * list extras (RoleStats: mounts, achievement points, time played), guilds (leader), VIP level, account age, quests,
 * contest places and guild treasury gifts. A badge is earned the first time the account is checked with the metric at the
 * threshold (sync(): on the cabinet, the badge page and profile views) and stays (user_badges, sql_badges.sql). The admin
 * switches badges on / off and may give one reward with a badge (like the VIP gifts, once: inserted with the badge).
 * Settings: storage/data/badges.json.
 */
final class Badges
{
    /** key => [metric, threshold, icon] in display order */
    public const CATALOG = [
        'lvl50' => ['level', 50, '&#11088;'], 'lvl80' => ['level', 80, '&#127775;'], 'lvl100' => ['level', 100, '&#128171;'],
        'pow500k' => ['power', 500_000, '&#9876;'], 'pow1m' => ['power', 1_000_000, '&#128481;'], 'pow3m' => ['power', 3_000_000, '&#128293;'],
        'top100' => ['top', 100, '&#127942;'], 'top10' => ['top', 10, '&#128081;'],
        'mount5' => ['mounts', 5, '&#128014;'], 'mount15' => ['mounts', 15, '&#129412;'],
        'ap2k' => ['ap', 2_000, '&#127941;'], 'ap10k' => ['ap', 10_000, '&#127894;'],
        'play100' => ['playtime', 100, '&#9203;'], 'play1000' => ['playtime', 1_000, '&#8987;'],
        'leader' => ['leader', 1, '&#128737;'],
        'vip1' => ['vip', 1, '&#128142;'], 'vip5' => ['vip', 5, '&#128176;'], 'vip10' => ['vip', 10, '&#128081;'],
        'year1' => ['age', 365, '&#127874;'], 'year2' => ['age', 730, '&#127873;'],
        'quests10' => ['quests', 10, '&#127919;'], 'quests100' => ['quests', 100, '&#127993;'],
        'podium' => ['podium', 1, '&#129353;'], 'champion' => ['champion', 1, '&#129351;'],
        'generous' => ['gifts', 10, '&#129309;'],
    ];

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_badges'"
        ) !== null;
    }

    public static function enabled(): bool
    {
        return self::ready() && self::settings()['on'] && self::active() !== [];
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{on: bool, badges: array<string, array{on: bool, rewards: list<array>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $badges = [];
            foreach (array_keys(self::CATALOG) as $k) {
                $b = (array) ($s['badges'][$k] ?? []);
                $badges[$k] = ['on' => (bool) ($b['on'] ?? true), 'rewards' => array_values(array_filter((array) ($b['rewards'] ?? []), 'is_array'))];
            }
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'badges' => $badges];
        }
        return self::$settings;
    }

    /** @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $badges = [];
        foreach (array_keys(self::CATALOG) as $k) {
            $b = (array) ($in['badges'][$k] ?? []);
            $reward = is_array($b['reward'] ?? null) ? BattlePass::reward($b['reward'], $bad, self::name($k), 1) : null;
            $badges[$k] = ['on' => !empty($b['on']), 'rewards' => $reward ? [$reward] : []];
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['on' => !empty($in['on']), 'badges' => $badges], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /** Badges that are on, in catalog order. @return list<string> */
    public static function active(): array
    {
        return array_keys(array_filter(self::settings()['badges'], static fn ($b) => $b['on']));
    }

    public static function name(string $key): string
    {
        return t('badge.n_' . $key);
    }

    public static function describe(string $key): string
    {
        [$metric, $threshold] = self::CATALOG[$key];
        return t('badge.d_' . $metric, ['n' => number($threshold)]);
    }

    public static function icon(string $key): string
    {
        return self::CATALOG[$key][2] ?? '&#11088;';
    }

    /** Earned badges of an account (only those still on), newest first. @return list<array{badge: string, earned_at: string}> */
    public static function earned(int $userId): array
    {
        if (!self::ready()) {
            return [];
        }
        $on = array_flip(self::active());
        return array_values(array_filter(Db::get()->all('SELECT badge, earned_at FROM user_badges WHERE user_id = ? ORDER BY earned_at DESC, badge', [$userId]),
            static fn ($r) => isset($on[$r['badge']])));
    }

    /**
     * Gives the account every badge it reaches now (with its reward, once) and notifies it. Never throws.
     * @return list<string> badges earned now
     */
    public static function sync(array $user): array
    {
        if (!self::enabled()) {
            return [];
        }
        try {
            $userId = (int) $user['id'];
            $have = array_flip(array_column(Db::get()->all('SELECT badge FROM user_badges WHERE user_id = ?', [$userId]), 'badge'));
            $metrics = null;
            $new = [];
            foreach (self::active() as $key) {
                if (isset($have[$key])) {
                    continue;
                }
                $metrics ??= self::metrics($user);
                [$metric, $threshold] = self::CATALOG[$key];
                if (!self::reached($metric, $metrics[$metric] ?? 0, $threshold)) {
                    continue;
                }
                $rewards = self::settings()['badges'][$key]['rewards'];
                $added = Db::get()->transaction(static function (Db $db) use ($userId, $key, $rewards): bool {
                    if ($db->exec('INSERT IGNORE INTO user_badges (user_id, badge, rewards) VALUES (?, ?, ?)', [$userId, $key, $rewards ? json_encode($rewards) : '']) === 0) {
                        return false;
                    }
                    VipRewards::grant($db, $userId, $rewards);
                    return true;
                });
                if ($added) {
                    $new[] = $key;
                    Notifications::notify($userId, 'success', $rewards ? 'badge.notify_reward' : 'badge.notify', ['name' => self::name($key),
                        'reward' => implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $rewards))], '/cabinet/badges');
                }
            }
            return $new;
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
            return [];
        }
    }

    /** Every badge that is on with the account's progress (cabinet page). @return list<array{key: string, earned: ?string, value: int, threshold: int}> */
    public static function overview(array $user): array
    {
        $earned = array_column(self::earned((int) $user['id']), 'earned_at', 'badge');
        $metrics = self::metrics($user);
        return array_map(static fn ($k) => ['key' => $k, 'earned' => $earned[$k] ?? null, 'value' => (int) ($metrics[self::CATALOG[$k][0]] ?? 0),
            'threshold' => self::CATALOG[$k][1], 'top' => self::CATALOG[$k][0] === 'top'], self::active());
    }

    /** A "top N" badge is reached by a place 1..N; every other metric by a value >= the threshold. */
    private static function reached(string $metric, int $value, int $threshold): bool
    {
        return $metric === 'top' ? $value > 0 && $value <= $threshold : $value >= $threshold;
    }

    /** The account's values of every metric (top = best place by power on a server, 0 = none in the top 1000). */
    private static function metrics(array $user): array
    {
        $db = Db::get();
        $userId = (int) $user['id'];
        $m = ['level' => 0, 'power' => 0, 'top' => 0, 'mounts' => 0, 'ap' => 0, 'playtime' => 0, 'leader' => 0];
        $seconds = 0;
        foreach (CharacterRepo::forAccount((string) $user['userId']) as $c) {
            $cluster = (int) $c['ServerClusterId'];
            $power = (int) $c['HostPlayerFightPower'];
            $m['level'] = max($m['level'], (int) ($c['HostPlayerLevel'] ?: $c['Level']));
            $m['power'] = max($m['power'], $power);
            if ($power > 0) {
                $above = (int) $db->value('SELECT COUNT(*) FROM characters WHERE ServerClusterId = ? AND CAST(HostPlayerFightPower AS UNSIGNED) > ?', [(string) $cluster, $power]);
                if ($above < 1000) {
                    $m['top'] = $m['top'] === 0 ? $above + 1 : min($m['top'], $above + 1);
                }
            }
            $rs = RoleStats::forRole($cluster, (string) $c['CharacterId']);
            $m['mounts'] = max($m['mounts'], (int) ($rs['um'] ?? 0));
            $m['ap'] = max($m['ap'], (int) ($rs['ap'] ?? 0));
            $seconds += (int) ($rs['tu'] ?? 0);
            $g = Guilds::ofRole($cluster, (string) $c['CharacterId']);
            $m['leader'] = max($m['leader'], $g !== null && $g['caste'] >= Guilds::LEADER ? 1 : 0);
        }
        $m['playtime'] = intdiv($seconds, 3600);
        $m['vip'] = Vip::info(Vip::totalDonated((string) $user['username']))['level'];
        $m['age'] = max(0, intdiv(time() - (int) strtotime((string) ($user['trn_date'] ?? 'now')), 86400));
        $has = static fn (string $t): bool => (bool) $db->value('SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', [$t]);
        $m['quests'] = $has('quest_claims') ? (int) $db->value('SELECT COUNT(*) FROM quest_claims WHERE user_id = ?', [$userId]) : 0;
        $m['podium'] = $has('contest_results') ? (int) $db->value("SELECT COUNT(*) FROM contest_results WHERE user_id = ? AND place <= 3 AND status = 'delivered'", [$userId]) : 0;
        $m['champion'] = $has('contest_results') ? (int) $db->value("SELECT COUNT(*) FROM contest_results WHERE user_id = ? AND place = 1 AND status = 'delivered'", [$userId]) : 0;
        $m['gifts'] = $has('guild_treasury_log') ? (int) $db->value("SELECT COUNT(*) FROM guild_treasury_log WHERE user_id = ? AND action = 'donate'", [$userId]) : 0;
        return $m;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/badges.json';
    }
}
