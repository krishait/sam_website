<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Admin\UserAdmin;
use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Repo\UserRepo;

/**
 * Moderator elections (/elections, Admin → Вибори модераторів). The admin sets the application and voting periods
 * (Kyiv, voting after the applications), the seats and the requirements. While applications are open an account (confirmed
 * e-mail, not banned, old enough, not staff already) applies once with one of its characters of the required level, and
 * can edit or withdraw it; the admin approves or rejects applications (rejected ones leave the ballot, the applicant is
 * notified). While voting is open every eligible account has one vote, never for itself, movable; counts are shown
 * after the voting. Then the candidates are ranked by counted votes (ties: the earlier application), the first `seats`
 * are elected, every candidate is notified once, and the admin grants the moderator role with «Призначити модератором»
 * (never automatically). Votes sharing an IP with the candidate or with other voters are flagged for the admin, who can
 * void votes. Tables: sql_elections.sql.
 */
final class Elections
{
    /** A vote IP shared by this many voters of one election is suspicious. */
    public const SHARED_IP = 3;
    /** Login history looked at for the IP checks. */
    private const IP_DAYS = 90;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('elections', 'election_candidates', 'election_votes')"
        ) == 3;
    }

    /** Enabled elections: running first, then upcoming, then finished (newest first). Finished ones notify their candidates. */
    public static function list(): array
    {
        if (!self::ready()) {
            return [];
        }
        $list = array_map([self::class, 'decode'], Db::get()->all(
            "SELECT e.*, (SELECT COUNT(*) FROM election_candidates c WHERE c.election_id = e.id AND c.status <> 'rejected') AS candidates
               FROM elections e WHERE e.enabled = 1 ORDER BY e.vote_until DESC LIMIT 100"
        ));
        foreach ($list as $e) {
            self::notifyResults($e);
        }
        $rank = static fn ($e) => $e['phase'] === 'over' ? 2 : ($e['phase'] === 'soon' ? 1 : 0);
        usort($list, static fn ($a, $b) => [$rank($a), $rank($a) === 2 ? -$a['vote_end'] : $a['vote_end']] <=> [$rank($b), $rank($b) === 2 ? -$b['vote_end'] : $b['vote_end']]);
        return $list;
    }

    public static function find(int $id, bool $withDisabled = false): ?array
    {
        $e = self::ready() ? Db::get()->one('SELECT * FROM elections WHERE id = ?' . ($withDisabled ? '' : ' AND enabled = 1'), [$id]) : null;
        return $e === null ? null : self::decode($e);
    }

    /**
     * Why the account cannot apply / vote now (a lang key suffix under elect.err_), or null when it can.
     * @param 'apply'|'vote' $kind
     */
    public static function blocker(array $user, array $election, string $kind): ?string
    {
        if ((int) ($user['verified'] ?? 0) !== 1) {
            return 'verified';
        }
        if ((int) $user['usertype'] === UserRepo::ROLE_FROZEN || Chat::chatBanned($user)
            || ((int) ($user['ban'] ?? 0) === 1 && (empty($user['ban_until']) || strtotime((string) $user['ban_until']) > time()))) {
            return 'banned';
        }
        if ($kind === 'apply' && in_array((int) $user['usertype'], [UserRepo::ROLE_ADMIN, UserRepo::ROLE_MODERATOR], true)) {
            return 'staff';
        }
        $days = (int) $election[$kind === 'apply' ? 'apply_days' : 'vote_days'];
        if (strtotime((string) $user['trn_date']) > time() - $days * 86400) {
            return 'age';
        }
        if (self::characters($user, (int) $election[$kind === 'apply' ? 'apply_level' : 'vote_level']) === []) {
            return 'level';
        }
        return null;
    }

    /** The account's characters of at least $minLevel, best first. @return list<array{ref: string, name: string, level: int, server: int, id: string}> */
    public static function characters(array $user, int $minLevel): array
    {
        $out = [];
        foreach (\Sam\Repo\CharacterRepo::forAccount((string) ($user['userId'] ?? '')) as $c) {
            $level = (int) ($c['HostPlayerLevel'] ?: $c['Level']);
            if ($level >= $minLevel) {
                $out[] = ['ref' => \Sam\Repo\CharacterRepo::ref($c), 'name' => (string) ($c['HostPlayerName'] ?: $c['CharacterName']), 'level' => $level,
                    'server' => (int) $c['ServerClusterId'], 'id' => (string) $c['CharacterId'], 'server_name' => (string) $c['ServerName']];
            }
        }
        usort($out, static fn ($a, $b) => $b['level'] <=> $a['level']);
        return $out;
    }

    /** @return array{candidate: ?array, vote: ?int} the account's application and the candidate it voted for */
    public static function mine(array $election, int $userId): array
    {
        $db = Db::get();
        return [
            'candidate' => $db->one('SELECT * FROM election_candidates WHERE election_id = ? AND user_id = ?', [(int) $election['id'], $userId]),
            'vote' => ($v = $db->value('SELECT candidate_id FROM election_votes WHERE election_id = ? AND user_id = ?', [(int) $election['id'], $userId])) === null ? null : (int) $v,
        ];
    }

    /** Creates or edits the account's application (an edited one goes back to review). Throws ElectionException. */
    public static function apply(array $user, array $election, array $in): void
    {
        if ($election['phase_apply'] !== 'open') {
            throw new ElectionException('apply_closed');
        }
        if (($why = self::blocker($user, $election, 'apply')) !== null) {
            throw new ElectionException($why);
        }
        $char = null;
        foreach (self::characters($user, (int) $election['apply_level']) as $c) {
            if ($c['ref'] === trim((string) ($in['character'] ?? ''))) {
                $char = $c;
            }
        }
        $clean = static fn (string $v, int $max) => mb_substr(trim(preg_replace('/[^\P{C}\n]/u', '', str_replace("\r", '', $v)) ?? ''), 0, $max);
        $motivation = $clean((string) ($in['motivation'] ?? ''), 2000);
        $hours = $clean(str_replace("\n", ' ', (string) ($in['online_hours'] ?? '')), 100);
        $languages = $clean(str_replace("\n", ' ', (string) ($in['languages'] ?? '')), 100);
        if ($char === null) {
            throw new ElectionException('character');
        }
        if (mb_strlen($motivation) < 50) {
            throw new ElectionException('motivation');
        }
        if ($hours === '' || $languages === '') {
            throw new ElectionException('fields');
        }
        Db::get()->exec(
            "INSERT INTO election_candidates (election_id, user_id, char_server, char_id, char_name, motivation, online_hours, languages) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE char_server = VALUES(char_server), char_id = VALUES(char_id), char_name = VALUES(char_name), motivation = VALUES(motivation),
                 online_hours = VALUES(online_hours), languages = VALUES(languages), updated_at = NOW(),
                 status = 'pending', reason = '', reviewed_by = ''",
            [(int) $election['id'], (int) $user['id'], $char['server'], $char['id'], $char['name'], $motivation, $hours, $languages]
        );
    }

    public static function withdraw(array $user, array $election): void
    {
        if ($election['phase_apply'] !== 'open') {
            throw new ElectionException('apply_closed');
        }
        Db::get()->exec('DELETE FROM election_candidates WHERE election_id = ? AND user_id = ?', [(int) $election['id'], (int) $user['id']]);
    }

    /** The account's one vote (moved when it voted already; a voided vote stays voided). Throws ElectionException. */
    public static function vote(array $user, array $election, int $candidateId, string $ip): void
    {
        if ($election['phase_vote'] !== 'open') {
            throw new ElectionException('vote_closed');
        }
        if (($why = self::blocker($user, $election, 'vote')) !== null) {
            throw new ElectionException($why);
        }
        $c = Db::get()->one("SELECT * FROM election_candidates WHERE id = ? AND election_id = ? AND status <> 'rejected'", [$candidateId, (int) $election['id']]);
        if ($c === null) {
            throw new ElectionException('candidate');
        }
        if ((int) $c['user_id'] === (int) $user['id']) {
            throw new ElectionException('self');
        }
        Db::get()->exec('INSERT INTO election_votes (election_id, user_id, candidate_id, ip) VALUES (?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE candidate_id = VALUES(candidate_id), ip = VALUES(ip), created_at = NOW()',
            [(int) $election['id'], (int) $user['id'], $candidateId, mb_substr($ip, 0, 45)]);
    }

    /**
     * The candidates on the ballot (not rejected) with their counted votes, user and character; ranked with places and
     * the elected flag once the voting is over, otherwise in application order.
     */
    public static function ballot(array $election, bool $withRejected = false): array
    {
        $rows = Db::get()->all(
            'SELECT c.*, u.username, u.realName, u.photo, u.usertype,
                    (SELECT COUNT(*) FROM election_votes v WHERE v.candidate_id = c.id AND v.voided = 0) AS votes,
                    ch.HostPlayerLevel, ch.Level, ch.ServerName
               FROM election_candidates c
               LEFT JOIN user u ON u.id = c.user_id
               LEFT JOIN characters ch ON ch.CharacterId = c.char_id AND ch.ServerClusterId = c.char_server
              WHERE c.election_id = ?' . ($withRejected ? '' : " AND c.status <> 'rejected'") . ' ORDER BY c.id',
            [(int) $election['id']]
        );
        foreach ($rows as &$r) {
            $r['level'] = (int) ($r['HostPlayerLevel'] ?: $r['Level']);
            $r['guild'] = Guilds::ofRole((int) $r['char_server'], (string) $r['char_id']);
            $r['place'] = 0;
            $r['elected'] = false;
        }
        unset($r);
        if ($election['phase'] !== 'over') {
            return $rows;
        }
        usort($rows, static fn ($a, $b) => [(int) ($a['status'] === 'rejected'), (int) $b['votes'], (int) $a['id']] <=> [(int) ($b['status'] === 'rejected'), (int) $a['votes'], (int) $b['id']]);
        $place = 0;
        foreach ($rows as &$r) {
            if ($r['status'] !== 'rejected') {
                $r['place'] = ++$place;
                $r['elected'] = $place <= (int) $election['seats'] && (int) $r['votes'] > 0;
            }
        }
        return $rows;
    }

    /** Once per finished election: every candidate on the ballot learns its place. Never throws. */
    public static function notifyResults(array $election): void
    {
        try {
            if ($election['phase'] !== 'over' || $election['notified_at'] !== null
                || Db::get()->exec('UPDATE elections SET notified_at = NOW() WHERE id = ? AND notified_at IS NULL', [(int) $election['id']]) === 0) {
                return;
            }
            foreach (self::ballot($election) as $c) {
                Notifications::notify((int) $c['user_id'], $c['elected'] ? 'success' : 'info', $c['elected'] ? 'elect.notify_elected' : 'elect.notify_result',
                    ['title' => self::title($election), 'place' => $c['place'], 'votes' => (int) $c['votes']], '/elections/' . (int) $election['id']);
            }
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
        }
    }

    // ---- admin ----

    /** Approve or reject an application (with a reason), until the voting ends; the applicant is notified. */
    public static function review(array $election, int $candidateId, string $status, string $reason, string $admin): array
    {
        if ($election['phase'] === 'over') {
            throw new ElectionException('over');
        }
        $c = Db::get()->one('SELECT * FROM election_candidates WHERE id = ? AND election_id = ?', [$candidateId, (int) $election['id']]);
        if ($c === null || !in_array($status, ['approved', 'rejected', 'pending'], true)) {
            throw new ElectionException('candidate');
        }
        $reason = mb_substr(trim($reason), 0, 300);
        Db::get()->exec('UPDATE election_candidates SET status = ?, reason = ?, reviewed_by = ? WHERE id = ?', [$status, $status === 'rejected' ? $reason : '', $admin, $candidateId]);
        if ($status !== 'pending') {
            Notifications::notify((int) $c['user_id'], $status === 'approved' ? 'success' : 'error', 'elect.notify_' . $status,
                ['title' => self::title($election), 'reason' => $reason !== '' ? $reason : '—'], '/elections/' . (int) $election['id']);
        }
        return $c;
    }

    /**
     * «Призначити модератором»: after the voting, a candidate on the ballot gets the site moderator role (the same
     * UserAdmin::setRole as the user page, so it is in the audit log). Throws ElectionException / AccountException.
     */
    public static function appoint(array $election, int $candidateId, string $admin): array
    {
        if ($election['phase'] !== 'over') {
            throw new ElectionException('not_over');
        }
        $c = Db::get()->one("SELECT * FROM election_candidates WHERE id = ? AND election_id = ? AND status <> 'rejected'", [$candidateId, (int) $election['id']]);
        $u = $c === null ? null : UserRepo::find((int) $c['user_id']);
        if ($c === null || $u === null) {
            throw new ElectionException('candidate');
        }
        if ($c['appointed_at'] !== null || (int) $u['usertype'] !== UserRepo::ROLE_PLAYER) {
            throw new ElectionException('appointed');
        }
        if (self::blocker($u, ['apply_days' => 0, 'apply_level' => 0] + $election, 'apply') === 'banned') {
            throw new ElectionException('banned');
        }
        UserAdmin::setRole($u, UserRepo::ROLE_MODERATOR);
        Db::get()->exec('UPDATE election_candidates SET appointed_at = NOW(), appointed_by = ? WHERE id = ?', [$admin, $candidateId]);
        Notifications::notify((int) $u['id'], 'success', 'elect.notify_appointed', ['title' => self::title($election)], '/elections/' . (int) $election['id']);
        return $u + ['candidate' => $c];
    }

    /**
     * Every vote with its voter and the reasons it looks suspicious: 'candidate_ip' (the voter used an IP the candidate
     * used, logins of the last 90 days or the vote itself) and 'shared_ip' (SHARED_IP or more voters voted from one IP).
     * @return list<array>
     */
    public static function votes(array $election): array
    {
        $db = Db::get();
        $votes = $db->all('SELECT v.*, u.username, c.user_id AS candidate_user FROM election_votes v LEFT JOIN user u ON u.id = v.user_id
                             LEFT JOIN election_candidates c ON c.id = v.candidate_id WHERE v.election_id = ? ORDER BY v.created_at', [(int) $election['id']]);
        if ($votes === []) {
            return [];
        }
        $ids = array_values(array_unique(array_map('intval', [...array_column($votes, 'user_id'), ...array_column($votes, 'candidate_user')])));
        $ips = [];
        foreach ($db->all('SELECT DISTINCT user_id, ip_address FROM login_history WHERE login_time > NOW() - INTERVAL ' . self::IP_DAYS . ' DAY
                             AND user_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $r) {
            $ips[(int) $r['user_id']][(string) $r['ip_address']] = true;
        }
        foreach ($votes as $v) {
            if ($v['ip'] !== '') {
                $ips[(int) $v['user_id']][(string) $v['ip']] = true;
            }
        }
        $perIp = array_count_values(array_filter(array_column($votes, 'ip')));
        foreach ($votes as &$v) {
            $flags = [];
            if (array_intersect_key($ips[(int) $v['user_id']] ?? [], $ips[(int) $v['candidate_user']] ?? []) !== []) {
                $flags[] = 'candidate_ip';
            }
            if ($v['ip'] !== '' && ($perIp[$v['ip']] ?? 0) >= self::SHARED_IP) {
                $flags[] = 'shared_ip';
            }
            $v['flags'] = $flags;
        }
        return $votes;
    }

    /** Voids a vote (not counted) or counts it again. */
    public static function void(array $election, int $voterId, bool $voided, string $admin): bool
    {
        return Db::get()->exec('UPDATE election_votes SET voided = ?, voided_by = ? WHERE election_id = ? AND user_id = ?',
            [$voided ? 1 : 0, $voided ? $admin : '', (int) $election['id'], $voterId]) > 0;
    }

    public static function all(): array
    {
        return self::ready() ? array_map([self::class, 'decode'], Db::get()->all(
            "SELECT e.*, (SELECT COUNT(*) FROM election_candidates c WHERE c.election_id = e.id) AS candidates,
                    (SELECT COUNT(*) FROM election_candidates c WHERE c.election_id = e.id AND c.status = 'pending') AS pending,
                    (SELECT COUNT(*) FROM election_votes v WHERE v.election_id = e.id) AS votes
               FROM elections e ORDER BY e.apply_from DESC, e.id DESC LIMIT 200"
        )) : [];
    }

    /** @return array{0: int, 1: list<string>} the id and the bad fields (nothing saved when there are any) */
    public static function save(array $in, int $id): array
    {
        $bad = [];
        if ($id > 0 && self::find($id, true) === null) {
            return [0, [t('elect.not_found')]];
        }
        $f = [];
        foreach (['uk', 'en', 'ru'] as $l) {
            $f['title_' . $l] = mb_substr(trim((string) ($in['title_' . $l] ?? '')), 0, 120);
            $f['text_' . $l] = mb_substr(trim(str_replace("\r", '', (string) ($in['text_' . $l] ?? ''))), 0, 5000);
        }
        if ($f['title_uk'] === '') {
            $bad[] = t('elect.title_field');
        }
        $times = [];
        foreach (['apply_from', 'apply_until', 'vote_from', 'vote_until'] as $k) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim((string) ($in[$k] ?? '')), new \DateTimeZone('Europe/Kyiv'));
            $times[$k] = $d === false ? null : $d->getTimestamp();
        }
        if (in_array(null, $times, true) || $times['apply_until'] <= $times['apply_from'] || $times['vote_until'] <= $times['vote_from'] || $times['vote_from'] < $times['apply_until']) {
            $bad[] = t('elect.dates');
        }
        $num = [];
        foreach (['seats' => [1, 20], 'apply_days' => [0, 3650], 'apply_level' => [0, 200], 'vote_days' => [0, 3650], 'vote_level' => [0, 200]] as $k => [$min, $max]) {
            $num[$k] = (int) ($in[$k] ?? -1);
            if (trim((string) ($in[$k] ?? '')) === '' || $num[$k] < $min || $num[$k] > $max) {
                $bad[] = t('elect.' . $k);
            }
        }
        if ($bad) {
            return [$id, $bad];
        }
        $row = [...array_values($f), ...array_map(static fn ($t) => date('Y-m-d H:i:s', $t), array_values($times)), ...array_values($num), empty($in['enabled']) ? 0 : 1];
        $db = Db::get();
        if ($id > 0) {
            $db->exec('UPDATE elections SET title_uk = ?, text_uk = ?, title_en = ?, text_en = ?, title_ru = ?, text_ru = ?, apply_from = ?, apply_until = ?, vote_from = ?, vote_until = ?,
                       seats = ?, apply_days = ?, apply_level = ?, vote_days = ?, vote_level = ?, enabled = ? WHERE id = ?', [...$row, $id]);
        } else {
            $db->exec('INSERT INTO elections (title_uk, text_uk, title_en, text_en, title_ru, text_ru, apply_from, apply_until, vote_from, vote_until, seats, apply_days, apply_level, vote_days, vote_level, enabled)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', $row);
            $id = $db->lastId();
        }
        return [$id, []];
    }

    /** Deletes an election without applications; one with applications is only switched off. @return bool deleted */
    public static function delete(int $id): bool
    {
        $db = Db::get();
        if ((int) $db->value('SELECT COUNT(*) FROM election_candidates WHERE election_id = ?', [$id]) > 0) {
            $db->exec('UPDATE elections SET enabled = 0 WHERE id = ?', [$id]);
            return false;
        }
        $db->exec('DELETE FROM elections WHERE id = ?', [$id]);
        return true;
    }

    public static function title(array $e): string
    {
        $t = trim((string) ($e['title_' . Lang::locale()] ?? ''));
        return $t !== '' ? $t : (string) $e['title_uk'];
    }

    public static function text(array $e): string
    {
        $t = trim((string) ($e['text_' . Lang::locale()] ?? ''));
        return $t !== '' ? $t : (string) $e['text_uk'];
    }

    /** Times as timestamps and the phase of applications / voting (soon, open, over) and of the election. */
    private static function decode(array $e): array
    {
        $now = time();
        foreach (['apply_from' => 'apply_start', 'apply_until' => 'apply_end', 'vote_from' => 'vote_start', 'vote_until' => 'vote_end'] as $k => $ts) {
            $e[$ts] = (int) strtotime((string) $e[$k]);
        }
        $phase = static fn (int $from, int $until) => $now < $from ? 'soon' : ($now < $until ? 'open' : 'over');
        $e['phase_apply'] = $phase($e['apply_start'], $e['apply_end']);
        $e['phase_vote'] = $phase($e['vote_start'], $e['vote_end']);
        $e['phase'] = $e['phase_vote'] === 'over' ? 'over' : ($e['phase_apply'] === 'soon' ? 'soon' : 'open');
        return $e;
    }
}
