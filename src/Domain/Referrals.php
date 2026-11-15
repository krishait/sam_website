<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Core\Request;
use Sam\Repo\CharacterRepo;
use Sam\Repo\UserRepo;

/**
 * Referrals "invite a friend" (cabinet → Запроси друга, Admin → Запрошення). Every account has a link /r/{code}; a visit
 * keeps the inviter in a cookie for COOKIE_DAYS and the account registered with it (form or social login) becomes the
 * inviter's friend (attach()). When one of the friend's characters reaches `level` (hourly role import), the inviter and the
 * friend each claim their rewards (like the VIP gifts), once per friend and side. Abuse checks: never oneself, a friend
 * that registered from an IP the inviter logged in from is marked suspicious and gives nothing, and the inviter claims at
 * most `monthly` friends' rewards in 30 days. Tables: sql_referrals.sql. Settings: storage/data/referrals.json.
 *
 * Share of purchases (share_on, sql_referral_share.sql): when an invited friend buys G-Coins (any payment method), the
 * inviter gets percent() of the paid amount on top, in the crediting transaction: the friend keeps everything he bought.
 * The percent starts at share_base and grows by share_step for every share_per friends (not suspicious) up to share_max.
 * Counted from the paid coins only (not the x2 bonus), written as a payments row (referral_share, "<payment>:ref":
 * not a payment for VIP / ratings / giveaway / finances) and in referral_earnings (per friend), once per payment.
 * Suspicious friends (same IP, or marked by an admin) bring nothing.
 */
