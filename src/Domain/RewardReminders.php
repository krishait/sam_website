<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Core\Lang;

/**
 * «Нагорода згорить»: a bell notification (and a web push when the player has it on) when a reward the account can take
 * now (quests, guild bonuses, guild fund: the BonusCenter entries with `until`) goes away soon. One reminder per reward
 * and period: table reward_reminders (sql_reward_reminders.sql), key "<entry id>@<until>". Run by cron/reward_reminders.php
 * every hour for accounts seen on the site lately. Settings: Admin → Сайт → Нагадування (storage/data/reward_reminders.json).
 */
final class RewardReminders
{
    /** Accounts seen on the site in this many days are checked. */
    public const ACTIVE_DAYS = 14;

    private static ?array $settings = null;

    /** @return array{on: bool, hours: int, hours_daily: int} hours: before the end of weekly / monthly periods; hours_daily: daily ones */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            self::$settings = ['on' => (bool) ($s['on'] ?? true), 'hours' => max(1, min(72, (int) ($s['hours'] ?? 24))),
                'hours_daily' => max(1, min(12, (int) ($s['hours_daily'] ?? 3)))];
        }
        return self::$settings;
    }

    public static function save(array $in): void
    {
        $data = ['on' => !empty($in['on']), 'hours' => max(1, min(72, (int) ($in['hours'] ?? 24))), 'hours_daily' => max(1, min(12, (int) ($in['hours_daily'] ?? 3)))];
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($data, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
    }

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reward_reminders'"
        ) !== null && Notifications::ready();
    }

    /** Rewards of the account that end within the warning time. @return list<array> BonusCenter entries */
    public static function expiring(array $user, ?int $now = null): array
    {
        return self::due(BonusCenter::entries($user), $now ?? time());
    }

    /** The entries whose period ends within the warning time (daily periods: hours_daily, longer ones: hours). */
    public static function due(array $entries, int $now): array
    {
        $s = self::settings();
        $out = [];
        foreach ($entries as $e) {
            if (!isset($e['until']) || $e['until'] <= $now) {
                continue;
            }
            $warn = 3600 * ((int) ($e['span'] ?? 0) <= 86400 ? $s['hours_daily'] : $s['hours']);
            if ($e['until'] - $now <= $warn) {
                $out[] = $e;
            }
        }
        return $out;
    }

    /** Sends the account one notification for its rewards ending soon that were not reminded of yet. Returns how many. */
    public static function run(array $user): int
    {
        if (!self::settings()['on'] || !self::ready()) {
            return 0;
        }
        $userId = (int) $user['id'];
        $before = Lang::locale();
        $lang = (string) ($user['lang'] ?? '');
        if ($lang !== '' && $lang !== $before && in_array($lang, (array) \Sam\Core\Config::get('app.langs', ['uk', 'en']), true)) {
            Lang::set($lang); // titles in the player's language
        }
        try {
            $new = [];
            foreach (self::expiring($user) as $e) {
                $key = mb_substr($e['id'] . '@' . $e['until'], 0, 80);
                if (Db::get()->exec('INSERT IGNORE INTO reward_reminders (user_id, rkey) VALUES (?, ?)', [$userId, $key]) > 0) {
                    $new[] = $e;
                }
            }
            if ($new === []) {
                return 0;
            }
            $hours = max(1, (int) ceil((min(array_column($new, 'until')) - time()) / 3600));
            $titles = implode(', ', array_slice(array_column($new, 'title'), 0, 3)) . (count($new) > 3 ? ' …' : '');
            Notifications::notify($userId, 'warn', count($new) === 1 ? 'remind.one' : 'remind.many',
                ['title' => $titles, 'n' => count($new), 'h' => $hours], count($new) === 1 ? $new[0]['href'] : '/bonuses');
            return count($new);
        } finally {
            Lang::set($before);
        }
    }

    /** Cron: every account seen lately. @return array{users: int, reminded: int} */
    public static function runAll(): array
    {
        if (!self::settings()['on'] || !self::ready()) {
            return ['users' => 0, 'reminded' => 0];
        }
        $db = Db::get();
        $db->exec('DELETE FROM reward_reminders WHERE created_at < NOW() - INTERVAL 60 DAY');
        $users = 0;
        $reminded = 0;
        foreach ($db->all('SELECT * FROM user WHERE last_seen >= NOW() - INTERVAL ' . self::ACTIVE_DAYS . ' DAY') as $u) {
            $users++;
            try {
                $reminded += self::run($u);
            } catch (\Throwable $e) {
                \Sam\Core\ErrorHandler::log($e); // one account never stops the others
            }
        }
        return ['users' => $users, 'reminded' => $reminded];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/reward_reminders.json';
    }
}
