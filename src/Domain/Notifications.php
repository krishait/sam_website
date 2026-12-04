<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\ErrorHandler;
use Sam\Core\Lang;

/**
 * Notification center: every message a signed-in player sees (flash messages, shown as pop-up toasts) and events that
 * happen while they are elsewhere (top-up credited by cron, giveaway win, VIP level, admin decisions) are kept in
 * user_notifications (sql_notifications.sql) and listed under the bell in the header.
 *
 * - shown_at: the toast has been shown (flashes at once; background events when the next page or poll picks them up).
 * - read_at: seen in the list. Flashes are read at once (the player just saw them); background events stay unread
 *   until the list is opened, so the bell counts what happened while the player was away.
 * Kept: the newest KEEP per account, none older than MAX_DAYS (pruned on insert). Without the table: toasts only.
 */
final class Notifications
{
    public const TYPES = ['success', 'info', 'warn', 'error'];
    private const KEEP = 200;
    private const MAX_DAYS = 60;

    public static function ready(): bool
    {
        static $ready = null;
        if ($ready === null) {
            try {
                $ready = Db::get()->value(
                    "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_notifications'"
                ) !== null;
            } catch (\Throwable) {
                $ready = false;
            }
        }
        return $ready;
    }

    /** A background event for one account, in that account's language (lang key + params). Never throws. */
    public static function notify(int $userId, string $type, string $key, array $params = [], ?string $link = null): void
    {
        if ($userId < 1 || !self::ready()) {
            return;
        }
        try {
            $lang = (string) (Db::get()->value('SELECT lang FROM user WHERE id = ?', [$userId]) ?? '');
            $before = Lang::locale();
            $langs = (array) Config::get('app.langs', ['uk', 'en']);
            if (PHP_SAPI === 'cli' && !in_array($lang, $langs, true)) {
                $lang = (string) Config::get('app.default_lang', $langs[0] ?? 'uk');
            }
            // cron / bin scripts never loaded a language: always load the player's (else the text is the bare key)
            $switch = ($lang !== $before || PHP_SAPI === 'cli') && in_array($lang, $langs, true);
            if ($switch) {
                Lang::set($lang);
            }
            $text = t($key, $params);
            if ($switch) {
                Lang::set($before);
            }
            self::insert($userId, $type, $text, $link, false);
            WebPush::queue($userId); // the player's phones / browsers with push on (Settings), sent after the response
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
        }
    }

    /** Flash messages of this page view: shown now as toasts, kept as read history. */
    public static function storeFlashes(int $userId, array $flashes): void
    {
        if ($flashes === [] || !self::ready()) {
            return;
        }
        try {
            foreach ($flashes as $f) {
                self::insert($userId, (string) $f['type'], (string) $f['message'], null, true);
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
        }
    }

    private static function insert(int $userId, string $type, string $message, ?string $link, bool $seen): void
    {
        $type = in_array($type, self::TYPES, true) ? $type : 'info';
        $db = Db::get();
        $db->exec(
            'INSERT INTO user_notifications (user_id, type, message, link, created_at, shown_at, read_at) VALUES (?, ?, ?, ?, NOW(), ' . ($seen ? 'NOW(), NOW()' : 'NULL, NULL') . ')',
            [$userId, $type, mb_substr($message, 0, 1000), $link !== null ? mb_substr($link, 0, 255) : null]
        );
        // Prune now and then (about every 20th insert): older than MAX_DAYS, and all but the newest KEEP.
        if (random_int(1, 20) === 1) {
            $db->exec('DELETE FROM user_notifications WHERE user_id = ? AND created_at < NOW() - INTERVAL ' . self::MAX_DAYS . ' DAY', [$userId]);
            $cut = $db->value('SELECT id FROM user_notifications WHERE user_id = ? ORDER BY id DESC LIMIT 1 OFFSET ' . self::KEEP, [$userId]);
            if ($cut !== null) {
                $db->exec('DELETE FROM user_notifications WHERE user_id = ? AND id <= ?', [$userId, (int) $cut]);
            }
        }
    }

    /**
     * Background events not shown as a toast yet; they are marked shown (they stay unread).
     * @return list<array{id: int, type: string, message: string, link: ?string}>
     */
    public static function takeToasts(int $userId): array
    {
        if (!self::ready()) {
            return [];
        }
        $db = Db::get();
        $rows = $db->all('SELECT id, type, message, link FROM user_notifications WHERE user_id = ? AND shown_at IS NULL ORDER BY id LIMIT 10', [$userId]);
        if ($rows) {
            $db->exec('UPDATE user_notifications SET shown_at = NOW() WHERE user_id = ? AND id <= ? AND shown_at IS NULL', [$userId, (int) end($rows)['id']]);
        }
        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'type' => (string) $r['type'], 'message' => (string) $r['message'], 'link' => $r['link']], $rows);
    }

    public static function unreadCount(int $userId): int
    {
        return self::ready() ? (int) Db::get()->value('SELECT COUNT(*) FROM user_notifications WHERE user_id = ? AND read_at IS NULL', [$userId]) : 0;
    }

    /** Newest first; $before = id of the last one already listed (load more). @return list<array<string, mixed>> */
    public static function page(int $userId, int $before = 0, int $limit = 30): array
    {
        if (!self::ready()) {
            return [];
        }
        return Db::get()->all(
            'SELECT id, type, message, link, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS ago, read_at IS NULL AS unread
               FROM user_notifications WHERE user_id = ?' . ($before > 0 ? ' AND id < ?' : '') . ' ORDER BY id DESC LIMIT ' . (int) $limit,
            $before > 0 ? [$userId, $before] : [$userId]
        );
    }

    public static function markAllRead(int $userId): void
    {
        if (self::ready()) {
            Db::get()->exec('UPDATE user_notifications SET read_at = NOW(), shown_at = COALESCE(shown_at, NOW()) WHERE user_id = ? AND read_at IS NULL', [$userId]);
        }
    }

    public static function delete(int $userId, int $id): void
    {
        if (self::ready()) {
            Db::get()->exec('DELETE FROM user_notifications WHERE user_id = ? AND id = ?', [$userId, $id]);
        }
    }

    public static function clear(int $userId): int
    {
        return self::ready() ? Db::get()->exec('DELETE FROM user_notifications WHERE user_id = ?', [$userId]) : 0;
    }
}
