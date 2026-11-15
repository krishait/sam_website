<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;

/**
 * Bonus for a video or a post advertising the server in a social network. The player sends the link (platform, URL,
 * optional comment) in Кабінет → Друзі → «Бонус за пост»; an admin or a moderator with the «social» section checks it in
 * Admin → Пости в соцмережах and approves it (the rewards set there are given at once, through VipRewards::grant like
 * every site reward) or rejects it with a reason. The player gets a notification either way.
 *
 * Limits: one submission per link (ever, normalized: no scheme, www, fragment or trailing slash); per account at most
 * `limit` submissions that are not rejected in the current day / ISO week / month. Only the platforms switched on are
 * offered, and a link must be on that platform's site (any https link for «other»).
 * Table: sql_social_posts.sql. Settings: storage/data/social_bonus.json.
 */
final class SocialBonus
{
    public const MAX_REWARDS = 3;
    /** platform => [label, hosts the link must be on ([] = any)] */
    public const PLATFORMS = [
        'youtube' => ['YouTube', ['youtube.com', 'youtu.be']],
        'tiktok' => ['TikTok', ['tiktok.com']],
        'instagram' => ['Instagram', ['instagram.com']],
        'facebook' => ['Facebook', ['facebook.com', 'fb.watch']],
        'telegram' => ['Telegram', ['t.me', 'telegram.me']],
        'x' => ['X (Twitter)', ['x.com', 'twitter.com']],
        'twitch' => ['Twitch', ['twitch.tv']],
        'other' => ['', []],
    ];
    public const PERIODS = ['day', 'week', 'month'];

