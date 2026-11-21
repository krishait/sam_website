<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Admin\Audit;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Security\ImageUpload;
use Sam\Security\RateLimiter;

/**
 * Site chat on the old site's tables: messages (receiver_id = 0 and no group: general chat;
 * receiver_id = user: private message; group_id: group chat), chat_groups, chat_group_members.
 * A channel is written as "general", "u<userId>" or "g<groupId>"; "s<playerId>" is a player's conversation with the
 * support account seen by the support staff (ChatSupport), answered in the name of the support account.
 * Group unread counts: chat_group_reads; e-mail about new messages: ChatMail (sql_chat_v2.sql).
 */
final class Chat
{
    public const MAX_TEXT = 2000;
    private const STORAGE = '/storage/chat';      // v3 attachments, outside public/: served only to readers
    private const V3_PREFIX = 'v3/chat/';         // file_path value of v3 attachments

    /** @return array{type: string, id: int}|null */
    public static function channel(string $c): ?array
    {
        if ($c === 'general') {
            return ['type' => 'general', 'id' => 0];
        }
        if (preg_match('/^([ugs])([1-9]\d{0,9})$/', $c, $m)) {
            return ['type' => ['u' => 'user', 'g' => 'group', 's' => 'support'][$m[1]], 'id' => (int) $m[2]];
        }
        return null;
    }

    public static function isStaff(array $user): bool
    {
        return in_array((int) $user['usertype'], [2, 4], true);
    }

    public static function supportUserId(): int
    {
        // Admin → Сайт → Техпідтримка чату → «Основний акаунт техпідтримки»; else config chat.support_user_id
        return ChatSupport::mainId() ?? (int) Config::get('chat.support_user_id', 1);
    }

    public static function chatBanned(array $user): bool
    {
        return (int) ($user['chatban'] ?? 0) === 1
            && (empty($user['chatban_until']) || strtotime((string) $user['chatban_until']) > time());
    }

    /** What the user may do in a channel. @return array{read: bool, write: bool, reason: string, title: string, peer: ?array, group: ?array} */
    public static function access(array $user, array $ch): array
    {
        $me = (int) $user['id'];
        $out = ['read' => false, 'write' => false, 'reason' => '', 'title' => '', 'peer' => null, 'group' => null];
        if ($ch['type'] === 'general') {
            $out['read'] = true;
            $out['title'] = t('chat.general');
        } elseif ($ch['type'] === 'user') {
            $peer = $ch['id'] !== $me ? Db::get()->one('SELECT id, username, realName, photo, usertype FROM user WHERE id = ?', [$ch['id']]) : null;
            if ($peer === null) {
                return $out;
            }
            $out['read'] = true;
            $out['peer'] = $peer;
            $out['title'] = ($peer['realName'] ?: $peer['username']);
        } elseif ($ch['type'] === 'support') {
            // The shared support inbox: anyone in the support set reads and answers (as «Підтримка»).
            $peer = $ch['id'] !== self::supportUserId() && ChatSupport::isMember($user)
                ? Db::get()->one('SELECT id, username, realName, photo, usertype FROM user WHERE id = ?', [$ch['id']]) : null;
            if ($peer === null) {
                return $out;
            }
            $out['read'] = true;
            $out['write'] = true;
            $out['peer'] = $peer;
            $out['title'] = t('chat.support') . ' · ' . ($peer['realName'] ?: $peer['username']);
            return $out;
        } else {
            $group = Db::get()->one(
                'SELECT g.group_id, g.group_name, g.creator_id FROM chat_groups g JOIN chat_group_members m ON m.group_id = g.group_id AND m.user_id = ? WHERE g.group_id = ?',
                [$me, $ch['id']]
            );
            if ($group === null) {
                return $out;
            }
            $out['read'] = true;
            $out['group'] = $group;
            $out['title'] = (string) $group['group_name'];
        }

        // Writing: verified e-mail, no chat ban (private messages to staff stay open, so a banned player can still ask support).
        $toStaff = $ch['type'] === 'user' && $out['peer'] !== null && (in_array((int) $out['peer']['usertype'], [2, 4], true) || $ch['id'] === self::supportUserId());
        if ((int) ($user['verified'] ?? 0) !== 1) {
            $out['reason'] = t('chat.need_verified');
        } elseif (self::chatBanned($user) && !$toStaff) {
            $out['reason'] = empty($user['chatban_until']) ? t('chat.banned_forever') : t('chat.banned_until', ['date' => date('d.m.Y H:i', strtotime((string) $user['chatban_until']))]);
        } else {
            $out['write'] = true;
        }
        return $out;
    }

