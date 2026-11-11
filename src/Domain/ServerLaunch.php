<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Repo\InventoryRepo;

/**
 * New server launch (Admin → Новий сервер): a home page banner (compact in the cabinet) with a countdown, pre-registration
 * before the launch and a bonus after it.
 *
 * Campaigns are rows of launch_campaigns (history is kept, one is active). Before launch_at a logged-in account with a
 * confirmed email, not banned, pre-registers once (launch_preregs). From launch_at until claim_until (or until the admin
 * turns the campaign off) the banner says the server is open and a pre-registered account takes its bonus once: coins
 * and premium as usual, items into an inventory stack bound to the target server ("free@<server>", InventoryRepo), so
 * they can only be sent to characters there. With no target server yet the claim waits.
 * At launch every pre-registered account gets a site notification (and an email when the admin ticked it): cron/launch.php,
 * plus small batches from page views in case cron does not run (site notifications only).
 * Tables: sql_server_launch.sql. Banner images: public/uploads/launch/.
 */
final class ServerLaunch
{
    public const MAX_REWARDS = 5;
    public const IMAGE_DIR = '/uploads/launch';
    public const IMAGE_MAX = 8 * 1024 * 1024;
    /** Pre-registrations from one IP in a campaign from which the admin list flags them. */
    public const IP_FLAG = 3;
    public const LANGS = ['uk', 'en', 'ru'];

    private static ?array $active = null;
    private static bool $activeLoaded = false;

    public static function ready(): bool
    {
        static $ready = null;
        if ($ready === null) {
            try {
                $ready = Db::get()->value(
                    "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('launch_campaigns', 'launch_preregs')"
                ) == 2;
            } catch (\Throwable) {
                $ready = false;
            }
        }
        return $ready;
    }

    /** A campaign row with texts / rewards decoded. */
    private static function decode(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['launch_at'] = (int) $row['launch_at'];
        $row['claim_until'] = $row['claim_until'] !== null ? (int) $row['claim_until'] : null;
        $row['target_server'] = $row['target_server'] !== null ? (int) $row['target_server'] : null;
        $row['texts'] = (array) (json_decode((string) $row['texts'], true) ?: []);
        $row['rewards'] = array_values(array_filter((array) (json_decode((string) $row['rewards'], true) ?: []), 'is_array'));
        foreach (['show_count', 'email', 'active'] as $k) {
            $row[$k] = (int) $row[$k] === 1;
        }
        return $row;
    }

    public static function campaign(int $id): ?array
    {
        return self::ready() ? self::decode(Db::get()->one('SELECT * FROM launch_campaigns WHERE id = ?', [$id])) : null;
    }

