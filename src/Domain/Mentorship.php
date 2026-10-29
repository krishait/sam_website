<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\CharacterRepo;

/**
 * Mentorship (cabinet → Наставництво, Admin → Наставництво). An account with a character of at least mentor_level offers
 * to mentor on that server; an account whose character is below student_max_level asks one of them; the mentor accepts
 * (up to max_students at a time). Milestones are levels of the student's character (from the hourly role import): when it
 * reaches one, the mentor and the student each claim that milestone's rewards (like the VIP gifts), once per mentorship,
 * milestone and side. Only levels above the student's level when it asked count. A mentorship ends when the last
 * milestone is claimed by both, after `days` days, or when either side ends it. A student account gets one mentorship
 * that is not declined - ever (no re-pairing to farm the same milestones). Settings: storage/data/mentorship.json.
 *
 * Against farming with second accounts (29.10): both sides need a confirmed e-mail (offer, ask, accept, claim); the k-th
 * milestone above the start can be claimed only k × claim_days days after the mentor accepted; when mentor and student
 * logged in from the same IP (90 days), checked at accept and at every claim, a claim waits «на перевірці» with nothing
 * paid until an admin approves or rejects it (sql_mentorship_review.sql; without it such claims are refused). The admin
 * can also cancel a mentorship.
 */
