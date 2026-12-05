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
 * G-Coins into their guild's fund (final); at the end of each period they become B-Coins (1 GC = 1 BC, the common
 * B-Coins only: the wallets of new servers are never touched) split equally between the guild's active accounts — an
 * account with a character in the guild for at least min_days that logged in during the last active_days. One share per
 * account however many of its characters are there, straight to its balance (no claim). A payout needs at least
 * MIN_ACCOUNTS different active accounts (else one player could turn their own G-Coins into B-Coins through a one-man
 * guild); until then, and for what does not divide evenly, the pool waits for the next payout.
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

    /** @return array{on: bool, min_days: int, active_days: int, min_amount: int, max_amount: int} */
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
            'min_amount' => $num('min_amount', 1, self::MAX_AMOUNT), 'max_amount' => $num('max_amount', 1, self::MAX_AMOUNT)];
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
     * Throws GuildRewardException: off, character, guild, amount, not_enough_funds (BalanceException).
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
        $name = (string) ($m['member']['n'] ?? '') !== '' ? (string) $m['member']['n'] : char_name($char);
        Db::get()->transaction(static function (Db $db) use ($userId, $server, $m, $char, $name, $amount): void {
            BalanceRepo::change($db, $userId, 'goldcoins', -$amount); // checks the balance and its signature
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
        return ['waiting' => $waiting, 'carried' => (int) ($last['carried'] ?? 0), 'last' => $last, 'active' => count(self::active($server, $league)), 'next' => self::nextPayout()];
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
        $members = count($active); // accounts: one share each
        $common = Servers::common();
        $paid = Db::get()->transaction(static function (Db $db) use ($server, $league, $before, $active, $members, $common): array {
            $rows = $db->all('SELECT id, amount FROM guild_fund_gc WHERE server_id = ? AND league_id = ? AND settled IS NULL AND created_at < ? FOR UPDATE',
                [$server, $league, $before]);
            if ($rows === []) {
                return [];
            }
            $carried = (int) ($db->value('SELECT carried FROM guild_fund_gc_payouts WHERE server_id = ? AND league_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE', [$server, $league]) ?? 0);
            $pool = array_sum(array_map('intval', array_column($rows, 'amount'))) + $carried;
            $share = $members >= self::MIN_ACCOUNTS ? intdiv($pool, $members) : 0;
            $rest = $pool - $share * $members;
            $db->exec('INSERT INTO guild_fund_gc_payouts (server_id, league_id, pool, members, share, carried) VALUES (?, ?, ?, ?, ?, ?)',
                [$server, $league, $pool, $share > 0 ? $members : 0, $share, $share > 0 ? $rest : $pool]);
            $payoutId = $db->lastId();
            $ids = array_map('intval', array_column($rows, 'id'));
            $db->exec('UPDATE guild_fund_gc SET settled = ? WHERE id IN (' . implode(',', $ids) . ')', [$payoutId]);
            $out = [];
            if ($share > 0) {
                foreach ($active as $uid => $chars) {
                    $amount = $share;
                    BalanceRepo::change($db, (int) $uid, $common, $amount);
                    $db->exec('INSERT INTO guild_fund_gc_shares (payout_id, user_id, chars, amount) VALUES (?, ?, ?, ?)', [$payoutId, (int) $uid, $chars, $amount]);
                    BonusLedger::record($db, (int) $uid, ['type' => 'bcoins', 'amount' => $amount], $common, 'GuildFundGc');
                    $out[(int) $uid] = $amount;
                }
            }
            return $out;
        });
        $name = (string) (Guilds::find($server, $league)['name'] ?? '');
        foreach ($paid as $uid => $amount) {
            Notifications::notify($uid, 'success', 'gfgc.notify_paid', ['n' => $amount, 'guild' => $name], '/cabinet/guild-rewards#fund');
        }
        return true;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/guild_fund_gc.json';
    }
}
