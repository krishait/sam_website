<?php
declare(strict_types=1);

namespace Sam\Domain;

use DateTimeImmutable;
use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\BalanceRepo;
use Sam\Repo\CharacterRepo;

/**
 * G-Coins for the guild fund, shared equally (cabinet → Guild bonuses → «Фонд гільдії» → «Вкласти GC»): any member puts
 * G-Coins into their guild's fund. If the donating character leaves the guild before the payout, the donation goes back
 * to its account in G-Coins (refundLeavers(): settled = 0); once paid out it is final. At the end of each period the
 * donations become B-Coins (1 GC = 1 BC, the common
 * B-Coins only: the wallets of new servers are never touched) split equally between the guild's active accounts — an
 * account with a character in the guild for at least min_days that logged in during the last active_days. One share per
 * account however many of its characters are there, straight to its balance (no claim). A payout needs at least
 * MIN_ACCOUNTS different active accounts (else one player could turn their own G-Coins into B-Coins through a one-man
 * guild); until then, and for what does not divide evenly, the pool waits for the next payout.
 * Twins: accounts that logged in from the same IP + device (user agent) — or the same IP, as set in the admin — within
 * twin_days count as ONE account: one share for the group (split between them) and one toward MIN_ACCOUNTS (groups()).
 * An IP (+ device) shared by more than twin_ip_max accounts is a public / carrier one and links nobody.
 * One donation per account (a twin group = one account) per guild and period: a second one is refused (err «once»);
 * the extra ones made before this rule go back in G-Coins (refundExtras()). A refunded donation frees the slot.
 *
 * Nobody can direct the coins to one player (that would be selling G-Coins through the guild): every active member gets
 * the same. Period: the one of the guild bonuses (Admin → Бонуси гільдій: daily / weekly) while the territory fund is on,
 * else daily. Payouts run from cron/sync_characters.php (every 30 minutes) and when the guild page is opened (settle()).
 * The guild leader and the admin see who gave how much. Settings: storage/data/guild_fund_gc.json; tables:
 * sql_guild_fund_gc.sql.
 */
final class GuildFundGc
{
    public const MAX_AMOUNT = 1_000_000;

    /** Different active accounts a guild needs for a payout. */
    public const MIN_ACCOUNTS = 2;