final class Referrals
{
    public const COOKIE = 'sam3_ref';
    private const COOKIE_DAYS = 30;
    public const MAX_REWARDS = 2;
    public const SHARE_ACTION = 'referral_share';

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('referrals', 'referral_claims')"
        ) == 2;
    }

    public static function enabled(): bool
    {
        $s = self::settings();
        return self::ready() && $s['on'] && ($s['referrer'] !== [] || $s['friend'] !== [] || self::shareOn());
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{on: bool, level: int, monthly: int, referrer: list<array>, friend: list<array>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            self::$settings = [
                'on' => (bool) ($s['on'] ?? false),
                'level' => max(1, (int) ($s['level'] ?? 50)),
                'monthly' => max(1, (int) ($s['monthly'] ?? 10)),
                'referrer' => array_values(array_filter((array) ($s['referrer'] ?? []), 'is_array')),
                'friend' => array_values(array_filter((array) ($s['friend'] ?? []), 'is_array')),
                'share_on' => (bool) ($s['share_on'] ?? false),
                'share_base' => (float) ($s['share_base'] ?? 5),
                'share_step' => (float) ($s['share_step'] ?? 1),
                'share_per' => max(1, (int) ($s['share_per'] ?? 5)),
                'share_max' => (float) ($s['share_max'] ?? 15),
            ];
        }
        return self::$settings;
    }

    /** @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $data = ['on' => !empty($in['on']), 'level' => (int) ($in['level'] ?? 0), 'monthly' => (int) ($in['monthly'] ?? 0), 'referrer' => [], 'friend' => [],
            'share_on' => !empty($in['share_on']), 'share_base' => round((float) ($in['share_base'] ?? 5), 2), 'share_step' => round((float) ($in['share_step'] ?? 1), 2),
            'share_per' => (int) ($in['share_per'] ?? 5), 'share_max' => round((float) ($in['share_max'] ?? 15), 2)];
        if ($data['share_base'] < 0 || $data['share_max'] > 50 || $data['share_base'] > $data['share_max'] || $data['share_step'] < 0 || $data['share_per'] < 1 || $data['share_per'] > 1000) {
            $bad[] = t('ref.share');
        }
        if ($data['level'] < 1 || $data['level'] > 1000) {
            $bad[] = t('ref.level');
        }
        if ($data['monthly'] < 1 || $data['monthly'] > 1000) {
            $bad[] = t('ref.monthly');
        }
        foreach (['referrer', 'friend'] as $side) {
            foreach (array_slice(array_values(array_filter((array) ($in[$side] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                $reward = BattlePass::reward($r, $bad, t('ref.side_' . $side), 1);
                if ($reward !== null) {
                    $data[$side][] = $reward;
                }
            }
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

    public static function shareReady(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'referral_earnings'") !== null;
    }

    public static function shareOn(): bool
    {
        return self::settings()['share_on'] && self::shareReady() && self::ready();
    }

    /** Friends that count for the percent: invited and not suspicious. */
    public static function goodFriends(int $referrerId): int
    {
        return (int) Db::get()->value('SELECT COUNT(*) FROM referrals WHERE referrer_id = ? AND suspicious = 0', [$referrerId]);
    }

    /** The inviter's percent for this many friends: base + step per «per» friends, at most max. */
    public static function percent(int $friends): float
    {
        $s = self::settings();
        return min($s['share_max'], $s['share_base'] + intdiv(max(0, $friends), $s['share_per']) * $s['share_step']);
    }

    /**
     * Inside TopUp::credit's transaction: the inviter's share of a friend's purchase ($coins paid, not the x2 bonus).
     * Nothing when off, no inviter, suspicious, or below 1 coin. The payment id is credited once, so this runs once.
     */
    public static function shareInTx(Db $db, int $friendId, int $coins, string $paymentId): int
    {
        if ($coins <= 0 || !self::shareOn()) {
            return 0;
        }
        $r = $db->one('SELECT r.referrer_id, r.suspicious, u.username FROM referrals r JOIN user u ON u.id = r.referrer_id WHERE r.referred_id = ?', [$friendId]);
        if ($r === null || (int) $r['suspicious'] === 1 || (int) $r['referrer_id'] === $friendId) {
            return 0;
        }
        $referrer = (int) $r['referrer_id'];
        $pct = self::percent(self::goodFriends($referrer));
        $amount = (int) floor($coins * $pct / 100);
        if ($amount < 1) {
            return 0;
        }
        $order = mb_substr($paymentId, 0, 95) . ':ref';
        $db->exec('INSERT INTO referral_earnings (payment_order, referrer_id, referred_id, paid, percent, amount) VALUES (?, ?, ?, ?, ?, ?)',
            [$order, $referrer, $friendId, $coins, $pct, $amount]);
        \Sam\Repo\BalanceRepo::change($db, $referrer, 'goldcoins', $amount);
        $db->exec('INSERT INTO payments (user_id, username, amount, action, order_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
            [$referrer, (string) $r['username'], $amount, self::SHARE_ACTION, $order]);
        return $amount;
    }

    /** G-Coins the inviter got from each friend's purchases. @return array<int, int> friend id => coins */
    public static function earnedByFriend(int $referrerId): array
    {
        if (!self::shareReady()) {
            return [];
        }
        return array_map('intval', array_column(Db::get()->all('SELECT referred_id, SUM(amount) s FROM referral_earnings WHERE referrer_id = ? GROUP BY referred_id', [$referrerId]), 's', 'referred_id'));
    }

    /** The account's code in its link: the id, base 36, with a short check so codes cannot be walked. */
    public static function code(int $userId): string
    {
        return base_convert((string) $userId, 10, 36) . '-' . substr(hash_hmac('sha256', (string) $userId, self::key()), 0, 6);
    }

    /** The inviter of a code, or null. */
    public static function referrerOf(string $code): ?int
    {
        if (!preg_match('/^([0-9a-z]{1,10})-([0-9a-f]{6})$/', $code, $m)) {
            return null;
        }
        $id = (int) base_convert($m[1], 36, 10);
        return $id > 0 && hash_equals(substr(hash_hmac('sha256', (string) $id, self::key()), 0, 6), $m[2]) ? $id : null;
    }

    /** /r/{code}: keeps the inviter in a cookie (not for a logged-in visitor). */
    public static function remember(Request $request, string $code): void
    {
        if (self::referrerOf($code) !== null) {
            setcookie(self::COOKIE, $code, ['expires' => time() + self::COOKIE_DAYS * 86400, 'path' => '/', 'secure' => $request->isSecure(), 'httponly' => true, 'samesite' => 'Lax']);
        }
    }

    /** After an account is created: links it to the inviter of the cookie. Never throws. */
    public static function attach(int $newUserId, ?Request $request): void
    {
        $code = (string) ($_COOKIE[self::COOKIE] ?? '');
        if ($code === '' || !self::enabled()) {
            return;
        }
        try {
            $referrer = self::referrerOf($code);
            if ($referrer === null || $referrer === $newUserId || UserRepo::find($referrer) === null) {
                return;
            }
            $ip = $request?->ip() ?? '';
            Db::get()->exec('INSERT IGNORE INTO referrals (referred_id, referrer_id, ip, suspicious) VALUES (?, ?, ?, ?)',
                [$newUserId, $referrer, mb_substr($ip, 0, 45), $ip !== '' && UserRepo::knownIp($referrer, $ip) ? 1 : 0]);
            setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => '/']);
            Notifications::notify($referrer, 'info', 'ref.notify_joined', [], '/cabinet/referrals');
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
        }
    }

    /**
     * The account's side of things: its link, the friends it invited (best level, claimed) and who invited it.
     * @return array{link: string, friends: list<array>, invitedBy: ?array, used: int}
     */
    public static function overview(array $user): array
    {
        $db = Db::get();
        $userId = (int) $user['id'];
        $friends = [];
        foreach ($db->all('SELECT r.*, u.username, u.realName, u.userId FROM referrals r JOIN user u ON u.id = r.referred_id WHERE r.referrer_id = ? ORDER BY r.created_at DESC', [$userId]) as $r) {
            $friends[] = $r + ['level' => self::bestLevel((string) $r['userId']), 'claimed' => self::claimedAt((int) $r['referred_id'], 'referrer')];
        }
        $by = $db->one('SELECT r.*, u.username, u.realName FROM referrals r JOIN user u ON u.id = r.referrer_id WHERE r.referred_id = ?', [$userId]);
        if ($by !== null) {
            $by += ['level' => self::bestLevel((string) $user['userId']), 'claimed' => self::claimedAt($userId, 'friend')];
        }
        return ['link' => self::code($userId), 'friends' => $friends, 'invitedBy' => $by, 'used' => self::usedThisMonth($userId)];
    }

    /**
     * Claims the reward for a friend (the inviter: $referredId = the friend) or for being invited (the friend: its own id).
     * Throws ReferralException: off, gone, level, suspicious, monthly, claimed. @return list<array> rewards
     */
    public static function claim(array $user, int $referredId): array
    {
        if (!self::enabled()) {
            throw new ReferralException('off');
        }
        $s = self::settings();
        $userId = (int) $user['id'];
        $r = Db::get()->one('SELECT r.*, u.userId FROM referrals r JOIN user u ON u.id = r.referred_id WHERE r.referred_id = ? AND (r.referrer_id = ? OR r.referred_id = ?)',
            [$referredId, $userId, $userId]);
        if ($r === null) {
            throw new ReferralException('gone');
        }
        $side = (int) $r['referred_id'] === $userId ? 'friend' : 'referrer';
        if ((int) $r['suspicious'] === 1) {
            throw new ReferralException('suspicious');
        }
        if (self::bestLevel((string) $r['userId']) < $s['level']) {
            throw new ReferralException('level');
        }
        $rewards = $s[$side];
        Db::get()->transaction(static function (Db $db) use ($referredId, $side, $userId, $rewards, $s): void {
            if ($side === 'referrer') {
                $db->one('SELECT id FROM user WHERE id = ? FOR UPDATE', [$userId]); // the monthly count below, one claim at a time
                if (self::usedThisMonth($userId) >= $s['monthly']) {
                    throw new ReferralException('monthly');
                }
            }
            try {
                $db->exec('INSERT INTO referral_claims (referred_id, side, user_id) VALUES (?, ?, ?)', [$referredId, $side, $userId]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new ReferralException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $rewards);
        });
        return $rewards;
    }

    /** Invited accounts, newest first (admin). @return list<array> */
    public static function list(int $limit = 200): array
    {
        if (!self::ready()) {
            return [];
        }
        $rows = Db::get()->all(
            'SELECT r.*, a.username AS referrer_login, b.username AS friend_login, b.userId AS friend_account,
                    (SELECT COUNT(*) FROM referral_claims c WHERE c.referred_id = r.referred_id) AS claims
               FROM referrals r LEFT JOIN user a ON a.id = r.referrer_id LEFT JOIN user b ON b.id = r.referred_id
              ORDER BY r.created_at DESC LIMIT ' . max(1, $limit));
        foreach ($rows as &$r) {
            $r['level'] = self::bestLevel((string) $r['friend_account']);
        }
        return $rows;
    }

    /** Marks / unmarks an invited account as suspicious (admin). */
    public static function setSuspicious(int $referredId, bool $on): void
    {
        Db::get()->exec('UPDATE referrals SET suspicious = ? WHERE referred_id = ?', [$on ? 1 : 0, $referredId]);
    }

    private static function bestLevel(string $accountId): int
    {
        return max([0, ...array_map(static fn ($c) => (int) ($c['HostPlayerLevel'] ?: $c['Level']), CharacterRepo::forAccount($accountId))]);
    }

    private static function claimedAt(int $referredId, string $side): ?string
    {
        $v = Db::get()->value('SELECT claimed_at FROM referral_claims WHERE referred_id = ? AND side = ?', [$referredId, $side]);
        return $v === null ? null : (string) $v;
    }

    private static function usedThisMonth(int $userId): int
    {
        return (int) Db::get()->value("SELECT COUNT(*) FROM referral_claims WHERE user_id = ? AND side = 'referrer' AND claimed_at >= ?",
            [$userId, date('Y-m-d H:i:s', time() - 30 * 86400)]);
    }

    /** A per-site key for the link check, derived from the balance secret (which never changes), so links stay valid. */
    private static function key(): string
    {
        return hash_hmac('sha256', 'referral-links', (string) \Sam\Core\Config::get('security.balance_secret', 'sam3'));
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/referrals.json';
    }
}