    private static ?array $settings = null;

    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $platforms = array_values(array_intersect(array_keys(self::PLATFORMS), (array) ($s['platforms'] ?? ['youtube', 'tiktok', 'instagram', 'facebook', 'telegram'])));
            self::$settings = [
                'on' => !empty($s['on']),
                'platforms' => $platforms,
                'limit' => max(1, (int) ($s['limit'] ?? 1)),
                'period' => in_array($s['period'] ?? '', self::PERIODS, true) ? (string) $s['period'] : 'week',
                'rewards' => array_values(array_filter((array) ($s['rewards'] ?? []), 'is_array')),
                'text' => is_array($s['text'] ?? null) ? array_map('strval', $s['text']) : [],
            ];
        }
        return self::$settings;
    }

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'social_posts'") !== null;
    }

    public static function enabled(): bool
    {
        $s = self::settings();
        return $s['on'] && $s['platforms'] !== [] && $s['rewards'] !== [] && self::ready();
    }

    public static function platformLabel(string $p): string
    {
        return $p === 'other' ? t('sbonus.other') : (self::PLATFORMS[$p][0] ?? $p);
    }

    /** The admin's extra text for players in the visitor's language (falls back to Ukrainian). */
    public static function text(): string
    {
        $t = self::settings()['text'];
        return trim((string) ($t[\Sam\Core\Lang::locale()] ?? $t['uk'] ?? ''));
    }

    /** Start of the current limit period (site time). */
    public static function periodStart(?int $now = null): int
    {
        $d = (new \DateTimeImmutable('@' . ($now ?? time())))->setTimezone(app_tz());
        return match (self::settings()['period']) {
            'day' => $d->setTime(0, 0)->getTimestamp(),
            'month' => $d->modify('first day of this month')->setTime(0, 0)->getTimestamp(),
            default => $d->modify('monday this week')->setTime(0, 0)->getTimestamp(),
        };
    }

    /** Submissions of the account in this period that count against the limit (pending + approved). */
    public static function usedNow(int $userId): int
    {
        return (int) Db::get()->value("SELECT COUNT(*) FROM social_posts WHERE user_id = ? AND status <> 'rejected' AND created_at >= ?",
            [$userId, date('Y-m-d H:i:s', self::periodStart())]);
    }

    /** "youtube.com/watch?v=abc" - the same post written differently gives the same key. Null: not an http(s) link. */
    public static function normalize(string $url): ?array
    {
        $url = trim($url);
        if (mb_strlen($url) > 500 || !preg_match('~^https?://~i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        $p = parse_url($url);
        $host = strtolower((string) ($p['host'] ?? ''));
        if ($host === '' || !str_contains($host, '.')) {
            return null;
        }
        $host = preg_replace('~^(www\.|m\.|mobile\.)~', '', $host);
        $path = rtrim((string) ($p['path'] ?? ''), '/');
        $query = '';
        if (isset($p['query'])) {
            parse_str($p['query'], $q);
            // Tracking parameters are not part of the post.
            $q = array_filter($q, static fn ($k) => !preg_match('~^(utm_|si$|igsh|fbclid|feature$|t$|s$|share)~i', (string) $k), ARRAY_FILTER_USE_KEY);
            $q = array_map(static fn ($v) => is_string($v) ? rtrim($v, '/') : $v, $q);
            ksort($q);
            $query = $q ? '?' . http_build_query($q) : '';
        }
        return ['host' => $host, 'key' => $host . $path . $query];
    }

    /** Throws SocialBonusException (lang key suffix social.err_*). */
    public static function submit(array $user, string $platform, string $url, string $comment): void
    {
        $s = self::settings();
        if (!self::enabled()) {
            throw new SocialBonusException('off');
        }
        if (!in_array($platform, $s['platforms'], true)) {
            throw new SocialBonusException('platform');
        }
        $n = self::normalize($url) ?? throw new SocialBonusException('url');
        $hosts = self::PLATFORMS[$platform][1];
        if ($hosts !== [] && !array_filter($hosts, static fn ($h) => $n['host'] === $h || str_ends_with($n['host'], '.' . $h))) {
            throw new SocialBonusException('host');
        }
        $userId = (int) $user['id'];
        $db = Db::get();
        $db->transaction(static function (Db $db) use ($userId, $platform, $url, $comment, $n, $s): void {
            // Per account: lock its rows so two quick sends cannot both pass the limit.
            $db->all('SELECT id FROM social_posts WHERE user_id = ? FOR UPDATE', [$userId]);
            if (self::usedNow($userId) >= $s['limit']) {
                throw new SocialBonusException('limit');
            }
            try {
                $db->exec('INSERT INTO social_posts (user_id, platform, url, url_hash, comment) VALUES (?, ?, ?, ?, ?)',
                    [$userId, $platform, trim($url), sha1($n['key']), mb_substr(trim($comment), 0, 500)]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new SocialBonusException('duplicate');
                }
                throw $e;
            }
        });
    }

    /** @return list<array> the account's submissions, newest first */
    public static function mine(int $userId): array
    {
        return Db::get()->all('SELECT * FROM social_posts WHERE user_id = ? ORDER BY id DESC LIMIT 30', [$userId]);
    }

    /** Admin list: one status (pending first by default), with the author's name. */
    public static function list(string $status, int $limit = 100): array
    {
        $status = in_array($status, ['pending', 'approved', 'rejected'], true) ? $status : 'pending';
        return Db::get()->all(
            'SELECT p.*, u.username, u.realName, r.username AS reviewer FROM social_posts p JOIN user u ON u.id = p.user_id
               LEFT JOIN user r ON r.id = p.reviewer_id WHERE p.status = ? ORDER BY p.id ' . ($status === 'pending' ? 'ASC' : 'DESC') . ' LIMIT ' . max(1, $limit),
            [$status]);
    }

    /** @return array<string, int> status => count */
    public static function counts(): array
    {
        return array_map('intval', array_column(Db::get()->all('SELECT status, COUNT(*) AS n FROM social_posts GROUP BY status'), 'n', 'status'));
    }

    /**
     * Approve (rewards given once) or reject (with a reason). Only a pending one; a second click does nothing.
     * Throws SocialBonusException: not_pending, reason. @return array the post
     */
    public static function review(int $id, int $reviewerId, bool $approve, string $reason = ''): array
    {
        $reason = mb_substr(trim($reason), 0, 300);
        if (!$approve && $reason === '') {
            throw new SocialBonusException('reason');
        }
        $rewards = self::settings()['rewards'];
        $post = Db::get()->transaction(static function (Db $db) use ($id, $reviewerId, $approve, $reason, $rewards): array {
            $p = $db->one("SELECT * FROM social_posts WHERE id = ? AND status = 'pending' FOR UPDATE", [$id]) ?? throw new SocialBonusException('not_pending');
            \Sam\Admin\ModPerms::denySelf([(int) $p['user_id']]); // a moderator never approves his own post
            $db->exec('UPDATE social_posts SET status = ?, reason = ?, rewards = ?, reviewer_id = ?, reviewed_at = NOW() WHERE id = ?',
                [$approve ? 'approved' : 'rejected', $reason, $approve ? json_encode($rewards) : '', $reviewerId, $id]);
            if ($approve) {
                VipRewards::grant($db, (int) $p['user_id'], $rewards);
            }
            return $p;
        });
        if ($approve) {
            Notifications::notify((int) $post['user_id'], 'success', 'sbonus.notify_ok',
                ['reward' => implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $rewards))], '/cabinet/social');
        } else {
            Notifications::notify((int) $post['user_id'], 'error', 'sbonus.notify_no', ['reason' => $reason], '/cabinet/social');
        }
        return $post;
    }

    /** Admin form → social_bonus.json. @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $rewards = [];
        foreach (array_slice(array_values(array_filter((array) ($in['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
            $reward = BattlePass::reward($r, $bad, t('sbonus.reward'), 1);
            if ($reward !== null) {
                $rewards[] = $reward;
            }
        }
        $text = [];
        foreach (['uk', 'en', 'ru'] as $l) {
            $text[$l] = mb_substr(trim((string) ($in['text'][$l] ?? '')), 0, 1000);
        }
        $data = [
            'on' => !empty($in['on']),
            'platforms' => array_values(array_intersect(array_keys(self::PLATFORMS), (array) ($in['platforms'] ?? []))),
            'limit' => (int) ($in['limit'] ?? 1),
            'period' => (string) ($in['period'] ?? 'week'),
            'rewards' => $rewards,
            'text' => $text,
        ];
        if ($data['limit'] < 1 || $data['limit'] > 100) {
            $bad[] = t('sbonus.limit');
        }
        if (!in_array($data['period'], self::PERIODS, true)) {
            $bad[] = t('sbonus.period');
        }
        if ($data['on'] && ($data['platforms'] === [] || $rewards === [])) {
            $bad[] = t('sbonus.need_platform_reward');
        }
        if ($bad) {
            return $bad;
        }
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

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/social_bonus.json';
    }
}
