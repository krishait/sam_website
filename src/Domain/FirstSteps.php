<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\CharacterRepo;

/**
 * «Перші кроки»: a checklist for new accounts on the cabinet (confirm the e-mail, play a character, pick the bonus
 * server, open a case, take a quest reward). When every step that is on is done, the account takes the reward once
 * (table first_steps_claims, sql_first_steps.sql) on the cabinet or in the bonus center. Shown to accounts registered
 * in the last `days` days (0 = to every account that has not taken it). Settings: Admin → Бонуси серверів → Перші
 * кроки (storage/data/first_steps.json).
 */
final class FirstSteps
{
    /** Step key => where the player does it. */
    public const STEPS = [
        'email' => '/cabinet',
        'character' => '/cabinet/characters',
        'server' => '/cabinet/characters',
        'case' => '/bonuses#cases',
        'quest' => '/cabinet/quests',
    ];

    private static ?array $settings = null;

    /** @return array{on: bool, days: int, steps: list<string>, rewards: list<array>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $steps = array_values(array_intersect(array_keys(self::STEPS), (array) ($s['steps'] ?? array_keys(self::STEPS))));
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'days' => max(0, min(365, (int) ($s['days'] ?? 30))),
                'steps' => $steps, 'rewards' => array_values(array_filter((array) ($s['rewards'] ?? []), 'is_array'))];
        }
        return self::$settings;
    }

    /** Admin form. @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $rewards = [];
        foreach (array_slice(array_values(array_filter((array) ($in['rewards'] ?? []), 'is_array')), 0, ServerBonus::MAX_REWARDS) as $k => $r) {
            $reward = BattlePass::reward($r, $bad, t('vip.reward_n', ['n' => $k + 1]), 1);
            if ($reward !== null) {
                $rewards[] = $reward;
            }
        }
        $steps = array_values(array_intersect(array_keys(self::STEPS), (array) ($in['steps'] ?? [])));
        if (!empty($in['on']) && ($rewards === [] || $steps === [])) {
            $bad[] = t('fsteps.need_both');
        }
        if ($bad) {
            return $bad;
        }
        $data = ['on' => !empty($in['on']), 'days' => max(0, min(365, (int) ($in['days'] ?? 30))), 'steps' => $steps, 'rewards' => $rewards];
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

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'first_steps_claims'"
        ) !== null;
    }

    /**
     * The checklist of this account, or null when it is not shown (off, no rewards, too old an account, taken).
     * @return array{steps: list<array{key: string, done: bool, href: string}>, done: int, total: int, complete: bool, rewards: list<array>}|null
     */
    public static function view(array $user): ?array
    {
        $s = self::settings();
        if (!$s['on'] || $s['rewards'] === [] || $s['steps'] === [] || !self::ready()) {
            return null;
        }
        $reg = strtotime((string) ($user['trn_date'] ?? ''));
        if ($s['days'] > 0 && ($reg === false || $reg < time() - $s['days'] * 86400)) {
            return null;
        }
        $userId = (int) $user['id'];
        if (Db::get()->value('SELECT 1 FROM first_steps_claims WHERE user_id = ?', [$userId]) !== null) {
            return null;
        }
        $steps = [];
        foreach ($s['steps'] as $key) {
            $steps[] = ['key' => $key, 'done' => self::done($key, $user), 'href' => self::STEPS[$key]];
        }
        $done = count(array_filter(array_column($steps, 'done')));
        return ['steps' => $steps, 'done' => $done, 'total' => count($steps), 'complete' => $done === count($steps), 'rewards' => $s['rewards']];
    }

    /** Throws RuntimeException: none (off / not shown), steps (not all done), claimed. @return list<array> rewards */
    public static function claim(array $user): array
    {
        $v = self::view($user) ?? throw new RuntimeException('none');
        if (!$v['complete']) {
            throw new RuntimeException('steps');
        }
        $userId = (int) $user['id'];
        Db::get()->transaction(static function (Db $db) use ($v, $userId): void {
            try {
                $db->exec('INSERT INTO first_steps_claims (user_id, rewards) VALUES (?, ?)', [$userId, json_encode($v['rewards'])]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new RuntimeException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $v['rewards']);
        });
        return $v['rewards'];
    }

    private static function done(string $key, array $user): bool
    {
        $db = Db::get();
        $userId = (int) $user['id'];
        try {
            return match ($key) {
                'email' => (int) ($user['verified'] ?? 0) === 1,
                'character' => CharacterRepo::forAccount((string) $user['userId']) !== [],
                'server' => Servers::bonusOf($user) > 0, // a main character (or the old bonus server)
                'case' => $db->value("SELECT 1 FROM transaction_logs WHERE user_id = ? AND action_type = 'case_open' LIMIT 1", [$userId]) !== null,
                'quest' => Quests::ready() && $db->value('SELECT 1 FROM quest_claims WHERE user_id = ? LIMIT 1', [$userId]) !== null,
                default => false,
            };
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
            return false;
        }
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/first_steps.json';
    }
}