    /** Newest messages (or newer than $after / older than $before), oldest first. @return list<array<string, mixed>> */
    public static function messages(array $user, array $ch, int $after = 0, int $before = 0, int $limit = 60): array
    {
        [$where, $params] = self::where($user, $ch);
        if ($after > 0) {
            $where .= ' AND m.message_id > ?';
            $params[] = $after;
        }
        if ($before > 0) {
            $where .= ' AND m.message_id < ?';
            $params[] = $before;
        }
        // Support answers: which staff member wrote it (shown to staff only; players see «Підтримка»).
        $replier = ChatSupport::ready() ? ', su.username AS replier' : ', NULL AS replier';
        $join = ChatSupport::ready() ? ' LEFT JOIN chat_support_replies sr ON sr.message_id = m.message_id LEFT JOIN user su ON su.id = sr.staff_id' : '';
        $rows = Db::get()->all(
            "SELECT m.message_id, m.sender_id, m.receiver_id, m.group_id, m.message_text, m.file_path, m.media_url, m.timestamp, m.read_marker,
                    u.username, u.realName, u.photo, u.usertype$replier
               FROM messages m LEFT JOIN user u ON u.id = m.sender_id$join
              WHERE $where ORDER BY m.message_id DESC LIMIT " . max(1, min(200, $limit)),
            $params
        );
        return array_reverse($rows);
    }

    /** @return array{0: string, 1: list<int>} */
    private static function where(array $user, array $ch): array
    {
        $me = (int) $user['id'];
        return match ($ch['type']) {
            'general' => ['m.receiver_id = 0 AND m.group_id IS NULL', []],
            'user' => ['m.group_id IS NULL AND ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))', [$me, $ch['id'], $ch['id'], $me]],
            'support' => ['m.group_id IS NULL AND ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))', [self::supportUserId(), $ch['id'], $ch['id'], self::supportUserId()]],
            default => ['m.group_id = ?', [$ch['id']]],
        };
    }

    public static function markRead(array $user, int $peerId): void
    {
        Db::get()->exec('UPDATE messages SET read_marker = 1 WHERE receiver_id = ? AND sender_id = ? AND group_id IS NULL AND read_marker = 0', [(int) $user['id'], $peerId]);
    }

    /** Support staff opened a player's support conversation: the player's messages to support are read. */
    public static function markSupportRead(int $playerId): void
    {
        Db::get()->exec('UPDATE messages SET read_marker = 1 WHERE receiver_id = ? AND sender_id = ? AND group_id IS NULL AND read_marker = 0', [self::supportUserId(), $playerId]);
    }

    /** The member has seen a group up to this message. */
    public static function markGroupRead(int $userId, int $groupId, int $messageId): void
    {
        if ($messageId > 0 && ChatSupport::ready()) {
            Db::get()->exec('INSERT INTO chat_group_reads (user_id, group_id, last_read) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE last_read = GREATEST(last_read, VALUES(last_read))',
                [$userId, $groupId, $messageId]);
        }
    }

    /** The chat badge: unread private messages + unread group messages + (support staff) the unread support inbox. */
    public static function unreadCount(int $userId): int
    {
        $db = Db::get();
        $n = (int) $db->value('SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND read_marker = 0 AND group_id IS NULL', [$userId]);
        if (!ChatSupport::ready()) {
            return $n;
        }
        $n += array_sum(self::groupUnread($userId));
        if ($userId !== self::supportUserId()) {
            $u = $db->one('SELECT id, usertype FROM user WHERE id = ?', [$userId]);
            if ($u !== null && ChatSupport::isMember($u)) {
                $n += ChatSupport::unread();
            }
        }
        return $n;
    }

    /**
     * Unread messages per group of the member (others' messages after the last one read; a member without a read
     * mark yet, e.g. added on the old site, counts from the time they joined). @return array<int, int> group id => n
     */
    public static function groupUnread(int $userId): array
    {
        if (!ChatSupport::ready()) {
            return [];
        }
        return array_map('intval', array_column(Db::get()->all(
            'SELECT gm.group_id, COUNT(x.message_id) AS n FROM chat_group_members gm
               LEFT JOIN chat_group_reads r ON r.user_id = gm.user_id AND r.group_id = gm.group_id
               JOIN messages x ON x.group_id = gm.group_id AND x.sender_id <> gm.user_id AND x.message_id > COALESCE(r.last_read, 0)
                    AND (r.user_id IS NOT NULL OR x.timestamp > gm.joined_at)
              WHERE gm.user_id = ? GROUP BY gm.group_id',
            [$userId]
        ), 'n', 'group_id'));
    }

