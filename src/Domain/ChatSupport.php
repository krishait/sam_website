<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;

/**
 * Who answers the support chat (Admin → Сайт → Техпідтримка чату). Players write to the support account
 * (config chat.support_user_id) as before; everyone in the support set sees those conversations in the chat under
 * «Звернення в підтримку» and answers them. An answer is stored as a message from the support account, so the player
 * always sees one «Підтримка»; which staff member wrote it is kept in chat_support_replies and shown to staff only.
 * The set: chosen accounts and/or all admins and/or all moderators (storage/data/chat_support.json; nothing set =
 * all admins, as before only the support account itself answered).
 */
final class ChatSupport
{
    private static ?array $settings = null;

    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            self::$settings = [
                'users' => array_values(array_unique(array_filter(array_map('intval', (array) ($s['users'] ?? [])), static fn ($i) => $i > 0))),
                'admins' => (bool) ($s['admins'] ?? true),
                'moderators' => (bool) ($s['moderators'] ?? false),
                'main' => max(0, (int) ($s['main'] ?? 0)), // the main support account (0 = config chat.support_user_id)
            ];
        }
        return self::$settings;
    }

    /** Tables of sql_chat_v2.sql are there (the shared inbox needs chat_support_replies). */
    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chat_support_replies'") !== null;
    }

    /** Does this account answer support conversations (besides the support account itself)? */
    public static function isMember(array $user): bool
    {
        if (!self::ready()) {
            return false;
        }
        $id = (int) $user['id'];
        if ($id === Chat::supportUserId()) {
            return true;
        }
        $s = self::settings();
        $type = (int) ($user['usertype'] ?? 0);
        return in_array($id, $s['users'], true) || ($s['admins'] && $type === 2) || ($s['moderators'] && $type === 4);
    }

    /** @return list<array{id: int, username: string}> the chosen accounts (for the admin form) */
    public static function chosen(): array
    {
        $ids = self::settings()['users'];
        return $ids === [] ? [] : Db::get()->all('SELECT id, username FROM user WHERE id IN (' . implode(',', $ids) . ') ORDER BY username');
    }

    /** The main support account chosen by the admin (players write to it), or null = config chat.support_user_id. */
    public static function mainId(): ?int
    {
        $id = self::settings()['main'];
        return $id > 0 ? $id : null;
    }

    /** Login of the main support account (for the admin form). */
    public static function mainName(): string
    {
        return (string) (Db::get()->value('SELECT username FROM user WHERE id = ?', [Chat::supportUserId()]) ?? '#' . Chat::supportUserId());
    }

    /** Admin form: main (login of the main support account, empty = config), users (logins separated by commas or spaces), admins, moderators. @return list<string> unknown logins */
    public static function save(array $in): array
    {
        $names = preg_split('/[\s,;]+/', (string) ($in['users'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $ids = [];
        $unknown = [];
        foreach (array_slice(array_unique($names), 0, 50) as $n) {
            $id = Db::get()->value('SELECT id FROM user WHERE username = ?', [$n]);
            $id === null ? $unknown[] = $n : $ids[] = (int) $id;
        }
        $main = 0;
        $mainName = trim((string) ($in['main'] ?? ''));
        if ($mainName !== '') {
            $main = (int) (Db::get()->value('SELECT id FROM user WHERE username = ?', [$mainName]) ?? 0);
            if ($main === 0) {
                $unknown[] = $mainName;
            }
        }
        if ($unknown) {
            return $unknown;
        }
        $data = ['users' => array_values(array_unique($ids)), 'admins' => !empty($in['admins']), 'moderators' => !empty($in['moderators']), 'main' => $main];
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

    /** Support conversations (players who wrote to the support account), newest first, with unread counts. */
    public static function inbox(int $limit = 40): array
    {
        return Chat::conversations(['id' => Chat::supportUserId()], $limit);
    }

    /** Unread messages to the support account (the shared inbox badge). */
    public static function unread(): int
    {
        return (int) Db::get()->value('SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND read_marker = 0 AND group_id IS NULL', [Chat::supportUserId()]);
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/chat_support.json';
    }
}
