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
 */
final class Mentorship
{
    public const MAX_MILESTONES = 6;
    public const MAX_REWARDS = 2;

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

    /** @return array{on: bool, mentor_level: int, student_max_level: int, max_students: int, days: int, milestones: list<array{level: int, mentor: list<array>, student: list<array>}>} */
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
            'max_students' => $num('max_students', 1, 50), 'days' => $num('days', 1, 365), 'milestones' => []];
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
        if ($mentor === null) {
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
            $db->exec($accept ? "UPDATE mentorships SET status = 'active', accepted_at = NOW() WHERE id = ?" : "UPDATE mentorships SET status = 'declined', ended_at = NOW() WHERE id = ?", [$id]);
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

    /** One side claims a reached milestone of an active mentorship. @return list<array> the rewards */
    public static function claim(array $user, int $id, int $milestone): array
    {
        self::guard();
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
        $rewards = $ms[$side];
        Db::get()->transaction(static function (Db $db) use ($id, $milestone, $side, $userId, $rewards): void {
            try {
                $db->exec('INSERT INTO mentorship_claims (mentorship_id, milestone, side, user_id) VALUES (?, ?, ?, ?)', [$id, $milestone, $side, $userId]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new MentorshipException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $rewards);
        });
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
        foreach ($db->all('SELECT milestone, side, claimed_at FROM mentorship_claims WHERE mentorship_id = ?', [(int) $m['id']]) as $c) {
            $claims[(int) $c['milestone']][$c['side']] = (string) $c['claimed_at'];
        }
        $level = self::studentLevel($m);
        $m['level'] = $level;
        $m['mentor_name'] = self::charName((int) $m['server_id'], (string) $m['mentor_character_id']);
        $m['student_name'] = self::charName((int) $m['server_id'], (string) $m['student_character_id']);
        $m['ends_at'] = $m['accepted_at'] ? strtotime((string) $m['accepted_at']) + self::settings()['days'] * 86400 : null;
        $m['milestones'] = [];
        foreach (self::settings()['milestones'] as $ms) {
            if ($ms['level'] > (int) $m['start_level']) {
                $m['milestones'][] = $ms + ['reached' => $level >= $ms['level'], 'claimed' => ['mentor' => $claims[$ms['level']]['mentor'] ?? null, 'student' => $claims[$ms['level']]['student'] ?? null]];
            }
        }
        return $m;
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
