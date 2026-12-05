<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Db;

/**
 * Bonuses for playing, from the live game events (hestia → GameEvents), the moment they happen:
 *  - battle pass XP: xp_game_login for the first game login of the day (site time zone) and xp_level for each new level
 *    of a character, together at most xp_game_cap a day per account (Admin → Бойовий пропуск; bp_game_xp);
 *  - «Шлях героя» level rewards (HeroPath).
 * A level counts once: only the rise over what the site knew before the event (characters are never lowered), so the
 * same level reported twice, an older event or the hourly import give nothing. The account is the one the game names
 * in the event (the character's owner); a game account without a site account gets nothing.
 */
final class GameProgress
{
    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bp_game_xp'"
        ) !== null;
    }

    /**
     * @param array<string, array{id: string, cluster: int, account: string, level: int, login: ?int}> $roles batch of GameEvents
     * @param array<string, int> $before "<cluster>:<id>" => level the site had before the batch (unknown characters missing)
     * @param int $t newest event time of the batch
     */
    public static function handle(array $roles, array $before, int $t): void
    {
        if ($roles === []) {
            return;
        }
        $accounts = array_values(array_unique(array_map(static fn ($r) => (string) $r['account'], $roles)));
        $in = implode(',', array_fill(0, count($accounts), '?'));
        $users = [];
        foreach (Db::get()->all("SELECT id, userId FROM user WHERE userId IN ($in)", $accounts) as $u) {
            $users[(string) $u['userId']] = (int) $u['id'];
        }
        $perUser = [];
        foreach ($roles as $key => $r) {
            $uid = $users[(string) $r['account']] ?? 0;
            if ($uid < 1) {
                continue;
            }
            $perUser[$uid]['login'] = ($perUser[$uid]['login'] ?? false) || $r['login'] !== null;
            $from = $before[$key] ?? null;
            $gain = $from !== null ? max(0, $r['level'] - $from) : 0; // a character the site never saw: no rise known
            $perUser[$uid]['levels'] = ($perUser[$uid]['levels'] ?? 0) + $gain;
            if ($gain > 0) {
                try {
                    HeroPath::reached($uid, (int) $r['cluster'], (string) $r['id'], (int) $from, (int) $r['level'], $t);
                } catch (\Throwable $e) {
                    \Sam\Core\ErrorHandler::log($e);
                }
            }
        }
        foreach ($perUser as $uid => $p) {
            try {
                self::passXp((int) $uid, (bool) $p['login'], (int) $p['levels']);
            } catch (\Throwable $e) {
                \Sam\Core\ErrorHandler::log($e);
            }
        }
    }

    /** Battle pass XP for a login and/or new levels, within today's cap. @return int XP given (before an XP event's multiplier) */
    public static function passXp(int $userId, bool $login, int $levels): int
    {
        $s = BattlePass::settings();
        if (!self::ready() || !BattlePass::enabled() || ($s['xp_game_login'] <= 0 && $s['xp_level'] <= 0)) {
            return 0;
        }
        $day = Snapshots::dayKey();
        return Db::get()->transaction(static function (Db $db) use ($userId, $login, $levels, $s, $day): int {
            $db->exec('INSERT IGNORE INTO bp_game_xp (user_id, day) VALUES (?, ?)', [$userId, $day]);
            $row = $db->one('SELECT login, xp FROM bp_game_xp WHERE user_id = ? AND day = ? FOR UPDATE', [$userId, $day]);
            $firstLogin = $login && (int) $row['login'] === 0 && $s['xp_game_login'] > 0;
            $xp = ($firstLogin ? (int) $s['xp_game_login'] : 0) + $levels * (int) $s['xp_level'];
            $cap = (int) $s['xp_game_cap'];
            if ($cap > 0) {
                $xp = min($xp, max(0, $cap - (int) $row['xp']));
            }
            if ($xp <= 0 && !$firstLogin) {
                return 0;
            }
            $db->exec('UPDATE bp_game_xp SET login = login OR ?, xp = xp + ? WHERE user_id = ? AND day = ?', [$firstLogin ? 1 : 0, $xp, $userId, $day]);
            BattlePass::grantXp($db, $userId, $xp); // an XP event multiplies it
            return $xp;
        });
    }

    /** Today's game XP of an account (the battle pass block). @return array{login: bool, xp: int, cap: int} */
    public static function today(int $userId): array
    {
        $cap = (int) BattlePass::settings()['xp_game_cap'];
        if (!self::ready()) {
            return ['login' => false, 'xp' => 0, 'cap' => $cap];
        }
        $row = Db::get()->one('SELECT login, xp FROM bp_game_xp WHERE user_id = ? AND day = ?', [$userId, Snapshots::dayKey()]);
        return ['login' => (int) ($row['login'] ?? 0) === 1, 'xp' => (int) ($row['xp'] ?? 0), 'cap' => $cap];
    }
}