    /** Private conversations, newest first. @return list<array<string, mixed>> */
    public static function conversations(array $user, int $limit = 40): array
    {
        $me = (int) $user['id'];
        return Db::get()->all(
            "SELECT t.peer, MAX(t.message_id) AS last_id, SUM(t.unread) AS unread, u.username, u.realName, u.photo, u.usertype
               FROM (SELECT IF(sender_id = ?, receiver_id, sender_id) AS peer, message_id, (receiver_id = ? AND read_marker = 0) AS unread
                       FROM messages WHERE group_id IS NULL AND receiver_id <> 0 AND (sender_id = ? OR receiver_id = ?)) t
               JOIN user u ON u.id = t.peer
              GROUP BY t.peer, u.username, u.realName, u.photo, u.usertype
              ORDER BY last_id DESC LIMIT $limit",
            [$me, $me, $me, $me]
        );
    }

    /** @return list<array{group_id: int, group_name: string, creator_id: int}> */
    public static function groups(array $user): array
    {
        return Db::get()->all(
            'SELECT g.group_id, g.group_name, g.creator_id FROM chat_groups g JOIN chat_group_members m ON m.group_id = g.group_id WHERE m.user_id = ? ORDER BY g.group_name',
            [(int) $user['id']]
        );
    }

    /** @return list<array<string, mixed>> */
    public static function groupMembers(int $groupId): array
    {
        return Db::get()->all(
            'SELECT u.id, u.username, u.realName FROM chat_group_members m JOIN user u ON u.id = m.user_id WHERE m.group_id = ? ORDER BY u.username',
            [$groupId]
        );
    }

    /** @return list<array{id: int, username: string, realName: ?string}> */
    public static function searchUsers(array $user, string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        return Db::get()->all(
            'SELECT id, username, realName FROM user WHERE id <> ? AND (username LIKE ? OR realName LIKE ?) ORDER BY username = ? DESC, realName = ? DESC, username LIMIT 10',
            [(int) $user['id'], $like, $like, $q, $q]
        );
    }

    /**
     * One player by what people see: the login, or the display name (realName) when exactly one account has it.
     * @return array{id: int, username: string, realName: ?string}|null
     */
    public static function findByName(array $user, string $name): ?array
    {
        $name = trim($name);
        if ($name === '') {
            return null;
        }
        $byLogin = Db::get()->one('SELECT id, username, realName FROM user WHERE id <> ? AND username = ? LIMIT 1', [(int) $user['id'], $name]);
        if ($byLogin !== null) {
            return $byLogin;
        }
        $byName = Db::get()->all('SELECT id, username, realName FROM user WHERE id <> ? AND realName = ? LIMIT 2', [(int) $user['id'], $name]);
        return count($byName) === 1 ? $byName[0] : null;
    }

    /** @return int new message id */
    public static function send(array $user, string $channel, string $text, ?array $file): int
    {
        $ch = self::channel($channel) ?? throw new ChatException('channel');
        $access = self::access($user, $ch);
        if (!$access['read']) {
            throw new ChatException('channel');
        }
        if (!$access['write']) {
            throw new ChatException('cannot_write');
        }
        $text = trim(str_replace("\r\n", "\n", $text));
        $text = preg_replace('/[^\P{C}\n]/u', '', $text) ?? '';
        if (mb_strlen($text) > self::MAX_TEXT) {
            throw new ChatException('too_long');
        }
        $hasFile = $file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($text === '' && !$hasFile) {
            throw new ChatException('empty');
        }
        $limiter = new RateLimiter((int) Config::get('chat.rate_per_minute', 15), 1);
        $key = 'chat:' . (int) $user['id'];
        if ($limiter->tooMany($key)) {
            throw new ChatException('too_fast');
        }
        $limiter->hit($key);

        $path = null;
        if ($hasFile) {
            try {
                $path = self::V3_PREFIX . ImageUpload::save($file, BASE_PATH . self::STORAGE, (string) (int) $user['id'], 5 * 1024 * 1024, 1600);
            } catch (RuntimeException $e) {
                throw new ChatException('image_' . $e->getMessage());
            }
        }

        $db = Db::get();
        $me = (int) $user['id'];
        // A support answer is a message from the support account; who wrote it is kept apart.
        $sender = $ch['type'] === 'support' ? self::supportUserId() : $me;
        $db->exec(
            'INSERT INTO messages (sender_id, receiver_id, group_id, message_text, file_path, media_url, read_marker) VALUES (?, ?, ?, ?, ?, NULL, 0)',
            [$sender, $ch['type'] === 'group' ? null : (in_array($ch['type'], ['user', 'support'], true) ? $ch['id'] : 0), $ch['type'] === 'group' ? $ch['id'] : null, $text, $path]
        );
        $id = $db->lastId();
        if ($ch['type'] === 'support') {
            $db->exec('INSERT IGNORE INTO chat_support_replies (message_id, staff_id) VALUES (?, ?)', [$id, $me]);
            ChatMail::queue([$ch['id'] => 'u' . self::supportUserId()], $id);
        } elseif ($ch['type'] === 'user') {
            ChatMail::queue([$ch['id'] => 'u' . $me], $id);
        } elseif ($ch['type'] === 'group') {
            self::markGroupRead($me, $ch['id'], $id);
            $members = array_map('intval', array_column($db->all('SELECT user_id FROM chat_group_members WHERE group_id = ? AND user_id <> ?', [$ch['id'], $me]), 'user_id'));
            ChatMail::queue(array_fill_keys($members, 'g' . $ch['id']), $id);
        }
        return $id;
    }