    /** @return list<array> newest first, with pre-registration / claim counts */
    public static function campaigns(): array
    {
        if (!self::ready()) {
            return [];
        }
        $rows = Db::get()->all('SELECT c.*, (SELECT COUNT(*) FROM launch_preregs p WHERE p.campaign_id = c.id) AS preregs,
                (SELECT COUNT(*) FROM launch_preregs p WHERE p.campaign_id = c.id AND p.claimed_at IS NOT NULL) AS claims
            FROM launch_campaigns c ORDER BY c.id DESC');
        return array_map(static fn ($r) => self::decode($r) + ['preregs' => (int) $r['preregs'], 'claims' => (int) $r['claims']], $rows);
    }

    /** The active campaign, or null. */
    public static function active(): ?array
    {
        if (!self::$activeLoaded) {
            self::$activeLoaded = true;
            self::$active = self::ready() ? self::decode(Db::get()->one('SELECT * FROM launch_campaigns WHERE active = 1 ORDER BY id DESC LIMIT 1')) : null;
        }
        return self::$active;
    }

    /** soon (before the launch), open (launched, bonus time), over (claim period ended). */
    public static function phase(array $c, ?int $now = null): string
    {
        $now ??= time();
        if ($now < $c['launch_at']) {
            return 'soon';
        }
        return $c['claim_until'] !== null && $now >= $c['claim_until'] ? 'over' : 'open';
    }

    /** Title / text in the page language (Ukrainian, then a default, when empty). */
    public static function text(array $c, string $field): string
    {
        $v = (array) ($c['texts'][$field] ?? []);
        $s = trim((string) ($v[Lang::locale()] ?? ''));
        if ($s === '') {
            $s = trim((string) ($v['uk'] ?? ''));
        }
        if ($s === '' && $field === 'title') {
            $s = t('launch.default_title', ['server' => $c['server_name']]);
        }
        return $s;
    }

    public static function imageUrl(array $c): string
    {
        return $c['image'] !== '' && preg_match('/^[a-z0-9_]+\.webp$/', $c['image']) ? self::IMAGE_DIR . '/' . $c['image'] : '';
    }

    public static function serverName(?int $id): string
    {
        $servers = (array) Config::get('servers', []);
        return $id === null ? '' : (string) ($servers[$id] ?? ('#' . $id));
    }

    public static function count(int $campaignId): int
    {
        return (int) Db::get()->value('SELECT COUNT(*) FROM launch_preregs WHERE campaign_id = ?', [$campaignId]);
    }

    public static function registration(int $campaignId, int $userId): ?array
    {
        return Db::get()->one('SELECT * FROM launch_preregs WHERE campaign_id = ? AND user_id = ?', [$campaignId, $userId]);
    }

    /**
     * Everything the banner needs for this visitor, or null when there is nothing to show.
     * @return array{c: array, phase: string, left: int, count: int, reg: ?array, can: string}
     *  can: register | verify | banned | registered | closed | claim | claimed | wait | guest
     */
    public static function view(?array $user): ?array
    {
        $c = self::active();
        if ($c === null) {
            return null;
        }
        $phase = self::phase($c);
        if ($phase === 'over') {
            return null;
        }
        $reg = $user !== null ? self::registration($c['id'], (int) $user['id']) : null;
        if ($user === null) {
            $can = $phase === 'soon' ? 'guest' : 'closed';
        } elseif ($phase === 'soon') {
            $can = $reg !== null ? 'registered' : (self::problem($user) ?? 'register');
        } elseif ($reg === null) {
            $can = 'closed';
        } elseif ($reg['claimed_at'] !== null) {
            $can = 'claimed';
        } else {
            $can = $c['target_server'] === null && self::hasItems($c) ? 'wait' : 'claim';
        }
        return ['c' => $c, 'phase' => $phase, 'left' => max(0, $c['launch_at'] - time()), 'count' => self::count($c['id']), 'reg' => $reg, 'can' => $can];
    }

    private static function hasItems(array $c): bool
    {
        foreach ($c['rewards'] as $r) {
            if (($r['type'] ?? '') === 'item') {
                return true;
            }
        }
        return false;
    }

    /** Why the account cannot pre-register: verify (email not confirmed), banned; null = it can. */
    private static function problem(array $user): ?string
    {
        if ((int) ($user['verified'] ?? 0) !== 1) {
            return 'verify';
        }
        $until = $user['ban_until'] ?? null;
        if ((int) ($user['ban'] ?? 0) === 1 && ($until === null || strtotime((string) $until) > time())) {
            return 'banned';
        }
        return null;
    }

    /** Pre-registers the account. Throws ServerLaunchException: off, closed, verify, banned, already. */
    public static function register(array $user, string $ip): array
    {
        $c = self::active();
        if ($c === null) {
            throw new ServerLaunchException('off');
        }
        if (self::phase($c) !== 'soon') {
            throw new ServerLaunchException('closed');
        }
        $problem = self::problem($user);
        if ($problem !== null) {
            throw new ServerLaunchException($problem);
        }
        $n = Db::get()->exec('INSERT IGNORE INTO launch_preregs (campaign_id, user_id, ip) VALUES (?, ?, ?)', [$c['id'], (int) $user['id'], mb_substr($ip, 0, 45)]);
        if ($n === 0) {
            throw new ServerLaunchException('already');
        }
        return $c;
    }

    /** Takes the bonus. Throws ServerLaunchException: off, soon, not_registered, claimed, wait. @return list<array> rewards */
    public static function claim(array $user): array
    {
        $c = self::active();
        if ($c === null || self::phase($c) === 'over') {
            throw new ServerLaunchException('off');
        }
        if (self::phase($c) === 'soon') {
            throw new ServerLaunchException('soon');
        }
        if ($c['target_server'] === null && self::hasItems($c)) {
            throw new ServerLaunchException('wait');
        }
        $userId = (int) $user['id'];
        $rewards = $c['rewards'];
        Db::get()->transaction(static function (Db $db) use ($c, $userId, $rewards): void {
            $reg = $db->one('SELECT claimed_at FROM launch_preregs WHERE campaign_id = ? AND user_id = ? FOR UPDATE', [$c['id'], $userId]);
            if ($reg === null) {
                throw new ServerLaunchException('not_registered');
            }
            if ($reg['claimed_at'] !== null) {
                throw new ServerLaunchException('claimed');
            }
            $db->exec('UPDATE launch_preregs SET claimed_at = NOW(), rewards = ? WHERE campaign_id = ? AND user_id = ?', [json_encode($rewards), $c['id'], $userId]);
            VipRewards::grant($db, $userId, $rewards, $c['target_server'] !== null ? InventoryRepo::boundStack($c['target_server']) : 'free');
        });
        return $rewards;
    }

    /**
     * Launch notices of the active campaign: site notifications (and emails when on and $email) for pre-registered
     * accounts not told yet, at most $limit of each. Never throws. @return array{notified: int, emailed: int}
     */
    public static function notifyDue(int $limit, bool $email = false): array
    {
        $out = ['notified' => 0, 'emailed' => 0];
        try {
            $c = self::active();
            if ($c === null || self::phase($c) !== 'open') {
                return $out;
            }
            $db = Db::get();
            $ids = array_map('intval', array_column($db->all(
                'SELECT user_id FROM launch_preregs WHERE campaign_id = ? AND notified_at IS NULL LIMIT ' . max(1, $limit), [$c['id']]), 'user_id'));
            foreach ($ids as $uid) {
                // Mark first: two page views at once must not notify twice.
                if ($db->exec('UPDATE launch_preregs SET notified_at = NOW() WHERE campaign_id = ? AND user_id = ? AND notified_at IS NULL', [$c['id'], $uid]) === 1) {
                    Notifications::notify($uid, 'success', 'launch.notif', ['server' => $c['server_name']], '/#launch');
                    $out['notified']++;
                }
            }
            if ($email && $c['email']) {
                $rows = $db->all('SELECT p.user_id, u.email, u.lang FROM launch_preregs p JOIN user u ON u.id = p.user_id
                    WHERE p.campaign_id = ? AND p.emailed_at IS NULL AND u.verified = 1 AND u.email IS NOT NULL AND u.email <> \'\' LIMIT ' . max(1, $limit), [$c['id']]);
                foreach ($rows as $r) {
                    if ($db->exec('UPDATE launch_preregs SET emailed_at = NOW() WHERE campaign_id = ? AND user_id = ? AND emailed_at IS NULL', [$c['id'], (int) $r['user_id']]) !== 1) {
                        continue;
                    }
                    $before = Lang::locale();
                    $lang = in_array((string) $r['lang'], (array) Config::get('app.langs', ['uk', 'en']), true) ? (string) $r['lang'] : $before;
                    Lang::set($lang);
                    $url = rtrim((string) Config::get('app.url', ''), '/') . '/#launch';
                    $subject = t('launch.mail_subject', ['server' => $c['server_name']]);
                    $html = '<p>' . e(t('launch.mail_body', ['server' => $c['server_name']])) . '</p><p><a href="' . e($url) . '">' . e($url) . '</a></p>';
                    Lang::set($before);
                    if (\Sam\Mail\Mailer::send((string) $r['email'], $subject, $html)) {
                        $out['emailed']++;
                    }
                }
            }
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
        }
        return $out;
    }

    // ---- admin ----

    /**
     * Saves a campaign (new when $id = 0). $in: the admin form. Activating one turns the others off.
     * @return array{id: int, bad: list<string>}
     */
    public static function save(int $id, array $in): array
    {
        $bad = [];
        $name = trim((string) ($in['server_name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 64) {
            $bad[] = t('launch.f_server_name');
        }
        $launch = self::parseTime((string) ($in['launch_at'] ?? ''));
        if ($launch === null) {
            $bad[] = t('launch.f_launch_at');
        }
        $until = null;
        if (trim((string) ($in['claim_until'] ?? '')) !== '') {
            $until = self::parseTime((string) $in['claim_until']);
            if ($until === null || ($launch !== null && $until <= $launch)) {
                $bad[] = t('launch.f_claim_until');
            }
        }
        $target = trim((string) ($in['target_server'] ?? ''));
        $target = $target === '' ? null : (int) $target;
        if ($target !== null && !array_key_exists($target, (array) Config::get('servers', []))) {
            $bad[] = t('launch.f_target');
        }
        $texts = ['title' => [], 'text' => []];
        foreach (self::LANGS as $l) {
            $texts['title'][$l] = mb_substr(trim((string) ($in['title'][$l] ?? '')), 0, 120);
            $texts['text'][$l] = mb_substr(trim(str_replace("\r", '', (string) ($in['text'][$l] ?? ''))), 0, 1000);
        }
        $rewards = [];
        foreach (array_slice(array_values(array_filter((array) ($in['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $i => $r) {
            $reward = BattlePass::reward($r, $bad, t('vip.reward_n', ['n' => $i + 1]), 1);
            if ($reward !== null) {
                $rewards[] = $reward;
            }
        }
        if ($bad) {
            return ['id' => $id, 'bad' => $bad];
        }
        $active = !empty($in['active']);
        $params = [$name, $launch, $until, $target, json_encode($texts, JSON_UNESCAPED_UNICODE), json_encode($rewards),
            !empty($in['show_count']) ? 1 : 0, !empty($in['email']) ? 1 : 0, $active ? 1 : 0];
        $id = Db::get()->transaction(static function (Db $db) use ($id, $params, $active): int {
            if ($id > 0) {
                if ($db->exec('UPDATE launch_campaigns SET server_name = ?, launch_at = ?, claim_until = ?, target_server = ?, texts = ?, rewards = ?,
                        show_count = ?, email = ?, active = ? WHERE id = ?', [...$params, $id]) === 0 && $db->value('SELECT 1 FROM launch_campaigns WHERE id = ?', [$id]) === null) {
                    throw new RuntimeException('not_found');
                }
            } else {
                $db->exec('INSERT INTO launch_campaigns (server_name, launch_at, claim_until, target_server, texts, rewards, show_count, email, active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)', $params);
                $id = $db->lastId();
            }
            if ($active) {
                $db->exec('UPDATE launch_campaigns SET active = 0 WHERE id <> ?', [$id]);
            }
            return $id;
        });
        self::$activeLoaded = false;
        return ['id' => $id, 'bad' => []];
    }

    /** Banner image (re-encoded to WebP by ImageUpload), replacing the old file. */
    public static function uploadImage(int $id, array $file): string
    {
        $c = self::campaign($id) ?? throw new RuntimeException('not_found');
        $name = \Sam\Security\ImageUpload::save($file, self::imageDir(), 'launch', self::IMAGE_MAX, 2400);
        Db::get()->exec('UPDATE launch_campaigns SET image = ? WHERE id = ?', [$name, $id]);
        self::removeFile($c['image']);
        return $name;
    }

    public static function removeImage(int $id): void
    {
        $c = self::campaign($id) ?? throw new RuntimeException('not_found');
        Db::get()->exec("UPDATE launch_campaigns SET image = '' WHERE id = ?", [$id]);
        self::removeFile($c['image']);
    }

    private static function removeFile(string $name): void
    {
        if ($name !== '' && preg_match('/^[a-z0-9_]+\.webp$/', $name)) {
            @unlink(self::imageDir() . '/' . $name);
        }
    }

    private static function imageDir(): string
    {
        return BASE_PATH . '/public' . self::IMAGE_DIR;
    }

    /**
     * Pre-registered accounts of a campaign, newest first, with how many accounts share the IP.
     * @return list<array{user_id: int, username: ?string, email: ?string, verified: int, ip: string, ip_n: int, created_at: string, claimed_at: ?string}>
     */
    public static function registrations(int $campaignId, int $limit = 0): array
    {
        return Db::get()->all('SELECT p.user_id, u.username, u.email, u.verified, p.ip, p.created_at, p.notified_at, p.emailed_at, p.claimed_at,
                (SELECT COUNT(*) FROM launch_preregs q WHERE q.campaign_id = p.campaign_id AND q.ip = p.ip AND p.ip <> \'\') AS ip_n
            FROM launch_preregs p LEFT JOIN user u ON u.id = p.user_id
            WHERE p.campaign_id = ? ORDER BY p.created_at DESC, p.user_id DESC' . ($limit > 0 ? ' LIMIT ' . $limit : ''), [$campaignId]);
    }

    /** "YYYY-MM-DDTHH:MM" (datetime-local, site time) → unix time. */
    public static function parseTime(string $v): ?int
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim($v), app_tz());
        return $d !== false && $d->format('Y-m-d\TH:i') === trim($v) ? $d->getTimestamp() : null;
    }

    public static function formatTime(?int $ts): string
    {
        return $ts === null ? '' : (new \DateTimeImmutable('@' . $ts))->setTimezone(app_tz())->format('Y-m-d\TH:i');
    }
}