    private static ?array $settings = null;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'guild_fund_gc_shares'"
        ) !== null;
    }

    /** How twins are linked: same IP and device (user agent), same IP, or not at all. */
    public const TWIN_MODES = ['ip_ua', 'ip', 'off'];

    /** @return array{on: bool, min_days: int, active_days: int, min_amount: int, max_amount: int, twin_mode: string, twin_days: int, twin_ip_max: int} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            self::$settings = [
                'on' => (bool) ($s['on'] ?? false),
                'min_days' => max(0, min(365, (int) ($s['min_days'] ?? 7))),
                'active_days' => max(1, min(90, (int) ($s['active_days'] ?? 7))),
                'min_amount' => max(1, (int) ($s['min_amount'] ?? 10)),
                'max_amount' => max(1, min(self::MAX_AMOUNT, (int) ($s['max_amount'] ?? 100_000))),
                'twin_mode' => in_array($s['twin_mode'] ?? null, self::TWIN_MODES, true) ? $s['twin_mode'] : 'ip_ua',
                'twin_days' => max(1, min(180, (int) ($s['twin_days'] ?? 30))),
                'twin_ip_max' => max(2, min(100, (int) ($s['twin_ip_max'] ?? 5))),
                'twin_group_max' => max(0, min(1000, (int) ($s['twin_group_max'] ?? 0))),
            ];
        }
        return self::$settings;
    }

    /** Admin form. @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $num = static function (string $k, int $min, int $max) use ($in, &$bad): int {
            $v = (int) ($in[$k] ?? 0);
            if ((string) ($in[$k] ?? '') === '' || $v < $min || $v > $max) {
                $bad[] = t('gfgc.' . $k);
            }
            return $v;
        };
        $data = ['on' => !empty($in['on']), 'min_days' => $num('min_days', 0, 365), 'active_days' => $num('active_days', 1, 90),
            'min_amount' => $num('min_amount', 1, self::MAX_AMOUNT), 'max_amount' => $num('max_amount', 1, self::MAX_AMOUNT),
            'twin_mode' => in_array($in['twin_mode'] ?? null, self::TWIN_MODES, true) ? $in['twin_mode'] : 'ip_ua',
            'twin_days' => $num('twin_days', 1, 180), 'twin_ip_max' => $num('twin_ip_max', 2, 100), 'twin_group_max' => $num('twin_group_max', 0, 1000)];
        if (!$bad && $data['max_amount'] < $data['min_amount']) {
            $bad[] = t('gfgc.max_amount');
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

    public static function enabled(): bool
    {
        return self::settings()['on'] && self::ready();
    }

    /** 'daily' | 'weekly': the guild bonus period while the territory fund is on, else daily. */
    public static function period(): string
    {
        return GuildFund::enabled() ? GuildRewards::settings()['period'] : 'daily';
    }

    /** Start of the current period (site time): donations before it are paid out. */
    public static function periodStart(): DateTimeImmutable
    {
        $today = new DateTimeImmutable('today', app_tz());
        return self::period() === 'daily' ? $today : $today->modify('monday this week');
    }

    /** When the next payout comes. */
    public static function nextPayout(): DateTimeImmutable
    {
        return self::period() === 'daily' ? self::periodStart()->modify('+1 day') : self::periodStart()->modify('+7 days');
    }

    /**
     * Puts G-Coins of the account into the fund of the guild of one of its characters ("<server>:<id>"). Final.
     * Throws GuildRewardException: off, character, guild, amount, once (already gave this period), not_enough_funds.
     */
    public static function donate(array $user, string $character, int $amount): array
    {
        if (!self::enabled()) {
            throw new GuildRewardException('off');
        }
        $s = self::settings();
        if ($amount < $s['min_amount'] || $amount > $s['max_amount']) {
            throw new GuildRewardException('amount');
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
        $userId = (int) $user['id'];
        $league = (string) $m['guild']['id'];
        if (self::givenThisPeriod($userId, $server, $league)) {
            throw new GuildRewardException('once');
        }
        $name = (string) ($m['member']['n'] ?? '') !== '' ? (string) $m['member']['n'] : char_name($char);
        Db::get()->transaction(static function (Db $db) use ($userId, $server, $m, $char, $name, $amount): void {
            BalanceRepo::change($db, $userId, 'goldcoins', -$amount); // checks the balance and its signature (and locks it)
            if (self::own($db, $userId, (int) $server, (string) $m['guild']['id']) > 0) { // a parallel request was first
                throw new GuildRewardException('once');
            }
            $db->exec('INSERT INTO guild_fund_gc (server_id, league_id, user_id, character_id, character_name, amount) VALUES (?, ?, ?, ?, ?, ?)',
                [$server, (string) $m['guild']['id'], $userId, (string) $char['CharacterId'], mb_substr($name, 0, 64), $amount]);
        });
        return ['amount' => $amount, 'guild' => (string) $m['guild']['name']];
    }

    /**
     * The guild's fund now: what waits for the next payout (incl. the rest carried over), the last payout, the active
     * characters right now. @return array{waiting: int, carried: int, last: ?array, active: int, next: DateTimeImmutable}
     */
    public static function state(int $server, string $league): array
    {
        if (!self::ready()) {
            return ['waiting' => 0, 'carried' => 0, 'last' => null, 'active' => 0, 'next' => self::nextPayout()];
        }
        $db = Db::get();
        $last = $db->one('SELECT * FROM guild_fund_gc_payouts WHERE server_id = ? AND league_id = ? ORDER BY id DESC LIMIT 1', [$server, $league]);
        $waiting = (int) $db->value('SELECT COALESCE(SUM(amount), 0) FROM guild_fund_gc WHERE server_id = ? AND league_id = ? AND settled IS NULL', [$server, $league]);
        return ['waiting' => $waiting, 'carried' => (int) ($last['carried'] ?? 0), 'last' => $last, 'active' => count(self::groups(array_keys(self::active($server, $league)))), 'next' => self::nextPayout()];
    }

    /**
     * Cabinet: the guilds of the account's characters, with the fund state, the account's characters there (to donate
     * as), whether one of them leads the guild (then the donations are shown). @return list<array>
     */
    public static function overview(array $user): array
    {
        if (!self::enabled()) {
            return [];
        }
        $out = [];
        foreach (CharacterRepo::forAccount((string) $user['userId']) as $c) {
            $m = Guilds::membership((int) $c['ServerClusterId'], (string) $c['CharacterId']);
            if ($m === null) {
                continue;
            }
            $key = (int) $c['ServerClusterId'] . ':' . $m['guild']['id'];
            $out[$key] ??= ['server' => (int) $c['ServerClusterId'], 'guild' => $m['guild'], 'chars' => [], 'leader' => false];
            $out[$key]['chars'][] = $c;
            if ((int) ($m['member']['c'] ?? 0) >= Guilds::LEADER) {
                $out[$key]['leader'] = true;
            }
        }
        foreach ($out as &$g) {
            $g += self::state($g['server'], (string) $g['guild']['id']);
            $g['given'] = self::givenThisPeriod((int) $user['id'], $g['server'], (string) $g['guild']['id']);
            $g['mine'] = $g['last'] ? Db::get()->value('SELECT amount FROM guild_fund_gc_shares WHERE payout_id = ? AND user_id = ?', [(int) $g['last']['id'], (int) $user['id']]) : null;
            $g['donations'] = $g['leader'] ? self::donations($g['server'], (string) $g['guild']['id'], 30) : [];
        }
        unset($g);
        return array_values($out);
    }

    /** Donations of a guild, newest first (the leader and the admin see them). @return list<array> */
    public static function donations(int $server, string $league, int $limit = 50): array
    {
        if (!self::ready()) {
            return [];
        }
        return Db::get()->all('SELECT d.*, u.username FROM guild_fund_gc d LEFT JOIN user u ON u.id = d.user_id
            WHERE d.server_id = ? AND d.league_id = ? ORDER BY d.id DESC LIMIT ' . max(1, $limit), [$server, $league]);
    }

    /** Admin: the latest donations of every guild. @return list<array> */
    public static function recent(int $limit = 100): array
    {
        if (!self::ready()) {
            return [];
        }
        return Db::get()->all('SELECT d.*, u.username FROM guild_fund_gc d LEFT JOIN user u ON u.id = d.user_id ORDER BY d.id DESC LIMIT ' . max(1, $limit));
    }

    /** Admin: the latest payouts. @return list<array> */
    public static function payouts(int $limit = 50): array
    {
        if (!self::ready()) {
            return [];
        }
        return Db::get()->all('SELECT * FROM guild_fund_gc_payouts ORDER BY id DESC LIMIT ' . max(1, $limit));
    }

    /** What an account got from the funds in the last days. */
    public static function received(int $userId, int $days = 30): int
    {
        if (!self::ready()) {
            return 0;
        }
        return (int) Db::get()->value('SELECT COALESCE(SUM(s.amount), 0) FROM guild_fund_gc_shares s JOIN guild_fund_gc_payouts p ON p.id = s.payout_id
            WHERE s.user_id = ? AND p.created_at > NOW() - INTERVAL ? DAY', [$userId, $days]);
    }

    /**
     * Active characters of a guild by site account: in the guild for min_days, logged in within active_days (the
     * characters table), with an account on the site. @return array<int, int> user id => characters
     */
    public static function active(int $server, string $league): array
    {
        $g = Guilds::find($server, $league);
        $members = (array) ($g['members'] ?? []);
        if ($members === []) {
            return [];
        }
        $s = self::settings();
        $joinedBefore = time() - $s['min_days'] * 86400;
        $seenAfter = time() - $s['active_days'] * 86400;
        $ids = [];
        foreach ($members as $roleId => $m) {
            $j = (int) ($m['j'] ?? 0);
            if ($s['min_days'] === 0 || ($j > 0 && $j <= $joinedBefore)) {
                $ids[] = (string) $roleId;
            }
        }
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '?'));
            foreach (Db::get()->all("SELECT u.id, c.LastLoginTime FROM characters c JOIN user u ON u.userId = c.AccountID
                    WHERE c.ServerClusterId = ? AND c.CharacterId IN ($in)", [$server, ...$chunk]) as $r) {
                $seen = CharacterRepo::lastLogin($r['LastLoginTime']);
                if ($seen !== null && $seen >= $seenAfter) {
                    $out[(int) $r['id']] = ($out[(int) $r['id']] ?? 0) + 1;
                }
            }
        }
        return $out;
    }

    /**
     * Pays out every guild whose donations of a finished period wait: pool = those donations + the rest carried last
     * time, share = pool / active accounts (at least MIN_ACCOUNTS, else all is carried), each account gets the share in
     * B-Coins (common), the rest is carried. One run at a time (GET_LOCK). @return int payouts made
     */
    public static function settle(): int
    {
        if (!self::ready()) {
            return 0;
        }
        $db = Db::get();
        if ((int) $db->value("SELECT GET_LOCK('guild_fund_gc_settle', 0)") !== 1) {
            return 0;
        }
        $done = 0;
        try {
            try {
                self::refundLeavers(); // first: who left the guild gets the donation back, before any share is counted
                self::refundExtras();  // then: one donation per account (twin group) and period, the rest goes back
            } catch (\Throwable $e) {
                \Sam\Core\ErrorHandler::log($e);
            }
            $before = self::periodStart()->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
            foreach ($db->all('SELECT DISTINCT server_id, league_id FROM guild_fund_gc WHERE settled IS NULL AND created_at < ?', [$before]) as $g) {
                try {
                    $done += self::settleGuild((int) $g['server_id'], (string) $g['league_id'], $before) ? 1 : 0;
                } catch (\Throwable $e) {
                    \Sam\Core\ErrorHandler::log($e); // one guild never stops the others
                }
            }
        } finally {
            $db->value("SELECT RELEASE_LOCK('guild_fund_gc_settle')");
        }
        return $done;
    }

    private static function settleGuild(int $server, string $league, string $before): bool
    {
        $active = self::active($server, $league);
        $groups = self::groups(array_keys($active)); // twins together: one share, split between them
        $members = count($groups);
        if ($members < self::MIN_ACCOUNTS) {
            return false; // the donations wait (and can still go back to who leaves)
        }
        $common = Servers::common();
        $paid = Db::get()->transaction(static function (Db $db) use ($server, $league, $before, $active, $groups, $members, $common): array {
            $rows = $db->all('SELECT id, amount FROM guild_fund_gc WHERE server_id = ? AND league_id = ? AND settled IS NULL AND created_at < ? FOR UPDATE',
                [$server, $league, $before]);
            if ($rows === []) {
                return [];
            }
            $carried = (int) ($db->value('SELECT carried FROM guild_fund_gc_payouts WHERE server_id = ? AND league_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE', [$server, $league]) ?? 0);
            $pool = array_sum(array_map('intval', array_column($rows, 'amount'))) + $carried;
            $share = intdiv($pool, $members);
            $per = []; // account => amount: a group's share split equally, what does not divide is carried
            $size = [];
            foreach ($groups as $group) {
                foreach ($group as $uid) {
                    $per[$uid] = intdiv($share, count($group));
                    $size[$uid] = count($group);
                }
            }
            $rest = $pool - array_sum($per);
            if ($share === 0) {
                return []; // less than one coin each: everything waits
            }
            $db->exec('INSERT INTO guild_fund_gc_payouts (server_id, league_id, pool, members, share, carried) VALUES (?, ?, ?, ?, ?, ?)',
                [$server, $league, $pool, $members, $share, $rest]);
            $payoutId = $db->lastId();
            $ids = array_map('intval', array_column($rows, 'id'));
            $db->exec('UPDATE guild_fund_gc SET settled = ? WHERE id IN (' . implode(',', $ids) . ')', [$payoutId]);
            $out = [];
            foreach ($active as $uid => $chars) {
                $amount = $per[(int) $uid] ?? 0;
                if ($amount > 0) {
                    BalanceRepo::change($db, (int) $uid, $common, $amount);
                    $db->exec('INSERT INTO guild_fund_gc_shares (payout_id, user_id, chars, amount) VALUES (?, ?, ?, ?)', [$payoutId, (int) $uid, $chars, $amount]);
                    BonusLedger::record($db, (int) $uid, ['type' => 'bcoins', 'amount' => $amount], $common, 'GuildFundGc');
                    $out[(int) $uid] = [$amount, $share, $size[(int) $uid] ?? 1];
                }
            }
            return $out;
        });
        $name = (string) (Guilds::find($server, $league)['name'] ?? '');
        foreach ($paid as $uid => [$amount, $share, $k]) {
            Notifications::notify($uid, 'success', $k > 1 ? 'gfgc.notify_paid_split' : 'gfgc.notify_paid',
                ['n' => $amount, 'guild' => $name, 'share' => $share, 'k' => $k], '/cabinet/guild-rewards#fund');
        }
        return true;
    }

    /**
     * Gives the not yet paid donations back (G-Coins) when the donating character is no longer in that guild (the hourly
     * game export). Only while that export is fresh: a missing or old one never refunds everybody. @return int refunds
     */
    public static function refundLeavers(): int
    {
        if (!self::ready()) {
            return 0;
        }
        $db = Db::get();
        $fresh = [];
        $n = 0;
        foreach ($db->all('SELECT id, server_id, league_id, user_id, character_id, character_name, amount FROM guild_fund_gc WHERE settled IS NULL') as $r) {
            $server = (int) $r['server_id'];
            if (!($fresh[$server] ??= self::membersFresh($server))) {
                continue;
            }
            $m = Guilds::membership($server, (string) $r['character_id']);
            if ($m !== null && (string) $m['guild']['id'] === (string) $r['league_id']) {
                continue;
            }
            $done = $db->transaction(static function (Db $db) use ($r): bool {
                if ($db->exec('UPDATE guild_fund_gc SET settled = 0 WHERE id = ? AND settled IS NULL', [(int) $r['id']]) !== 1) {
                    return false; // paid out or refunded meanwhile
                }
                BalanceRepo::change($db, (int) $r['user_id'], 'goldcoins', (int) $r['amount']);
                return true;
            });
            if ($done) {
                $n++;
                $g = Guilds::find($server, (string) $r['league_id']);
                Notifications::notify((int) $r['user_id'], 'info', 'gfgc.notify_refund',
                    ['n' => (int) $r['amount'], 'guild' => (string) ($g['name'] ?? $r['league_id']), 'char' => (string) $r['character_name']], '/cabinet/guild-rewards#fund');
            }
        }
        return $n;
    }

    /**
     * One donation per account (twin group) per guild and period: of the waiting donations the first one of each stays,
     * the others go back in G-Coins (settled = 0, notification). @return int refunds
     */
    public static function refundExtras(): int
    {
        if (!self::ready()) {
            return 0;
        }
        $db = Db::get();
        $buckets = [];
        foreach ($db->all('SELECT id, server_id, league_id, user_id, amount, created_at FROM guild_fund_gc WHERE settled IS NULL ORDER BY id') as $r) {
            $buckets[$r['server_id'] . ':' . $r['league_id'] . ':' . self::periodKey((string) $r['created_at'])][] = $r;
        }
        $n = 0;
        foreach ($buckets as $rows) {
            if (count($rows) < 2) {
                continue;
            }
            $groupOf = [];
            foreach (self::groups(array_column($rows, 'user_id')) as $i => $group) {
                foreach ($group as $uid) {
                    $groupOf[$uid] = $i;
                }
            }
            $kept = [];
            foreach ($rows as $r) {
                $grp = $groupOf[(int) $r['user_id']];
                if (!isset($kept[$grp])) {
                    $kept[$grp] = true; // the first donation of the account (group) this period stays
                    continue;
                }
                $done = $db->transaction(static function (Db $db) use ($r): bool {
                    if ($db->exec('UPDATE guild_fund_gc SET settled = 0 WHERE id = ? AND settled IS NULL', [(int) $r['id']]) !== 1) {
                        return false;
                    }
                    BalanceRepo::change($db, (int) $r['user_id'], 'goldcoins', (int) $r['amount']);
                    return true;
                });
                if ($done) {
                    $n++;
                    $g = Guilds::find((int) $r['server_id'], (string) $r['league_id']);
                    Notifications::notify((int) $r['user_id'], 'info', 'gfgc.notify_refund_once',
                        ['n' => (int) $r['amount'], 'guild' => (string) ($g['name'] ?? $r['league_id'])], '/cabinet/guild-rewards#fund');
                }
            }
        }
        return $n;
    }

    /** The period a donation time (DB time) belongs to: its start day in site time. */
    private static function periodKey(string $created): string
    {
        $t = (new DateTimeImmutable($created))->setTimezone(app_tz());
        return (self::period() === 'daily' ? $t : $t->modify('monday this week'))->format('Y-m-d');
    }

    /** Not refunded donations of an account to a guild in the current period. */
    private static function own(Db $db, int $userId, int $server, string $league): int
    {
        $since = self::periodStart()->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        return (int) $db->value('SELECT COUNT(*) FROM guild_fund_gc WHERE user_id = ? AND server_id = ? AND league_id = ? AND created_at >= ?
            AND (settled IS NULL OR settled > 0)', [$userId, $server, $league, $since]);
    }

    /** Has the account — or a twin of it — already given to this guild in the current period? */
    public static function givenThisPeriod(int $userId, int $server, string $league): bool
    {
        if (!self::ready()) {
            return false;
        }
        $db = Db::get();
        if (self::own($db, $userId, $server, $league) > 0) {
            return true;
        }
        $since = self::periodStart()->setTimezone(new \DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
        $others = array_map('intval', array_column($db->all('SELECT DISTINCT user_id FROM guild_fund_gc WHERE server_id = ? AND league_id = ?
            AND created_at >= ? AND (settled IS NULL OR settled > 0) AND user_id <> ?', [$server, $league, $since, $userId]), 'user_id'));
        if ($others === []) {
            return false;
        }
        foreach (self::groups([$userId, ...$others]) as $group) {
            if (in_array($userId, $group, true)) {
                return count($group) > 1;
            }
        }
        return false;
    }

    /** The guild members of a server came with the game export of the last hours (refunds trust only that). */
    private static function membersFresh(int $server): bool
    {
        $s = Guilds::status($server);
        return $s['members'] > 0 && $s['members_at'] > time() - 6 * 3600 && $s['at'] > time() - 6 * 3600;
    }

    /** 'wait' | 'paid' | 'refunded' of a donation row. */
    public static function stateOf(array $d): string
    {
        return $d['settled'] === null ? 'wait' : ((int) $d['settled'] === 0 ? 'refunded' : 'paid');
    }

    /**
     * Twins: the accounts grouped by logins from the same IP + device (or IP) within twin_days; keys shared by more
     * than twin_ip_max accounts on the whole site are public ones and link nobody. @param list<int> $ids
     * @return list<list<int>> groups (single accounts too)
     */
    public static function groups(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $s = self::settings();
        if ($s['twin_mode'] === 'off' || count($ids) < 2) {
            return array_map(static fn (int $id): array => [$id], $ids);
        }
        $db = Db::get();
        $key = $s['twin_mode'] === 'ip' ? 'ip_address' : "CONCAT(ip_address, '|', COALESCE(user_agent, ''))";
        $where = "login_time > NOW() - INTERVAL {$s['twin_days']} DAY AND ip_address NOT IN ('', 'unknown')";
        $free = self::notTwins(); // admin: «не твін» — never linked, a full share
        $byKey = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ($db->all("SELECT DISTINCT user_id, $key AS k FROM login_history WHERE $where AND user_id IN ("
                    . implode(',', array_fill(0, count($chunk), '?')) . ')', $chunk) as $r) {
                if (!isset($free[(int) $r['user_id']])) {
                    $byKey[(string) $r['k']][(int) $r['user_id']] = true;
                }
            }
        }
        $byKey = array_filter($byKey, static fn (array $u): bool => count($u) > 1);
        if ($byKey !== []) { // drop public keys: used by too many accounts on the whole site
            foreach (array_chunk(array_keys($byKey), 300, false) as $chunk) {
                foreach ($db->all("SELECT $key AS k, COUNT(DISTINCT user_id) AS n FROM login_history WHERE $where AND $key IN ("
                        . implode(',', array_fill(0, count($chunk), '?')) . ") GROUP BY k", array_map('strval', $chunk)) as $r) {
                    if ((int) $r['n'] > $s['twin_ip_max']) {
                        unset($byKey[(string) $r['k']]);
                    }
                }
            }
        }
        // Links chain on purpose (A~B on one address, B~C on another): one player's twins use several devices and
        // addresses (14.12: the farms of the first payouts were caught only this way). Strangers caught in a chain:
        // the admin marks them «не твін» (notTwins).
        $parent = array_combine($ids, $ids);
        $find = static function (int $x) use (&$parent): int {
            while ($parent[$x] !== $x) {
                $x = $parent[$x] = $parent[$parent[$x]];
            }
            return $x;
        };
        foreach ($byKey as $users) {
            $users = array_keys($users);
            foreach ($users as $u) {
                $parent[$find($u)] = $find($users[0]);
            }
        }
        $out = [];
        foreach ($ids as $id) {
            $out[$find($id)][] = $id;
        }
        // Safety net (twin_group_max, 0 = off): a group bigger than that is taken as a shared network and links nobody.
        $res = [];
        foreach ($out as $group) {
            if ($s['twin_group_max'] > 0 && count($group) > $s['twin_group_max']) {
                foreach ($group as $id) {
                    $res[] = [$id];
                }
            } else {
                $res[] = $group;
            }
        }
        return $res;
    }

    /**
     * Admin: twin groups (2+ accounts) among the active members of the guilds whose fund has donations waiting.
     * @return list<array{server: int, league: string, name: string, groups: list<list<array{id: int, username: string}>>}>
     */
    public static function linked(): array
    {
        if (!self::ready() || self::settings()['twin_mode'] === 'off') {
            return [];
        }
        $db = Db::get();
        $out = [];
        foreach ($db->all('SELECT DISTINCT server_id, league_id FROM guild_fund_gc WHERE settled IS NULL') as $g) {
            $groups = array_values(array_filter(self::groups(array_keys(self::active((int) $g['server_id'], (string) $g['league_id']))), static fn (array $x): bool => count($x) > 1));
            if ($groups === []) {
                continue;
            }
            $names = [];
            foreach ($db->all('SELECT id, username FROM user WHERE id IN (' . implode(',', array_map('intval', array_merge(...$groups))) . ')') as $u) {
                $names[(int) $u['id']] = (string) $u['username'];
            }
            $out[] = ['server' => (int) $g['server_id'], 'league' => (string) $g['league_id'],
                'name' => (string) (Guilds::find((int) $g['server_id'], (string) $g['league_id'])['name'] ?? $g['league_id']),
                'groups' => array_map(static fn (array $x): array => array_map(static fn (int $id): array => ['id' => $id, 'username' => $names[$id] ?? '#' . $id], $x), $groups)];
        }
        return $out;
    }

    /** Accounts the admin marked «не твін»: never linked. @return array<int, array{reason: string, by: string, at: int}> */
    public static function notTwins(): array
    {
        $d = json_decode((string) @file_get_contents(self::notTwinsFile()), true);
        $out = [];
        foreach (is_array($d) ? $d : [] as $id => $v) {
            $out[(int) $id] = ['reason' => (string) ($v['reason'] ?? ''), 'by' => (string) ($v['by'] ?? ''), 'at' => (int) ($v['at'] ?? 0)];
        }
        return $out;
    }

    /** Admin: mark (reason given) or unmark (reason null) an account as «не твін». */
    public static function setNotTwin(int $userId, ?string $reason, string $by): void
    {
        $fh = @fopen(self::notTwinsFile(), 'c+');
        if ($fh === false) {
            $dir = dirname(self::notTwinsFile());
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
                throw new RuntimeException('Cannot create ' . $dir);
            }
            $fh = @fopen(self::notTwinsFile(), 'c+');
            if ($fh === false) {
                throw new RuntimeException('Cannot write ' . self::notTwinsFile());
            }
        }
        try {
            flock($fh, LOCK_EX);
            $d = json_decode((string) stream_get_contents($fh), true);
            $d = is_array($d) ? $d : [];
            if ($reason === null) {
                unset($d[(string) $userId]);
            } else {
                $d[(string) $userId] = ['reason' => mb_substr($reason, 0, 300), 'by' => $by, 'at' => time()];
            }
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private static function notTwinsFile(): string
    {
        return BASE_PATH . '/storage/data/guild_fund_gc_not_twins.json';
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/guild_fund_gc.json';
    }
}