    /** Own message, or any message for staff. */
    public static function delete(array $user, int $messageId): void
    {
        $m = Db::get()->one('SELECT message_id, sender_id, receiver_id, group_id, file_path, message_text FROM messages WHERE message_id = ?', [$messageId]);
        if ($m === null) {
            throw new ChatException('not_found');
        }
        $own = (int) $m['sender_id'] === (int) $user['id'];
        if (!$own && !self::isStaff($user)) {
            throw new ChatException('forbidden');
        }
        Db::get()->exec('DELETE FROM messages WHERE message_id = ?', [$messageId]);
        $file = self::v3File((string) $m['file_path']);
        if ($file !== null) {
            @unlink($file);
        }
        if (!$own) {
            $author = Db::get()->one('SELECT id, username FROM user WHERE id = ?', [(int) $m['sender_id']]);
            Audit::log('chat_delete', $author, ['message' => $messageId, 'text' => mb_substr((string) $m['message_text'], 0, 200)]);
        }
    }

    public static function createGroup(array $user, string $name, array $memberIds): int
    {
        $name = trim(preg_replace('/\p{C}/u', '', $name) ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
            throw new ChatException('group_name');
        }
        if ((int) ($user['verified'] ?? 0) !== 1 || self::chatBanned($user)) {
            throw new ChatException('cannot_write');
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn ($id) => $id > 0 && $id !== (int) $user['id'])));
        if (count($ids) > 50) {
            throw new ChatException('group_size');
        }
        if ((int) Db::get()->value('SELECT COUNT(*) FROM chat_groups WHERE creator_id = ?', [(int) $user['id']]) >= 20) {
            throw new ChatException('group_limit');
        }
        return Db::get()->transaction(static function (Db $db) use ($user, $name, $ids): int {
            $db->exec('INSERT INTO chat_groups (group_name, creator_id) VALUES (?, ?)', [$name, (int) $user['id']]);
            $gid = $db->lastId();
            $db->exec('INSERT INTO chat_group_members (group_id, user_id) VALUES (?, ?)', [$gid, (int) $user['id']]);
            foreach ($ids as $id) {
                $db->exec('INSERT IGNORE INTO chat_group_members (group_id, user_id) SELECT ?, id FROM user WHERE id = ?', [$gid, $id]);
            }
            if (ChatSupport::ready()) { // read marks from the start: every later message counts as unread for the others
                $db->exec('INSERT IGNORE INTO chat_group_reads (user_id, group_id, last_read) SELECT user_id, group_id, 0 FROM chat_group_members WHERE group_id = ?', [$gid]);
            }
            return $gid;
        });
    }

    /** Creator adds a member (by user id). */
    public static function addMember(array $user, int $groupId, int $memberId): void
    {
        self::requireCreator($user, $groupId);
        Db::get()->exec('INSERT IGNORE INTO chat_group_members (group_id, user_id) SELECT ?, id FROM user WHERE id = ?', [$groupId, $memberId]);
        if (ChatSupport::ready()) { // a new member starts with everything before read
            Db::get()->exec('INSERT INTO chat_group_reads (user_id, group_id, last_read) SELECT ?, ?, COALESCE(MAX(message_id), 0) FROM messages WHERE group_id = ?
                               ON DUPLICATE KEY UPDATE last_read = GREATEST(last_read, VALUES(last_read))', [$memberId, $groupId, $groupId]);
        }
    }

    /** Creator removes a member, or anyone removes themself (leave). */
    public static function removeMember(array $user, int $groupId, int $memberId): void
    {
        if ($memberId !== (int) $user['id']) {
            self::requireCreator($user, $groupId);
        }
        Db::get()->exec('DELETE FROM chat_group_members WHERE group_id = ? AND user_id = ?', [$groupId, $memberId]);
    }

    private static function requireCreator(array $user, int $groupId): void
    {
        $creator = Db::get()->value('SELECT creator_id FROM chat_groups WHERE group_id = ?', [$groupId]);
        if ($creator === null || ((int) $creator !== (int) $user['id'] && !self::isStaff($user))) {
            throw new ChatException('forbidden');
        }
    }

    /**
     * Attachment of a message the user may read: v3 files from storage/chat, old ones from the old site's uploads/chat.
     * @return array{path: string, image: bool}|null
     */
    public static function attachment(array $user, int $messageId): ?array
    {
        $m = Db::get()->one('SELECT message_id, sender_id, receiver_id, group_id, file_path FROM messages WHERE message_id = ?', [$messageId]);
        if ($m === null || (string) $m['file_path'] === '' || !self::canRead($user, $m)) {
            return null;
        }
        $path = self::v3File((string) $m['file_path']) ?? self::legacyFile((string) $m['file_path']);
        if ($path === null) {
            return null;
        }
        return ['path' => $path, 'image' => (bool) preg_match('/\.(jpe?g|png|gif|webp)$/i', $path)];
    }

    /** @param array{sender_id: mixed, receiver_id: mixed, group_id: mixed} $m */
    private static function canRead(array $user, array $m): bool
    {
        $me = (int) $user['id'];
        $readable = match (true) {
            $m['group_id'] !== null => Db::get()->value('SELECT 1 FROM chat_group_members WHERE group_id = ? AND user_id = ?', [(int) $m['group_id'], $me]) !== null,
            (int) $m['receiver_id'] === 0 => true,
            default => in_array($me, [(int) $m['sender_id'], (int) $m['receiver_id']], true)
                || (in_array(self::supportUserId(), [(int) $m['sender_id'], (int) $m['receiver_id']], true) && ChatSupport::isMember($user)),
        };
        return $readable || self::isStaff($user);
    }

    public static function canTranslate(): bool
    {
        return (string) Config::get('chat.translate_key', '') !== '';
    }

    /**
     * Message text in the given language via Google Translate (key: config chat.translate_key).
     * Results are cached per text and language, so the same message is paid for once.
     */
    public static function translate(array $user, int $messageId, string $lang): string
    {
        if (!self::canTranslate() || !in_array($lang, ['uk', 'en', 'ru'], true)) {
            throw new ChatException('translate_off');
        }
        $m = Db::get()->one('SELECT sender_id, receiver_id, group_id, message_text FROM messages WHERE message_id = ?', [$messageId]);
        if ($m === null || !self::canRead($user, $m)) {
            throw new ChatException('not_found');
        }
        $text = trim((string) $m['message_text']);
        if ($text === '') {
            throw new ChatException('empty');
        }
        $dir = BASE_PATH . '/storage/cache/translate';
        $cache = $dir . '/' . sha1($lang . '|' . $text) . '.txt';
        if (is_file($cache)) {
            return (string) file_get_contents($cache);
        }
        $limiter = new RateLimiter(30, 1);
        $key = 'tr:' . (int) $user['id'];
        if ($limiter->tooMany($key)) {
            throw new ChatException('too_fast');
        }
        $limiter->hit($key);

        $ch = curl_init('https://translation.googleapis.com/language/translate/v2?key=' . rawurlencode((string) Config::get('chat.translate_key')));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['q' => mb_substr($text, 0, self::MAX_TEXT), 'target' => $lang, 'format' => 'text']),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        $out = $data['data']['translations'][0]['translatedText'] ?? null;
        if ($status !== 200 || !is_string($out)) {
            throw new ChatException('translate_failed');
        }
        $out = html_entity_decode($out, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (is_dir($dir) || @mkdir($dir, 0775, true)) {
            @file_put_contents($cache, $out, LOCK_EX);
        }
        return $out;
    }

    private static function v3File(string $filePath): ?string
    {
        if (!preg_match('#^' . preg_quote(self::V3_PREFIX, '#') . '(\d+_[a-f0-9]{16}\.(webp|png))$#', $filePath, $m)) {
            return null;
        }
        $file = BASE_PATH . self::STORAGE . '/' . $m[1];
        return is_file($file) ? $file : null;
    }

    private static function legacyFile(string $filePath): ?string
    {
        if (!preg_match('#^uploads/chat/([\w.\-]{1,120})$#', $filePath, $m) || str_contains($m[1], '..')) {
            return null;
        }
        return LegacyMedia::find('chat/' . $m[1], PHP_INT_MAX);
    }
}
