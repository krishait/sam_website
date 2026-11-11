<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Auth\Auth;
use Sam\Core\Db;
use Sam\Core\Request;

/**
 * Every admin action is written to storage/logs/admin.log (one JSON object per line):
 * who, from which IP, what, to whom. The log is append-only from the site's point of view.
 */
final class Audit
{
    public static function log(string $action, ?array $target, array $details = []): void
    {
        $me = Auth::user();
        $line = json_encode([
            'at' => date('c'),
            'admin' => $me['username'] ?? '?',
            'admin_id' => isset($me['id']) ? (int) $me['id'] : null,
            'role' => (int) ($me['usertype'] ?? 0) === \Sam\Repo\UserRepo::ROLE_MODERATOR ? 'moderator' : 'admin',
            'ip' => Request::current()?->ip(),
            'action' => $action,
            'target' => $target ? ['id' => (int) $target['id'], 'username' => $target['username']] : null,
            'details' => $details,
        ], JSON_UNESCAPED_UNICODE);
        // The action itself is already done: a log that cannot be written (storage/logs not writable by PHP)
        // must not turn it into an error page. The line then goes to the web server's error log instead.
        if (@file_put_contents(self::file(), $line . "\n", FILE_APPEND | LOCK_EX) === false) {
            @error_log('[admin audit, storage/logs/admin.log not writable] ' . $line, 4);
        }
    }

    public static function file(): string
    {
        return BASE_PATH . '/storage/logs/admin.log';
    }

    /** Folders the site writes to and that are not writable now (shown on the admin dashboard). @return list<string> */
    public static function unwritableDirs(): array
    {
        $bad = [];
        foreach (['storage/logs', 'storage/data', 'storage/chat', 'public/uploads/avatars', 'public/uploads/gallery', 'public/uploads/backgrounds', 'public/uploads/classes'] as $dir) {
            $path = BASE_PATH . '/' . $dir;
            if (!is_dir($path)) {
                @mkdir($path, 0775, true);
            }
            if (!is_writable($path) || ($dir === 'storage/logs' && is_file(self::file()) && !is_writable(self::file()))) {
                $bad[] = $dir;
            }
        }
        return $bad;
    }

    /** @return list<array<string, mixed>> newest first, optionally only about one user */
    public static function recent(int $limit = 50, ?int $userId = null): array
    {
        $file = BASE_PATH . '/storage/logs/admin.log';
        if (!is_file($file)) {
            return [];
        }
        $lines = array_reverse(file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []);
        $out = [];
        foreach ($lines as $l) {
            $row = json_decode($l, true);
            if (!is_array($row)) {
                continue;
            }
            if ($userId !== null && (int) ($row['target']['id'] ?? 0) !== $userId) {
                continue;
            }
            $out[] = $row;
            if (count($out) >= $limit) {
                break;
            }
        }
        return $out;
    }

    /** Ban changes also go to the old site's ban_history table, so both admin panels see them. */
    public static function banHistory(array $user, string $action, ?string $message, ?string $type, ?string $banUntil, ?string $chatUntil): void
    {
        Db::get()->exec(
            'INSERT INTO ban_history (userId, username, action, message, banType, ban_until, chatban_until, admin) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [(string) $user['userId'], (string) $user['username'], $action, $message, $type, $banUntil, $chatUntil, (string) (Auth::user()['username'] ?? '?')]
        );
    }
}
