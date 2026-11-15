<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Core\View;
use Sam\Mail\Mailer;

/**
 * E-mail about new chat messages (Налаштування → «Лист про нові повідомлення в чаті», off by default).
 *
 * A private message, a support answer or a group message puts one letter per account and conversation in
 * chat_email_queue, due DELAY seconds later. cron/chat_mail.php (every minute) sends it only when, at that moment:
 * the account still has it on and a confirmed e-mail; the message is still unread; the account was not on the site in
 * the last ONLINE seconds; no letter about this conversation went out in the last THROTTLE seconds. Every letter has
 * an unsubscribe link (/chat/email-off/<token>, a button there turns it off without signing in).
 * Through the site's mail chain (Mailer: SendGrid / SMTP / mail() as set in config).
 */
final class ChatMail
{
    public const DELAY = 300;
    public const ONLINE = 300;
    public const THROTTLE = 1800;

    public static function ready(): bool
    {
        return ChatSupport::ready();
    }

    public static function enabled(int $userId): bool
    {
        return self::ready() && (int) Db::get()->value('SELECT enabled FROM chat_email_prefs WHERE user_id = ?', [$userId]) === 1;
    }

    public static function set(int $userId, bool $on): void
    {
        if (!self::ready()) {
            return;
        }
        Db::get()->exec('INSERT INTO chat_email_prefs (user_id, enabled, token) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), updated_at = NOW()',
            [$userId, $on ? 1 : 0, bin2hex(random_bytes(16))]);
        if (!$on) {
            Db::get()->exec('DELETE FROM chat_email_queue WHERE user_id = ?', [$userId]);
        }
    }

    /** The unsubscribe page: whose token is it (null = unknown). */
    public static function byToken(string $token): ?array
    {
        if (!self::ready() || !preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        return Db::get()->one('SELECT p.user_id, p.enabled, u.username FROM chat_email_prefs p JOIN user u ON u.id = p.user_id WHERE p.token = ?', [$token]);
    }

    /**
     * After a message is stored: queue a letter for each recipient that has it on (one per conversation, the first
     * waiting message keeps its place). $conv is the recipient's own view of the conversation (u<peer>, g<id>).
     * @param array<int, string> $recipients user id => conv
     */
    public static function queue(array $recipients, int $messageId): void
    {
        if (!self::ready() || $recipients === []) {
            return;
        }
        try {
            $ids = array_map('intval', array_keys($recipients));
            $on = array_map('intval', array_column(Db::get()->all('SELECT user_id FROM chat_email_prefs WHERE enabled = 1 AND user_id IN (' . implode(',', $ids) . ')'), 'user_id'));
            foreach ($on as $uid) {
                Db::get()->exec('INSERT IGNORE INTO chat_email_queue (user_id, conv, message_id, due_at) VALUES (?, ?, ?, NOW() + INTERVAL ' . self::DELAY . ' SECOND)',
                    [$uid, $recipients[$uid], $messageId]);
            }
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e); // a letter is never worth a failed message
        }
    }

    /** Cron: sends the due letters (at most $max). @return string summary */
    public static function work(int $max = 100): string
    {
        if (!self::ready()) {
            return 'no tables (sql_chat_v2.sql)';
        }
        $db = Db::get();
        $sent = $skipped = 0;
        foreach ($db->all('SELECT * FROM chat_email_queue WHERE due_at <= NOW() ORDER BY due_at LIMIT ' . max(1, $max)) as $q) {
            $uid = (int) $q['user_id'];
            $conv = (string) $q['conv'];
            // Taken first: a second worker or a crash never sends it twice.
            if ($db->exec('DELETE FROM chat_email_queue WHERE user_id = ? AND conv = ? AND message_id = ?', [$uid, $conv, (int) $q['message_id']]) !== 1) {
                continue;
            }
            $why = self::check($uid, $conv, (int) $q['message_id']);
            if (is_string($why)) {
                $skipped++;
                continue;
            }
            [$user, $msg, $title] = $why;
            $prevLang = Lang::locale();
            Lang::set((string) ($user['lang'] ?: 'uk'));
            $link = url('/chat/' . $conv);
            $html = View::render('mail/chat_message', [
                'username' => (string) ($user['realName'] ?: $user['username']), 'from' => $title, 'preview' => self::preview($msg), 'link' => $link,
                'off' => url('/chat/email-off/' . $user['token']),
            ], 'mail/layout');
            $ok = Mailer::send((string) $user['email'], t('chatmail.subject', ['from' => $title]), $html);
            Lang::set($prevLang);
            if ($ok) {
                $db->exec('INSERT INTO chat_email_sent (user_id, conv, sent_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE sent_at = NOW()', [$uid, $conv]);
                $sent++;
            } else {
                $skipped++;
            }
        }
        return "sent $sent, skipped $skipped";
    }

    /** Why not to send (string), or [user, message, conversation title]. */
    private static function check(int $uid, string $conv, int $messageId): string|array
    {
        $db = Db::get();
        $user = $db->one("SELECT u.id, u.username, u.realName, u.email, u.verified, u.lang, u.last_seen, u.usertype, p.enabled, p.token
                            FROM user u JOIN chat_email_prefs p ON p.user_id = u.id WHERE u.id = ?", [$uid]);
        if ($user === null || (int) $user['enabled'] !== 1 || (int) $user['verified'] !== 1 || !filter_var((string) $user['email'], FILTER_VALIDATE_EMAIL)) {
            return 'off';
        }
        if ($user['last_seen'] !== null && strtotime((string) $user['last_seen']) > time() - self::ONLINE) {
            return 'online';
        }
        $last = $db->value('SELECT sent_at FROM chat_email_sent WHERE user_id = ? AND conv = ?', [$uid, $conv]);
        if ($last !== null && strtotime((string) $last) > time() - self::THROTTLE) {
            return 'throttled';
        }
        $msg = $db->one('SELECT m.*, u.username, u.realName FROM messages m LEFT JOIN user u ON u.id = m.sender_id WHERE m.message_id = ?', [$messageId]);
        if ($msg === null) {
            return 'deleted';
        }
        $ch = Chat::channel($conv);
        if ($ch === null) {
            return 'channel';
        }
        if ($ch['type'] === 'group') {
            $read = (int) $db->value('SELECT last_read FROM chat_group_reads WHERE user_id = ? AND group_id = ?', [$uid, $ch['id']]);
            $member = $db->value('SELECT 1 FROM chat_group_members WHERE user_id = ? AND group_id = ?', [$uid, $ch['id']]) !== null;
            if (!$member || $read >= $messageId) {
                return 'read';
            }
            $title = (string) $db->value('SELECT group_name FROM chat_groups WHERE group_id = ?', [$ch['id']]);
        } elseif ($ch['type'] === 'user') {
            if ((int) $db->value('SELECT read_marker FROM messages WHERE message_id = ?', [$messageId]) === 1) {
                return 'read';
            }
            $title = $ch['id'] === Chat::supportUserId() ? t('chat.support') : (string) ($msg['realName'] ?: $msg['username']);
        } else {
            return 'channel';
        }
        return [$user, $msg, $title];
    }

    private static function preview(array $m): string
    {
        $text = trim((string) $m['message_text']);
        if ($text === '') {
            return t('chatmail.image');
        }
        return mb_strlen($text) > 160 ? mb_substr($text, 0, 157) . '…' : $text;
    }
}
