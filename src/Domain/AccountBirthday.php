<?php
declare(strict_types=1);

namespace Sam\Domain;

use DateTimeImmutable;
use RuntimeException;
use Sam\Core\Db;

/**
 * Account birthday (Admin → День народження акаунта, cabinet card, banner): every year on the day the account was
 * registered (user.trn_date; 29 Feb → 28 Feb) the player takes a gift — within `days` days after it. Gifts by years
 * on the project: tiers «from N years» (the largest tier reached counts), up to MAX_REWARDS rewards each, like the
 * VIP gifts. Once per account and year (account_birthday_claims, sql_rewards_v2.sql). Settings: storage/data/birthday.json.
 */
final class AccountBirthday
{
    public const MAX_TIERS = 5;
    public const MAX_REWARDS = 2;

    private static ?array $settings = null;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'account_birthday_claims'"
        ) !== null;
    }

    /** @return array{on: bool, days: int, tiers: list<array{from: int, rewards: list<array>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $tiers = array_values(array_filter((array) ($s['tiers'] ?? []), static fn ($t) => is_array($t) && (int) ($t['from'] ?? 0) >= 1 && !empty($t['rewards'])));
            usort($tiers, static fn ($a, $b) => (int) $a['from'] <=> (int) $b['from']);
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'days' => max(1, min(30, (int) ($s['days'] ?? 7))), 'tiers' => $tiers];
        }
        return self::$settings;
    }

    public static function enabled(): bool
    {
        return self::settings()['on'] && self::settings()['tiers'] !== [] && self::ready();
    }

    /** The gifts for this many years (the largest tier reached), or []. */
    public static function rewardsFor(int $years): array
    {
        $out = [];
        foreach (self::settings()['tiers'] as $t) {
            if ($years >= (int) $t['from']) {
                $out = $t['rewards'];
            }
        }
        return $out;
    }

    /**
     * The account's birthday now: years on the project, the day, until when it can be taken, rewards, claimed.
     * @return array{years: int, day: int, until: int, rewards: list<array>, claimed: bool}|null null = not its birthday now
     */
    public static function current(array $user): ?array
    {
        if (!self::enabled() || empty($user['trn_date'])) {
            return null;
        }
        $tz = app_tz();
        $reg = (new DateTimeImmutable((string) $user['trn_date']))->setTimezone($tz);
        $today = new DateTimeImmutable('today', $tz);
        foreach ([(int) $today->format('Y'), (int) $today->format('Y') - 1] as $year) {
            $years = $year - (int) $reg->format('Y');
            if ($years < 1) {
                continue;
            }
            $m = (int) $reg->format('n');
            $d = (int) $reg->format('j');
            if ($m === 2 && $d === 29 && !checkdate(2, 29, $year)) {
                $d = 28;
            }
            $day = $today->setDate($year, $m, $d);
            $until = $day->modify('+' . self::settings()['days'] . ' days');
            if ($today >= $day && $today < $until) {
                $rewards = self::rewardsFor($years);
                if ($rewards === []) {
                    return null;
                }
                $claimed = Db::get()->value('SELECT 1 FROM account_birthday_claims WHERE user_id = ? AND years = ?', [(int) $user['id'], $years]) !== null;
                return ['years' => $years, 'day' => $day->getTimestamp(), 'until' => $until->getTimestamp() - 1, 'rewards' => $rewards, 'claimed' => $claimed];
            }
        }
        return null;
    }

    public static function claimable(array $user): bool
    {
        $c = self::current($user);
        return $c !== null && !$c['claimed'];
    }

    /** Throws GuildRewardException: off (not the birthday now), claimed. */
    public static function claim(array $user): array
    {
        $c = self::current($user);
        if ($c === null) {
            throw new GuildRewardException('off');
        }
        $userId = (int) $user['id'];
        Db::get()->transaction(static function (Db $db) use ($userId, $c): void {
            try {
                $db->exec('INSERT INTO account_birthday_claims (user_id, years) VALUES (?, ?)', [$userId, $c['years']]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new GuildRewardException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $c['rewards']);
        });
        return $c;
    }

    /** Admin form. @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $tiers = [];
        foreach (array_slice(array_values(array_filter((array) ($in['tiers'] ?? []), 'is_array')), 0, self::MAX_TIERS) as $i => $t) {
            $label = t('bday.tier_n', ['n' => $i + 1]);
            $rewards = [];
            foreach (array_slice(array_values(array_filter((array) ($t['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                $reward = BattlePass::reward($r, $bad, $label, 1);
                if ($reward !== null) {
                    $rewards[] = $reward;
                }
            }
            if ($rewards === []) {
                continue;
            }
            $from = (int) ($t['from'] ?? 0);
            if ($from < 1 || $from > 50) {
                $bad[] = $label . ': ' . t('bday.from');
                continue;
            }
            $tiers[] = ['from' => $from, 'rewards' => $rewards];
        }
        if (count(array_unique(array_column($tiers, 'from'))) !== count($tiers)) {
            $bad[] = t('bday.err_same');
        }
        $days = (int) ($in['days'] ?? 7);
        if ($days < 1 || $days > 30) {
            $bad[] = t('bday.days');
        }
        if ($bad) {
            return $bad;
        }
        usort($tiers, static fn ($a, $b) => $a['from'] <=> $b['from']);
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['on' => !empty($in['on']), 'days' => $days, 'tiers' => $tiers], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /** Admin: gifts taken per year on the project. @return array<int, int> */
    public static function stats(): array
    {
        if (!self::ready()) {
            return [];
        }
        $out = [];
        foreach (Db::get()->all('SELECT years, COUNT(*) AS n FROM account_birthday_claims GROUP BY years ORDER BY years') as $r) {
            $out[(int) $r['years']] = (int) $r['n'];
        }
        return $out;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/birthday.json';
    }
}
