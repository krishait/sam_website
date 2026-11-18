<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Repo\InventoryRepo;

/**
 * Temporary server bonuses and the new player bonus (cabinet block «Бонуси», Admin → Бонуси серверів).
 *
 * A server bonus is for the accounts with a character on one game server, between two times: all of them, all but the
 * listed accounts, or only the listed ones. Up to 5 rewards (the shared reward types); items come into the inventory
 * bound to that server (InventoryRepo::boundStack), like the new server launch bonus. One claim per account.
 * The new player bonus: accounts registered at most `days` days ago (user.trn_date), once per account.
 * Tables: sql_server_bonus.sql. New player settings: storage/data/newbie_bonus.json.
 */
final class ServerBonus
{
    public const MAX_REWARDS = 5;
    public const AUDIENCES = ['all', 'except', 'only'];

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= (int) Db::get()->value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('server_bonuses', 'server_bonus_claims', 'newbie_bonus_claims')"
        ) === 3;
    }

    // ---------- server bonuses ----------

    /** Every bonus, newest first, with its claim count (admin). @return list<array> */
    public static function all(): array
    {
        if (!self::ready()) {
            return [];
        }
        $rows = Db::get()->all('SELECT b.*, (SELECT COUNT(*) FROM server_bonus_claims c WHERE c.bonus_id = b.id) AS claims FROM server_bonuses b ORDER BY b.id DESC LIMIT 200');
        return array_map([self::class, 'decode'], $rows);
    }

    public static function find(int $id): ?array
    {
        $row = self::ready() ? Db::get()->one('SELECT * FROM server_bonuses WHERE id = ?', [$id]) : null;
        return $row ? self::decode($row) : null;
    }

    private static function decode(array $b): array
    {
        $b['title'] = (array) (json_decode((string) $b['title'], true) ?: []);
        $b['users'] = array_values(array_map('intval', (array) (json_decode((string) ($b['users'] ?? ''), true) ?: [])));
        $b['rewards'] = array_values(array_filter((array) (json_decode((string) $b['rewards'], true) ?: []), 'is_array'));
        $b['audience'] = $b['audience'] === 'all' && $b['users'] !== [] ? 'except' : (string) $b['audience'];
        return $b;
    }

    /** The title in the page language (else any, else «Бонус сервера <name>»). */
    public static function title(array $b): string
    {
        foreach ([Lang::locale(), 'uk', 'en', 'ru'] as $l) {
            if (trim((string) ($b['title'][$l] ?? '')) !== '') {
                return (string) $b['title'][$l];
            }
        }
        return t('sbon.default_title', ['server' => ServerLaunch::serverName((int) $b['server_id'])]);
    }

    /**
     * Admin form. $in: title[uk|en|ru], server, starts, ends (datetime-local), audience, users (logins), rewards[k].
     * @return array{bad: list<string>, unknown: list<string>, id: int}
     */
    public static function save(?int $id, array $in, string $admin): array
    {
        $bad = [];
        $servers = array_map('intval', array_keys((array) (\Sam\Core\Config::get('servers') ?? [])));
        $server = (int) ($in['server'] ?? 0);
        if (!in_array($server, $servers, true)) {
            $bad[] = t('sbon.server');
        }
        $time = static function ($v): ?int {
            try {
                return is_string($v) && $v !== '' ? (new \DateTimeImmutable($v, app_tz()))->getTimestamp() : null;
            } catch (\Exception $e) {
                return null;
            }
        };
        $starts = $time($in['starts'] ?? '');
        $ends = $time($in['ends'] ?? '');
        if ($starts === null || $ends === null || $ends <= $starts) {
            $bad[] = t('sbon.period');
        }
        $audience = in_array($in['audience'] ?? '', self::AUDIENCES, true) ? (string) $in['audience'] : 'all';
        [$userIds, $unknown] = self::resolveLogins((string) ($in['users'] ?? ''));
        if ($audience === 'only' && $userIds === []) {
            $bad[] = t('sbon.users');
        }
        $rewards = self::rewards((array) ($in['rewards'] ?? []), $bad);
        $title = [];
        foreach (['uk', 'en', 'ru'] as $l) {
            $title[$l] = mb_substr(trim(preg_replace('/\p{C}/u', '', (string) ($in['title'][$l] ?? '')) ?? ''), 0, 120);
        }
        if ($bad || $unknown) {
            return ['bad' => $bad, 'unknown' => $unknown, 'id' => (int) $id];
        }
        $row = [$server, json_encode($title, JSON_UNESCAPED_UNICODE), $starts, $ends, $audience === 'only' ? 'only' : 'all',
            $audience === 'all' ? null : json_encode($userIds), json_encode($rewards)];
        $db = Db::get();
        if ($id) {
            $db->exec('UPDATE server_bonuses SET server_id = ?, title = ?, starts_at = ?, ends_at = ?, audience = ?, users = ?, rewards = ? WHERE id = ?', [...$row, $id]);
        } else {
            $db->exec('INSERT INTO server_bonuses (server_id, title, starts_at, ends_at, audience, users, rewards, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$row, $admin]);
            $id = $db->lastId();
        }
        return ['bad' => [], 'unknown' => [], 'id' => (int) $id];
    }

    public static function delete(int $id): void
    {
        Db::get()->exec('DELETE FROM server_bonuses WHERE id = ?', [$id]);
    }

    /** «login1, login2» → user ids; the logins nobody has. @return array{0: list<int>, 1: list<string>} */
    private static function resolveLogins(string $text): array
    {
        $names = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/u', $text) ?: []), static fn ($n) => $n !== '')));
        if ($names === []) {
            return [[], []];
        }
        $names = array_slice($names, 0, 500);
        $rows = Db::get()->all('SELECT id, username FROM user WHERE username IN (' . implode(',', array_fill(0, count($names), '?')) . ')', $names);
        $found = array_map('mb_strtolower', array_column($rows, 'username'));
        return [array_map('intval', array_column($rows, 'id')), array_values(array_filter($names, static fn ($n) => !in_array(mb_strtolower($n), $found, true)))];
    }

    /** Logins of a bonus's accounts (for the admin form). */
    public static function logins(array $ids): string
    {
        if ($ids === []) {
            return '';
        }
        return implode(', ', array_column(Db::get()->all('SELECT username FROM user WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids), 'username'));
    }

    /** @return list<array> */
    private static function rewards(array $in, array &$bad): array
    {
        $out = [];
        foreach (array_slice(array_values(array_filter($in, 'is_array')), 0, self::MAX_REWARDS) as $k => $r) {
            $reward = BattlePass::reward($r, $bad, t('vip.reward_n', ['n' => $k + 1]), 1);
            if ($reward !== null) {
                $out[] = $reward;
            }
        }
        if ($out === []) {
            $bad[] = t('sbon.no_rewards');
        }
        return $out;
    }

    /** Is the account in this bonus's audience (and has a character on its server)? */
    private static function eligible(array $b, array $user): bool
    {
        $uid = (int) $user['id'];
        if ($b['audience'] === 'only' ? !in_array($uid, $b['users'], true) : in_array($uid, $b['users'], true)) {
            return false;
        }
        foreach (\Sam\Repo\CharacterRepo::forAccount((string) $user['userId']) as $c) {
            if ((int) $c['ServerClusterId'] === (int) $b['server_id']) {
                return true;
            }
        }
        return false;
    }

    /** Bonuses the account can claim now. @return list<array> */
    public static function offers(array $user): array
    {
        if (!self::ready()) {
            return [];
        }
        $now = time();
        $rows = Db::get()->all(
            'SELECT b.* FROM server_bonuses b WHERE b.starts_at <= ? AND b.ends_at > ?
               AND NOT EXISTS (SELECT 1 FROM server_bonus_claims c WHERE c.bonus_id = b.id AND c.user_id = ?) ORDER BY b.ends_at',
            [$now, $now, (int) $user['id']]
        );
        return array_values(array_filter(array_map([self::class, 'decode'], $rows), static fn ($b) => self::eligible($b, $user)));
    }

    /** Claims a server bonus. Throws RuntimeException: none, claimed. @return list<array> rewards */
    public static function claim(array $user, int $id): array
    {
        $b = self::find($id);
        $now = time();
        if ($b === null || (int) $b['starts_at'] > $now || (int) $b['ends_at'] <= $now || !self::eligible($b, $user)) {
            throw new RuntimeException('none');
        }
        $userId = (int) $user['id'];
        Db::get()->transaction(static function (Db $db) use ($b, $userId): void {
            try {
                $db->exec('INSERT INTO server_bonus_claims (bonus_id, user_id, rewards) VALUES (?, ?, ?)', [(int) $b['id'], $userId, json_encode($b['rewards'])]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new RuntimeException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $b['rewards'], InventoryRepo::boundStack((int) $b['server_id']));
        });
        return $b['rewards'];
    }

    // ---------- the new player bonus ----------

    /** @return array{on: bool, days: int, rewards: list<array>} */
    public static function newbie(): array
    {
        $s = json_decode((string) @file_get_contents(self::newbieFile()), true);
        return ['on' => (bool) ($s['on'] ?? false), 'days' => max(1, min(365, (int) ($s['days'] ?? 7))),
            'rewards' => array_values(array_filter((array) ($s['rewards'] ?? []), 'is_array'))];
    }

    /** @return list<string> bad fields */
    public static function saveNewbie(array $in): array
    {
        $bad = [];
        $days = (int) ($in['days'] ?? 7);
        if ($days < 1 || $days > 365) {
            $bad[] = t('sbon.newbie_days');
        }
        $rewards = self::rewards((array) ($in['rewards'] ?? []), $bad);
        if (empty($in['on']) && $rewards === []) {
            $bad = array_values(array_diff($bad, [t('sbon.no_rewards')])); // switched off without rewards: fine
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::newbieFile());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::newbieFile(), json_encode(['on' => !empty($in['on']), 'days' => $days, 'rewards' => $rewards], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::newbieFile());
        }
        return [];
    }

    /** The new player bonus for this account now: ['until' => unix time, 'rewards' => …] or null. */
    public static function newbieOffer(array $user): ?array
    {
        $s = self::newbie();
        if (!self::ready() || !$s['on'] || $s['rewards'] === []) {
            return null;
        }
        $reg = strtotime((string) ($user['trn_date'] ?? ''));
        if ($reg === false || $reg < time() - $s['days'] * 86400) {
            return null;
        }
        if (Db::get()->value('SELECT 1 FROM newbie_bonus_claims WHERE user_id = ?', [(int) $user['id']]) !== null) {
            return null;
        }
        return ['until' => $reg + $s['days'] * 86400, 'rewards' => $s['rewards']];
    }

    /** Throws RuntimeException: none, claimed. @return list<array> rewards */
    public static function claimNewbie(array $user): array
    {
        $offer = self::newbieOffer($user) ?? throw new RuntimeException('none');
        $userId = (int) $user['id'];
        Db::get()->transaction(static function (Db $db) use ($offer, $userId): void {
            try {
                $db->exec('INSERT INTO newbie_bonus_claims (user_id, rewards) VALUES (?, ?)', [$userId, json_encode($offer['rewards'])]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new RuntimeException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $offer['rewards']);
        });
        return $offer['rewards'];
    }

    /** Bonuses waiting in the cabinet (the cabinet counter). */
    public static function claimableCount(array $user): int
    {
        return count(self::offers($user)) + (self::newbieOffer($user) !== null ? 1 : 0);
    }

    private static function newbieFile(): string
    {
        return BASE_PATH . '/storage/data/newbie_bonus.json';
    }
}
