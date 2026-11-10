<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Repo\GalleryRepo;
use Sam\Security\ImageUpload;

/**
 * Screenshot / art contests (/art-contests, Admin → Конкурси робіт). The admin sets the submission and voting periods
 * (Kyiv) and prizes for places 1-3. While submissions are open a player with a verified e-mail uploads one image per
 * account (stored and checked like the gallery uploads) and may withdraw it; while voting is open every logged-in
 * account with a verified e-mail has one vote per contest (movable, never for its own entry). Moderators hide entries
 * (out of the voting and the results). After the voting the entries are ranked by votes (ties: the earlier entry), and
 * the prizes are given only when the admin confirms a place («Підтвердити видачу»): once per place and entry, like
 * the VIP rewards, with a notification. Tables: sql_art_contests.sql.
 */
final class ArtContests
{
    public const PLACES = 3;
    public const MAX_REWARDS = 2;
    public const MAX_BYTES = 8 * 1024 * 1024;
    public const MAX_SIDE = 2560;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('art_contests', 'art_entries', 'art_votes', 'art_prizes')"
        ) == 4;
    }

    /** Enabled contests for the public list: running ones first, then upcoming, then finished (newest first). */
    public static function list(): array
    {
        if (!self::ready()) {
            return [];
        }
        $list = array_map([self::class, 'decode'], Db::get()->all(
            'SELECT c.*, (SELECT COUNT(*) FROM art_entries e WHERE e.contest_id = c.id AND e.hidden = 0) AS entries
               FROM art_contests c WHERE c.enabled = 1 ORDER BY c.vote_until DESC LIMIT 100'
        ));
        $rank = static fn ($c) => $c['phase'] === 'over' ? 2 : ($c['phase'] === 'soon' ? 1 : 0);
        usort($list, static fn ($a, $b) => [$rank($a), $rank($a) === 2 ? -$a['vote_end'] : $a['vote_end']] <=> [$rank($b), $rank($b) === 2 ? -$b['vote_end'] : $b['vote_end']]);
        return $list;
    }

    public static function find(int $id, bool $withDisabled = false): ?array
    {
        $c = self::ready() ? Db::get()->one('SELECT * FROM art_contests WHERE id = ?' . ($withDisabled ? '' : ' AND enabled = 1'), [$id]) : null;
        return $c === null ? null : self::decode($c);
    }

    /**
     * Entries with their votes and author (username), best first once the voting is over, otherwise newest first.
     * @return list<array>
     */
    public static function entries(array $contest, bool $withHidden = false): array
    {
        $rows = Db::get()->all(
            'SELECT e.*, u.username, (SELECT COUNT(*) FROM art_votes v WHERE v.entry_id = e.id) AS votes
               FROM art_entries e LEFT JOIN user u ON u.id = e.user_id
              WHERE e.contest_id = ?' . ($withHidden ? '' : ' AND e.hidden = 0') . ' ORDER BY e.id DESC',
            [(int) $contest['id']]
        );
        return $contest['phase'] === 'over' ? self::rank($rows) : $rows;
    }

    /** Visible entries ranked by votes (ties: the earlier entry), each with its place. @return list<array> */
    public static function standings(array $contest): array
    {
        return self::rank(Db::get()->all(
            'SELECT e.*, u.username, (SELECT COUNT(*) FROM art_votes v WHERE v.entry_id = e.id) AS votes
               FROM art_entries e LEFT JOIN user u ON u.id = e.user_id WHERE e.contest_id = ? AND e.hidden = 0',
            [(int) $contest['id']]
        ));
    }

    /** Sorted by votes (ties: the earlier entry) with places; hidden entries (admin list only) last, without a place. */
    private static function rank(array $rows): array
    {
        usort($rows, static fn ($a, $b) => [(int) $a['hidden'], (int) $b['votes'], (int) $a['id']] <=> [(int) $b['hidden'], (int) $a['votes'], (int) $b['id']]);
        $place = 0;
        foreach ($rows as &$r) {
            $r['place'] = (int) $r['hidden'] ? 0 : ++$place;
        }
        return $rows;
    }

    /** @return array{entry: ?array, vote: ?int} the account's own entry and the entry it voted for */
    public static function mine(array $contest, int $userId): array
    {
        $db = Db::get();
        return [
            'entry' => $db->one('SELECT * FROM art_entries WHERE contest_id = ? AND user_id = ?', [(int) $contest['id'], $userId]),
            'vote' => ($v = $db->value('SELECT entry_id FROM art_votes WHERE contest_id = ? AND user_id = ?', [(int) $contest['id'], $userId])) === null ? null : (int) $v,
        ];
    }

    /** @return array<int, array> place => the given prize row */
    public static function given(int $contestId): array
    {
        return array_column(Db::get()->all('SELECT * FROM art_prizes WHERE contest_id = ? ORDER BY place', [$contestId]), null, 'place');
    }

    /** Uploads the account's entry. Throws ArtContestException (closed, verified, banned, already, image_upload / image_size / image_type). */
    public static function submit(array $user, array $contest, string $title, array $file): int
    {
        if ($contest['phase_submit'] !== 'open') {
            throw new ArtContestException('closed');
        }
        self::checkAccount($user);
        if (Chat::chatBanned($user)) {
            throw new ArtContestException('banned');
        }
        $userId = (int) $user['id'];
        $db = Db::get();
        if ($db->value('SELECT 1 FROM art_entries WHERE contest_id = ? AND user_id = ?', [(int) $contest['id'], $userId]) !== null) {
            throw new ArtContestException('already');
        }
        try {
            $name = ImageUpload::save($file, BASE_PATH . GalleryRepo::UPLOAD_DIR, 'ac' . (int) $contest['id'] . '_' . $userId, self::MAX_BYTES, self::MAX_SIDE);
        } catch (RuntimeException $e) {
            throw new ArtContestException('image_' . $e->getMessage());
        }
        try {
            $db->exec('INSERT INTO art_entries (contest_id, user_id, title, image) VALUES (?, ?, ?, ?)',
                [(int) $contest['id'], $userId, mb_substr(trim(preg_replace('/\p{C}/u', '', $title) ?? ''), 0, 100), 'uploads/gallery/' . $name]);
        } catch (\mysqli_sql_exception) {
            self::unlink('uploads/gallery/' . $name); // a parallel upload of the same account won (unique key)
            throw new ArtContestException('already');
        }
        return $db->lastId();
    }

    /** Takes the account's entry back (while submissions are open): the entry, its votes and the file go. */
    public static function withdraw(array $user, array $contest): void
    {
        if ($contest['phase_submit'] !== 'open') {
            throw new ArtContestException('closed');
        }
        $db = Db::get();
        $entry = $db->one('SELECT * FROM art_entries WHERE contest_id = ? AND user_id = ?', [(int) $contest['id'], (int) $user['id']]);
        if ($entry === null) {
            return;
        }
        $db->transaction(static function (Db $db) use ($entry): void {
            $db->exec('DELETE FROM art_votes WHERE entry_id = ?', [(int) $entry['id']]);
            $db->exec('DELETE FROM art_entries WHERE id = ?', [(int) $entry['id']]);
        });
        self::unlink((string) $entry['image']);
    }

    /** The account's one vote (moves when it voted already). Throws ArtContestException (closed, verified, entry, own). */
    public static function vote(array $user, array $contest, int $entryId): void
    {
        if ($contest['phase_vote'] !== 'open') {
            throw new ArtContestException('vote_closed');
        }
        self::checkAccount($user);
        $entry = Db::get()->one('SELECT * FROM art_entries WHERE id = ? AND contest_id = ? AND hidden = 0', [$entryId, (int) $contest['id']]);
        if ($entry === null) {
            throw new ArtContestException('entry');
        }
        if ((int) $entry['user_id'] === (int) $user['id']) {
            throw new ArtContestException('own');
        }
        Db::get()->exec('INSERT INTO art_votes (contest_id, user_id, entry_id) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE entry_id = VALUES(entry_id), created_at = NOW()',
            [(int) $contest['id'], (int) $user['id'], $entryId]);
    }

    /** Moderation: hides an entry (out of the voting and the results) or shows it again. @return ?array the entry */
    public static function hide(int $entryId, bool $hidden): ?array
    {
        $entry = self::ready() ? Db::get()->one('SELECT * FROM art_entries WHERE id = ?', [$entryId]) : null;
        if ($entry !== null) {
            Db::get()->exec('UPDATE art_entries SET hidden = ? WHERE id = ?', [$hidden ? 1 : 0, $entryId]);
        }
        return $entry;
    }

    /**
     * «Підтвердити видачу»: gives the prize of a place to the entry now on that place, once per place and entry (the
     * primary / unique keys stop a second click or a shifted ranking), with a notification. Throws ArtContestException
     * (not_over, place, no_prize, given).
     */
    public static function confirm(array $contest, int $place, string $admin): array
    {
        if ($contest['phase'] !== 'over') {
            throw new ArtContestException('not_over');
        }
        $rewards = $contest['prizes'][$place] ?? [];
        if ($rewards === []) {
            throw new ArtContestException('no_prize');
        }
        $entry = self::standings($contest)[$place - 1] ?? null;
        if ($entry === null || $place < 1 || $place > self::PLACES) {
            throw new ArtContestException('place');
        }
        \Sam\Admin\ModPerms::denySelf([(int) $entry['user_id']]); // a moderator never confirms his own prize
        Db::get()->transaction(static function (Db $db) use ($contest, $place, $entry, $rewards, $admin): void {
            if ($db->value('SELECT 1 FROM art_prizes WHERE contest_id = ? AND (place = ? OR entry_id = ?) FOR UPDATE', [(int) $contest['id'], $place, (int) $entry['id']]) !== null) {
                throw new ArtContestException('given');
            }
            $db->exec('INSERT INTO art_prizes (contest_id, place, entry_id, user_id, rewards, votes, given_by) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [(int) $contest['id'], $place, (int) $entry['id'], (int) $entry['user_id'], json_encode($rewards), (int) $entry['votes'], $admin]);
            VipRewards::grant($db, (int) $entry['user_id'], $rewards);
        });
        Notifications::notify((int) $entry['user_id'], 'success', 'art.notify_prize', ['place' => $place, 'contest' => self::title($contest),
            'reward' => implode(', ', array_map([\Sam\Controller\BattlePassController::class, 'rewardLabel'], $rewards))], '/art-contests/' . (int) $contest['id']);
        return $entry;
    }

    private static function checkAccount(array $user): void
    {
        if ((int) ($user['verified'] ?? 0) !== 1) {
            throw new ArtContestException('verified');
        }
    }

    public static function title(array $c): string
    {
        $t = trim((string) ($c['title_' . Lang::locale()] ?? ''));
        return $t !== '' ? $t : (string) $c['title_uk'];
    }

    public static function text(array $c): string
    {
        $t = trim((string) ($c['text_' . Lang::locale()] ?? ''));
        return $t !== '' ? $t : (string) $c['text_uk'];
    }

    // ---- admin ----

    /** Every contest with its entry / vote counts, newest first. */
    public static function all(): array
    {
        return self::ready() ? array_map([self::class, 'decode'], Db::get()->all(
            'SELECT c.*, (SELECT COUNT(*) FROM art_entries e WHERE e.contest_id = c.id) AS entries,
                    (SELECT COUNT(*) FROM art_votes v WHERE v.contest_id = c.id) AS votes
               FROM art_contests c ORDER BY c.submit_from DESC, c.id DESC LIMIT 200'
        )) : [];
    }

    /** @return array{0: int, 1: list<string>} the id and the bad fields (nothing saved when there are any) */
    public static function save(array $in, int $id): array
    {
        $bad = [];
        if ($id > 0 && self::find($id, true) === null) {
            return [0, [t('art.not_found')]];
        }
        $f = [];
        foreach (['uk', 'en', 'ru'] as $l) {
            $f['title_' . $l] = mb_substr(trim((string) ($in['title_' . $l] ?? '')), 0, 120);
            $f['text_' . $l] = mb_substr(trim(str_replace("\r", '', (string) ($in['text_' . $l] ?? ''))), 0, 5000);
        }
        if ($f['title_uk'] === '') {
            $bad[] = t('art.title_field');
        }
        $times = [];
        foreach (['submit_from', 'submit_until', 'vote_from', 'vote_until'] as $k) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim((string) ($in[$k] ?? '')), new \DateTimeZone('Europe/Kyiv'));
            $times[$k] = $d === false ? null : $d->getTimestamp();
        }
        if (in_array(null, $times, true) || $times['submit_until'] <= $times['submit_from'] || $times['vote_until'] <= $times['vote_from']
            || $times['vote_from'] < $times['submit_from'] || $times['vote_until'] < $times['submit_until']) {
            $bad[] = t('art.dates');
        }
        $prizes = [];
        for ($place = 1; $place <= self::PLACES; $place++) {
            foreach (array_slice(array_values(array_filter((array) ($in['prizes'][$place] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                $reward = BattlePass::reward($r, $bad, t('art.place_n', ['n' => $place]), 1);
                if ($reward !== null) {
                    $prizes[$place][] = $reward;
                }
            }
        }
        if ($bad) {
            return [$id, $bad];
        }
        $row = [...array_values($f), ...array_map(static fn ($t) => date('Y-m-d H:i:s', $t), array_values($times)), json_encode($prizes), empty($in['enabled']) ? 0 : 1];
        $db = Db::get();
        if ($id > 0) {
            $db->exec('UPDATE art_contests SET title_uk = ?, text_uk = ?, title_en = ?, text_en = ?, title_ru = ?, text_ru = ?,
                       submit_from = ?, submit_until = ?, vote_from = ?, vote_until = ?, prizes = ?, enabled = ? WHERE id = ?', [...$row, $id]);
        } else {
            $db->exec('INSERT INTO art_contests (title_uk, text_uk, title_en, text_en, title_ru, text_ru, submit_from, submit_until, vote_from, vote_until, prizes, enabled)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', $row);
            $id = $db->lastId();
        }
        return [$id, []];
    }

    /** Deletes a contest without entries; one with entries is only switched off. @return bool deleted */
    public static function delete(int $id): bool
    {
        $db = Db::get();
        if ((int) $db->value('SELECT COUNT(*) FROM art_entries WHERE contest_id = ?', [$id]) > 0) {
            $db->exec('UPDATE art_contests SET enabled = 0 WHERE id = ?', [$id]);
            return false;
        }
        $db->exec('DELETE FROM art_contests WHERE id = ?', [$id]);
        return true;
    }

    /** Removes an entry file this feature wrote (never other gallery files). */
    private static function unlink(string $path): void
    {
        if (preg_match('#^uploads/gallery/(ac\d+_\d+_[a-f0-9]{16}\.(webp|png))$#', $path, $m)) {
            @unlink(BASE_PATH . GalleryRepo::UPLOAD_DIR . '/' . $m[1]);
        }
    }

    /** Params decoded, times as timestamps, the phase of submissions / voting (soon, open, over) and of the contest. */
    private static function decode(array $c): array
    {
        $p = json_decode((string) $c['prizes'], true);
        $c['prizes'] = [];
        foreach (is_array($p) ? $p : [] as $place => $rewards) {
            $c['prizes'][(int) $place] = array_values(array_filter((array) $rewards, 'is_array'));
        }
        $now = time();
        foreach (['submit_from' => 'submit_start', 'submit_until' => 'submit_end', 'vote_from' => 'vote_start', 'vote_until' => 'vote_end'] as $k => $ts) {
            $c[$ts] = (int) strtotime((string) $c[$k]);
        }
        $phase = static fn (int $from, int $until) => $now < $from ? 'soon' : ($now < $until ? 'open' : 'over');
        $c['phase_submit'] = $phase($c['submit_start'], $c['submit_end']);
        $c['phase_vote'] = $phase($c['vote_start'], $c['vote_end']);
        $c['phase'] = $c['phase_vote'] === 'over' ? 'over' : ($c['phase_submit'] === 'soon' ? 'soon' : 'open');
        return $c;
    }
}
