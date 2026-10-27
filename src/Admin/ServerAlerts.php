<?php
declare(strict_types=1);

namespace Sam\Admin;

use RuntimeException;
use Sam\Core\Db;
use Sam\Core\ErrorHandler;
use Sam\Domain\Notifications;
use Sam\Mail\Mailer;

/**
 * Alerts from the game hosts (tools/server/disk_guard.sh, backup_check.sh), sent as signed POSTs to /api/server/alert.
 * Kept in storage/data/server_alerts.json (the last KEEP), shown as a banner on every admin page while fresh, and sent to
 * the admins (notification + email) at most once an hour per host, subject and level.
 */
final class ServerAlerts
{
    public const LEVELS = ['info', 'warn', 'crit'];
    private const KEEP = 100;
    private const REPEAT_SECONDS = 3600;
    /** Banner while the newest alert of a host + subject is younger than this and not "ok". */
    private const FRESH_SECONDS = 2 * 3600;

    /** @return array{stored: bool, notified: bool} */
    public static function record(array $in): array
    {
        $level = (string) ($in['level'] ?? '');
        $host = mb_substr(preg_replace('/[^\w.\-]/u', '', (string) ($in['host'] ?? '')) ?? '', 0, 64);
        $subject = mb_substr(preg_replace('/[^\w.\-\/:]/u', '', (string) ($in['subject'] ?? '')) ?? '', 0, 120);
        $text = mb_substr(trim((string) ($in['text'] ?? '')), 0, 500);
        if (!in_array($level, [...self::LEVELS, 'ok'], true) || $host === '' || $subject === '' || $text === '') {
            throw new RuntimeException('bad alert: level, host, subject and text are needed');
        }
        $all = self::all();
        $last = null;
        foreach ($all as $a) {
            if ($a['host'] === $host && $a['subject'] === $subject && $a['level'] === $level) {
                $last = max($last ?? 0, (int) $a['at']);
            }
        }
        $notify = $level !== 'info' && ($last === null || time() - $last >= self::REPEAT_SECONDS);
        $all[] = ['at' => time(), 'level' => $level, 'host' => $host, 'subject' => $subject, 'text' => $text];
        self::save(array_slice($all, -self::KEEP));
        if ($notify) {
            self::notifyAdmins($level, $host, $text);
        }
        return ['stored' => true, 'notified' => $notify];
    }

    /** Newest first. @return list<array{at: int, level: string, host: string, subject: string, text: string}> */
    public static function recent(int $limit = 20): array
    {
        return array_slice(array_reverse(self::all()), 0, $limit);
    }

    /** For the admin banner: per host + subject the newest alert, when it is a warning or worse and still fresh. */
    public static function active(): array
    {
        $newest = [];
        foreach (self::all() as $a) {
            $newest[$a['host'] . '|' . $a['subject']] = $a;
        }
        return array_values(array_filter($newest, static fn ($a) => in_array($a['level'], ['warn', 'crit'], true) && time() - (int) $a['at'] < self::FRESH_SECONDS));
    }

    private static function notifyAdmins(string $level, string $host, string $text): void
    {
        try {
            $admins = Db::get()->all('SELECT id, email FROM user WHERE usertype = 2');
            foreach ($admins as $a) {
                Notifications::notify((int) $a['id'], $level === 'crit' ? 'error' : 'warn', 'alert.notify', ['host' => $host, 'text' => $text], '/admin');
                if (filter_var((string) $a['email'], FILTER_VALIDATE_EMAIL)) {
                    Mailer::send((string) $a['email'], ($level === 'crit' ? '[CRITICAL] ' : '[WARNING] ') . $host . ': ' . mb_substr($text, 0, 80),
                        '<p>' . e($text) . '</p><p>' . e($host) . ' · ' . date('Y-m-d H:i:s') . '</p>');
                }
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e); // the alert itself is stored
        }
    }

    private static function all(): array
    {
        $d = json_decode((string) @file_get_contents(self::file()), true);
        return is_array($d) ? array_values(array_filter($d, 'is_array')) : [];
    }

    private static function save(array $all): void
    {
        $file = self::file();
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        if (@file_put_contents($file, json_encode($all, JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('cannot write ' . $file);
        }
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/server_alerts.json';
    }
}