final class Mentorship
{
    public const MAX_MILESTONES = 6;
    public const MAX_REWARDS = 2;
    /** Login history looked at for the same-IP check. */
    private const IP_DAYS = 90;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('mentors', 'mentorships', 'mentorship_claims')"
        ) == 3;
    }

    public static function enabled(): bool
    {
        return self::ready() && self::settings()['on'] && self::settings()['milestones'] !== [];
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{on: bool, mentor_level: int, student_max_level: int, max_students: int, days: int, claim_days: int, milestones: list<array{level: int, mentor: list<array>, student: list<array>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $ms = [];
            foreach ((array) ($s['milestones'] ?? []) as $m) {
                if (is_array($m) && (int) ($m['level'] ?? 0) > 0) {
                    $ms[] = ['level' => (int) $m['level'], 'mentor' => array_values(array_filter((array) ($m['mentor'] ?? []), 'is_array')),
                        'student' => array_values(array_filter((array) ($m['student'] ?? []), 'is_array'))];
                }
            }
            usort($ms, static fn ($a, $b) => $a['level'] <=> $b['level']);
            self::$settings = [
                'on' => (bool) ($s['on'] ?? false),
                'mentor_level' => max(1, (int) ($s['mentor_level'] ?? 80)),
                'student_max_level' => max(1, (int) ($s['student_max_level'] ?? 50)),
                'max_students' => max(1, (int) ($s['max_students'] ?? 3)),
                'days' => max(1, (int) ($s['days'] ?? 60)),
                'claim_days' => min(30, max(0, (int) ($s['claim_days'] ?? 1))),
                'milestones' => $ms,
            ];
        }
        return self::$settings;
    }

    /** @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $num = static function (string $k, int $min, int $max) use ($in, &$bad): int {
            $v = (int) ($in[$k] ?? 0);
            if ($v < $min || $v > $max) {
                $bad[] = t('mentor.' . $k);
            }
            return $v;
        };
        $data = ['on' => !empty($in['on']), 'mentor_level' => $num('mentor_level', 1, 1000), 'student_max_level' => $num('student_max_level', 1, 1000),
            'max_students' => $num('max_students', 1, 50), 'days' => $num('days', 1, 365), 'claim_days' => $num('claim_days', 0, 30), 'milestones' => []];
        $levels = [];
        foreach (array_values(array_filter((array) ($in['milestones'] ?? []), 'is_array')) as $i => $m) {
            $level = (int) ($m['level'] ?? 0);
            if ($level < 1) {
                continue;
            }
            $label = t('mentor.milestone') . ' ' . $level;
            if (isset($levels[$level]) || $level > 1000) {
                $bad[] = $label;
                continue;
            }
            $levels[$level] = true;
            $row = ['level' => $level, 'mentor' => [], 'student' => []];
            foreach (['mentor', 'student'] as $side) {
                foreach (array_slice(array_values(array_filter((array) ($m[$side] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                    $reward = BattlePass::reward($r, $bad, $label, 1);
                    if ($reward !== null) {
                        $row[$side][] = $reward;
                    }
                }
            }
            $data['milestones'][] = $row;
        }
        if (count($data['milestones']) > self::MAX_MILESTONES) {
            $bad[] = t('quest.err_many', ['n' => self::MAX_MILESTONES]);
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

    /**
     * Everything the cabinet page needs for an account.
     * @return array{mentorChars: list<array>, studentChars: list<array>, offers: array<int, array>, students: list<array>, mine: ?array, mentors: array<int, list<array>>}
     */
    public static function overview(array $user): array
    {
        self::expire();
        $s = self::settings();
        $userId = (int) $user['id'];
        $chars = CharacterRepo::forAccount((string) $user['userId']);
        $level = static fn (array $c): int => (int) ($c['HostPlayerLevel'] ?: $c['Level']);
        $db = Db::get();
        $offers = array_column($db->all('SELECT * FROM mentors WHERE user_id = ?', [$userId]), null, 'server_id');
        $students = array_map(static fn ($m) => self::withProgress($m), $db->all(
            "SELECT * FROM mentorships WHERE mentor_user_id = ? AND status IN ('pending', 'active') ORDER BY status DESC, id", [$userId]));
        $mine = $db->one("SELECT * FROM mentorships WHERE student_user_id = ? AND status <> 'declined' ORDER BY id DESC LIMIT 1", [$userId]);
        $studentChars = $mine === null ? array_values(array_filter($chars, static fn ($c) => $level($c) < $s['student_max_level'])) : [];
        $mentors = [];
        foreach (array_unique(array_map(static fn ($c) => (int) $c['ServerClusterId'], $studentChars)) as $server) {
            $mentors[$server] = self::available($server, $userId);
        }
        return [
            'mentorChars' => array_values(array_filter($chars, static fn ($c) => $level($c) >= $s['mentor_level'])),
            'studentChars' => $studentChars,
            'offers' => $offers,
            'students' => $students,
            'mine' => $mine !== null ? self::withProgress($mine) : null,
            'mentors' => $mentors,
        ];
    }

    /** Offer to mentor on a server with a character ("<server>:<id>") of mentor_level, or stop offering (null). */
    public static function offer(array $user, ?string $character, int $server = 0): void
    {
        self::guard();
        $db = Db::get();
        if ($character === null) {
            $db->exec('DELETE FROM mentors WHERE user_id = ? AND server_id = ?', [(int) $user['id'], $server]);
            return;
        }
        self::requireVerified($user);
        $c = self::ownChar($user, $character);
        if (self::level($c) < self::settings()['mentor_level']) {
            throw new MentorshipException('mentor_level');
        }
        $db->exec('INSERT INTO mentors (user_id, server_id, character_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE character_id = VALUES(character_id)',
            [(int) $user['id'], (int) $c['ServerClusterId'], (string) $c['CharacterId']]);
    }

    /** A student asks a mentor (user id) with one of its characters below student_max_level. */
    public static function ask(array $user, string $character, int $mentorId): void
    {
        self::guard();
        self::requireVerified($user);
        $c = self::ownChar($user, $character);
        $server = (int) $c['ServerClusterId'];
        if (self::level($c) >= self::settings()['student_max_level']) {
            throw new MentorshipException('student_level');
        }
        $userId = (int) $user['id'];
        if ($mentorId === $userId) {
            throw new MentorshipException('self');
        }
        $mentor = null;
        foreach (self::available($server, $userId) as $m) {
            $mentor = (int) $m['user_id'] === $mentorId ? $m : $mentor;
        }
        if ($mentor === null || !self::isVerified($mentorId)) {
            throw new MentorshipException('mentor_gone');
        }
        try {
            Db::get()->exec('INSERT INTO mentorships (server_id, mentor_user_id, mentor_character_id, student_user_id, student_character_id, start_level) VALUES (?, ?, ?, ?, ?, ?)',
                [$server, $mentorId, (string) $mentor['character_id'], $userId, (string) $c['CharacterId'], self::level($c)]);
        } catch (\mysqli_sql_exception $e) {
            if ($e->getCode() === 1062) {
                throw new MentorshipException('once');
            }
            throw $e;
        }
        Notifications::notify($mentorId, 'info', 'mentor.notify_request', ['name' => char_name($c)], '/cabinet/mentor');
    }

    /** The mentor accepts or declines a pending request. */
    public static function answer(array $user, int $id, bool $accept): void
    {
        self::guard();
        $userId = (int) $user['id'];
        $m = Db::get()->transaction(static function (Db $db) use ($userId, $id, $accept): array {
            $db->one('SELECT id FROM user WHERE id = ? FOR UPDATE', [$userId]); // the student limit below, one request at a time
            $m = $db->one("SELECT * FROM mentorships WHERE id = ? AND mentor_user_id = ? AND status = 'pending' FOR UPDATE", [$id, $userId]);
            if ($m === null) {
                throw new MentorshipException('gone');
            }
            if ($accept && (int) $db->value("SELECT COUNT(*) FROM mentorships WHERE mentor_user_id = ? AND status = 'active'", [$userId]) >= self::settings()['max_students']) {
                throw new MentorshipException('full');
            }
            if ($accept && (!self::isVerified($userId) || !self::isVerified((int) $m['student_user_id']))) {
                throw new MentorshipException('verified'); // both sides confirmed their e-mail
            }
            $db->exec($accept ? "UPDATE mentorships SET status = 'active', accepted_at = NOW() WHERE id = ?" : "UPDATE mentorships SET status = 'declined', ended_at = NOW() WHERE id = ?", [$id]);
            if ($accept && self::hasReview() && self::sharedIp($userId, (int) $m['student_user_id'])) {
                $db->exec("UPDATE mentorships SET flag = 'same_ip' WHERE id = ?", [$id]);
            }
            return $m;
        });
        Notifications::notify((int) $m['student_user_id'], $accept ? 'success' : 'info', $accept ? 'mentor.notify_accepted' : 'mentor.notify_declined', [], '/cabinet/mentor');
    }

    /** Either side ends an active (or a pending) mentorship. Claimed rewards stay; unclaimed ones are lost. */
    public static function end(array $user, int $id): void
    {
        self::guard();
        $userId = (int) $user['id'];
        $m = Db::get()->one("SELECT * FROM mentorships WHERE id = ? AND (mentor_user_id = ? OR student_user_id = ?) AND status IN ('pending', 'active')", [$id, $userId, $userId]);
        if ($m === null) {
            throw new MentorshipException('gone');
        }
        Db::get()->exec("UPDATE mentorships SET status = IF(status = 'pending', 'declined', 'ended'), ended_at = NOW() WHERE id = ?", [$id]);
        $other = (int) $m['mentor_user_id'] === $userId ? (int) $m['student_user_id'] : (int) $m['mentor_user_id'];
        Notifications::notify($other, 'info', 'mentor.notify_ended', [], '/cabinet/mentor');
    }

    /**
     * One side claims a reached milestone of an active mentorship. @return list<array> the rewards, [] when the claim waits
     * «на перевірці» (mentor and student shared an IP) - the controller tells the player
     */
    public static function claim(array $user, int $id, int $milestone): array
    {
        self::guard();
        self::requireVerified($user);
        $userId = (int) $user['id'];
        $m = Db::get()->one("SELECT * FROM mentorships WHERE id = ? AND (mentor_user_id = ? OR student_user_id = ?) AND status = 'active'", [$id, $userId, $userId]);
        if ($m === null) {
            throw new MentorshipException('gone');
        }
        $side = (int) $m['mentor_user_id'] === $userId ? 'mentor' : 'student';
        $ms = null;
        foreach (self::settings()['milestones'] as $x) {
            $ms = $x['level'] === $milestone ? $x : $ms;
        }
        $level = self::studentLevel($m);
        if ($ms === null || $milestone <= (int) $m['start_level'] || $level < $milestone) {
            throw new MentorshipException('not_reached');
        }
        // The k-th milestone above the start level: at the earliest k × claim_days days after the mentor accepted.
        $k = count(array_filter(self::settings()['milestones'], static fn ($x) => $x['level'] > (int) $m['start_level'] && $x['level'] <= $milestone));
        $openAt = strtotime((string) $m['accepted_at']) + $k * self::settings()['claim_days'] * 86400;
        if ($openAt > time()) {
            throw new MentorshipException('too_early', ['t' => date('d.m.Y H:i', $openAt)]);
        }
        $review = str_contains((string) ($m['flag'] ?? ''), 'same_ip') || self::sharedIp((int) $m['mentor_user_id'], (int) $m['student_user_id']);
        if ($review && !self::hasReview()) {
            throw new MentorshipException('review'); // no review columns yet (sql_mentorship_review.sql): never paid
        }
        $rewards = $ms[$side];
        Db::get()->transaction(static function (Db $db) use ($id, $milestone, $side, $userId, $rewards, $review): void {
            try {
                if (self::hasReview()) {
                    $db->exec('INSERT INTO mentorship_claims (mentorship_id, milestone, side, user_id, status, rewards) VALUES (?, ?, ?, ?, ?, ?)',
                        [$id, $milestone, $side, $userId, $review ? 'review' : 'given', json_encode($rewards)]);
                } else {
                    $db->exec('INSERT INTO mentorship_claims (mentorship_id, milestone, side, user_id) VALUES (?, ?, ?, ?)', [$id, $milestone, $side, $userId]);
                }
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new MentorshipException('claimed');
                }
                throw $e;
            }
            if ($review) {
                $db->exec("UPDATE mentorships SET flag = 'same_ip' WHERE id = ? AND flag = ''", [$id]);
            } else {
                VipRewards::grant($db, $userId, $rewards);
            }
        });
        if ($review) {
            return [];
        }
        // Both sides took the last milestone the student could reach: the mentorship is done.
        $open = array_filter(self::withProgress($m)['milestones'], static fn ($x) => $x['claimed']['mentor'] === null || $x['claimed']['student'] === null);
        if ($open === []) {
            Db::get()->exec("UPDATE mentorships SET status = 'ended', ended_at = NOW() WHERE id = ? AND status = 'active'", [$id]);
        }
        return $rewards;
    }

    /** Active mentorships, newest first (admin). @return list<array> */
    public static function list(int $limit = 100): array
    {
        if (!self::ready()) {
            return [];
        }
        return array_map(static fn ($m) => self::withProgress($m), Db::get()->all(
            "SELECT m.*, mu.username AS mentor_login, su.username AS student_login FROM mentorships m
               LEFT JOIN user mu ON mu.id = m.mentor_user_id LEFT JOIN user su ON su.id = m.student_user_id
              WHERE m.status IN ('pending', 'active') ORDER BY m.id DESC LIMIT " . max(1, $limit)));
    }

    /** A mentorship with names, the student's level, milestones above its start and their claims. */
    private static function withProgress(array $m): array
    {
        $db = Db::get();
        $claims = [];
        $states = [];
        foreach ($db->all('SELECT * FROM mentorship_claims WHERE mentorship_id = ?', [(int) $m['id']]) as $c) {
            $claims[(int) $c['milestone']][$c['side']] = (string) $c['claimed_at'];
            $states[(int) $c['milestone']][$c['side']] = (string) ($c['status'] ?? 'given');
        }
        $k = 0;
        $level = self::studentLevel($m);
        $m['level'] = $level;
        $m['mentor_name'] = self::charName((int) $m['server_id'], (string) $m['mentor_character_id']);
        $m['student_name'] = self::charName((int) $m['server_id'], (string) $m['student_character_id']);
        $m['ends_at'] = $m['accepted_at'] ? strtotime((string) $m['accepted_at']) + self::settings()['days'] * 86400 : null;
        $m['milestones'] = [];
        foreach (self::settings()['milestones'] as $ms) {
            if ($ms['level'] > (int) $m['start_level']) {
                $k++;
                $m['milestones'][] = $ms + ['reached' => $level >= $ms['level'], 'claimed' => ['mentor' => $claims[$ms['level']]['mentor'] ?? null, 'student' => $claims[$ms['level']]['student'] ?? null],
                    'state' => ['mentor' => $states[$ms['level']]['mentor'] ?? null, 'student' => $states[$ms['level']]['student'] ?? null],
                    'opens_at' => $m['accepted_at'] ? strtotime((string) $m['accepted_at']) + $k * self::settings()['claim_days'] * 86400 : null];
            }
        }
        return $m;
    }

    // ---- admin: claims «на перевірці», cancelling ----

    /** Claims of the last 60 days, the ones waiting for review first (admin). @return list<array> */
    public static function claims(int $limit = 200): array
    {
        if (!self::ready() || !self::hasReview()) {
            return [];
        }
        return Db::get()->all(
            "SELECT c.*, m.server_id, m.mentor_user_id, m.student_user_id, m.student_character_id, m.start_level, m.accepted_at, m.flag, m.status AS m_status,
                    u.username, u.verified, TIMESTAMPDIFF(HOUR, m.accepted_at, c.claimed_at) AS hours_after
               FROM mentorship_claims c JOIN mentorships m ON m.id = c.mentorship_id LEFT JOIN user u ON u.id = c.user_id
              WHERE c.claimed_at > NOW() - INTERVAL 60 DAY
              ORDER BY c.status = 'review' DESC, c.claimed_at DESC LIMIT " . max(1, $limit));
    }

    /** Approve (rewards paid now) or reject a claim waiting «на перевірці»; once (the status moves under a row lock). */
    public static function review(int $mentorshipId, int $milestone, string $side, bool $approve, string $admin): array
    {
        if (!self::hasReview() || !in_array($side, ['mentor', 'student'], true)) {
            throw new MentorshipException('gone');
        }
        $c = Db::get()->transaction(static function (Db $db) use ($mentorshipId, $milestone, $side, $approve, $admin): array {
            $c = $db->one("SELECT * FROM mentorship_claims WHERE mentorship_id = ? AND milestone = ? AND side = ? AND status = 'review' FOR UPDATE", [$mentorshipId, $milestone, $side]);
            if ($c === null) {
                throw new MentorshipException('gone');
            }
            $db->exec('UPDATE mentorship_claims SET status = ?, reviewed_by = ? WHERE mentorship_id = ? AND milestone = ? AND side = ?',
                [$approve ? 'given' : 'rejected', $admin, $mentorshipId, $milestone, $side]);
            if ($approve) {
                VipRewards::grant($db, (int) $c['user_id'], (array) json_decode((string) $c['rewards'], true));
            }
            return $c;
        });
        Notifications::notify((int) $c['user_id'], $approve ? 'success' : 'error', $approve ? 'mentor.notify_review_ok' : 'mentor.notify_review_no',
            ['n' => $milestone], '/cabinet/mentor');
        return $c;
    }

    /** The admin ends a pending / active mentorship (nothing more can be claimed; given rewards stay). */
    public static function cancel(int $id, string $admin): ?array
    {
        $m = Db::get()->one("SELECT * FROM mentorships WHERE id = ? AND status IN ('pending', 'active')", [$id]);
        if ($m === null) {
            return null;
        }
        // The flag keeps why it was flagged (same_ip) and gets who cancelled it.
        Db::get()->exec("UPDATE mentorships SET status = IF(status = 'pending', 'declined', 'ended'), ended_at = NOW()" . (self::hasReview() ? ", flag = LEFT(TRIM(CONCAT(flag, ' cancelled:', ?)), 120)" : '') . ' WHERE id = ?',
            self::hasReview() ? [$admin, $id] : [$id]);
        foreach ([(int) $m['mentor_user_id'], (int) $m['student_user_id']] as $u) {
            Notifications::notify($u, 'info', 'mentor.notify_ended', [], '/cabinet/mentor');
        }
        return $m;
    }

    /** Admin badges for a mentorship's flag: «одна IP», «скасовано (admin)». */
    public static function flagBadges(string $flag): string
    {
        $out = str_contains($flag, 'same_ip') ? '<span class="badge badge--warn">' . e(t('mentor.flag_same_ip')) . '</span> ' : '';
        if (preg_match('/cancelled:(\S+)/', $flag, $x)) {
            $out .= '<span class="badge">' . e(t('mentor.flag_cancelled', ['by' => $x[1]])) . '</span>';
        }
        return $out;
    }

    /** sql_mentorship_review.sql has been run (claim status, mentorship flag). */
    public static function hasReview(): bool
    {
        static $has = null;
        return $has ??= Db::get()->value(
            "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'mentorship_claims' AND COLUMN_NAME = 'status'"
        ) !== null;
    }

    /** The two accounts logged in from one IP within IP_DAYS (a second account of the same player, most likely). */
    public static function sharedIp(int $a, int $b): bool
    {
        return Db::get()->value(
            'SELECT 1 FROM login_history x JOIN login_history y ON y.ip_address = x.ip_address AND y.user_id = ?
              WHERE x.user_id = ? AND x.login_time > NOW() - INTERVAL ' . self::IP_DAYS . ' DAY AND y.login_time > NOW() - INTERVAL ' . self::IP_DAYS . ' DAY LIMIT 1',
            [$b, $a]
        ) !== null;
    }

    private static function isVerified(int $userId): bool
    {
        return (int) Db::get()->value('SELECT verified FROM user WHERE id = ?', [$userId]) === 1;
    }

    private static function requireVerified(array $user): void
    {
        if (!self::isVerified((int) $user['id'])) {
            throw new MentorshipException('verified');
        }
    }

    /** Mentors offering on a server with a free place, strongest first, never the account itself. @return list<array> */
    private static function available(int $server, int $exceptUser): array
    {
        $s = self::settings();
        $rows = Db::get()->all(
            "SELECT o.user_id, o.character_id, c.HostPlayerName, c.CharacterName, c.CharacterId, c.HostPlayerLevel, c.Level, c.HostPlayerFightPower,
                    (SELECT COUNT(*) FROM mentorships m WHERE m.mentor_user_id = o.user_id AND m.status = 'active') AS busy
               FROM mentors o JOIN characters c ON c.CharacterId = o.character_id AND c.ServerClusterId = o.server_id
              WHERE o.server_id = ? AND o.user_id <> ?
              ORDER BY CAST(c.HostPlayerFightPower AS UNSIGNED) DESC LIMIT 100",
            [$server, $exceptUser]
        );
        return array_values(array_filter($rows, static fn ($r) => (int) $r['busy'] < $s['max_students'] && self::level($r) >= $s['mentor_level']));
    }

    /** Ends active mentorships older than `days`. */
    private static function expire(): void
    {
        Db::get()->exec("UPDATE mentorships SET status = 'ended', ended_at = NOW() WHERE status = 'active' AND accepted_at < ?",
            [date('Y-m-d H:i:s', time() - self::settings()['days'] * 86400)]);
    }

    private static function studentLevel(array $m): int
    {
        $c = Db::get()->one('SELECT HostPlayerLevel, Level FROM characters WHERE CharacterId = ? AND ServerClusterId = ?',
            [(string) $m['student_character_id'], (string) $m['server_id']]);
        return $c ? self::level($c) : 0;
    }

    private static function charName(int $server, string $id): string
    {
        $c = Db::get()->one('SELECT CharacterId, HostPlayerName, CharacterName FROM characters WHERE CharacterId = ? AND ServerClusterId = ?', [$id, (string) $server]);
        return $c ? char_name($c) : '#' . $id;
    }

    private static function level(array $c): int
    {
        return (int) (($c['HostPlayerLevel'] ?? 0) ?: ($c['Level'] ?? 0));
    }

    private static function ownChar(array $user, string $character): array
    {
        $ref = CharacterRepo::ownedBy((string) $user['userId'], $character);
        if ($ref === null) {
            throw new MentorshipException('character');
        }
        return Db::get()->one('SELECT CharacterId, ServerClusterId, HostPlayerName, CharacterName, HostPlayerLevel, Level FROM characters WHERE CharacterId = ? AND ServerClusterId = ?',
            [(string) $ref['CharacterId'], (string) $ref['ServerClusterId']]) ?? throw new MentorshipException('character');
    }

    private static function guard(): void
    {
        if (!self::enabled()) {
            throw new MentorshipException('off');
        }
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/mentorship.json';
    }
}
