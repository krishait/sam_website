<?php
declare(strict_types=1);

namespace Sam\Domain;

use DateTimeImmutable;
use RuntimeException;
use Sam\Core\Db;

/**
 * Monthly top-up ladder (Admin → Оплата → Накопичувальне поповнення, top-up page, bonus center): the G-Coins an account
 * bought this calendar month (site time zone; real top-ups only, TopUp::ACTIONS — not the bonuses) climb steps «from N
 * GC», each with up to MAX_REWARDS gifts like the VIP ones, taken once per month and step. A new month starts from zero.
 * Settings: storage/data/topup_ladder.json; claims: topup_ladder_claims (sql_rewards_v2.sql).
 */
final class TopUpLadder
{
    public const MAX_STEPS = 6;
    public const MAX_REWARDS = 2;

    private static ?array $settings = null;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'topup_ladder_claims'"
        ) !== null;
    }

    /** @return array{on: bool, steps: list<array{amount: int, rewards: list<array>}>} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            $steps = array_values(array_filter((array) ($s['steps'] ?? []), static fn ($x) => is_array($x) && (int) ($x['amount'] ?? 0) > 0 && !empty($x['rewards'])));
            usort($steps, static fn ($a, $b) => (int) $a['amount'] <=> (int) $b['amount']);
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'steps' => $steps];
        }
        return self::$settings;
    }

    public static function enabled(): bool
    {
        return self::settings()['on'] && self::settings()['steps'] !== [] && self::ready();
    }

    public static function month(): string
    {
        return (new DateTimeImmutable('now', app_tz()))->format('Y-m');
    }

    /** G-Coins bought this month. */
    public static function total(int $userId): int
    {
        $start = new DateTimeImmutable('first day of this month 00:00', app_tz());
        return (int) Db::get()->value('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE user_id = ? AND action IN (' . TopUp::in() . ') AND created_at >= ? AND created_at < ?',
            [$userId, ...TopUp::ACTIONS, $start->format('Y-m-d H:i:s'), $start->modify('+1 month')->format('Y-m-d H:i:s')]);
    }

    /**
     * This month for the account. @return array{total: int, month: string, ends: int, steps: list<array{amount: int, rewards: list<array>, reached: bool, claimed: ?string}>}
     */
    public static function state(int $userId): array
    {
        $total = self::total($userId);
        $claimed = [];
        foreach (Db::get()->all('SELECT step, claimed_at FROM topup_ladder_claims WHERE user_id = ? AND month = ?', [$userId, self::month()]) as $r) {
            $claimed[(int) $r['step']] = (string) $r['claimed_at'];
        }
        $steps = array_map(static fn ($s) => $s + ['reached' => $total >= (int) $s['amount'], 'claimed' => $claimed[(int) $s['amount']] ?? null], self::settings()['steps']);
        return ['total' => $total, 'month' => self::month(), 'ends' => (new DateTimeImmutable('first day of next month 00:00', app_tz()))->getTimestamp() - 1, 'steps' => $steps];
    }

    /** Takes a reached step of this month. Throws GuildRewardException: off, row, not_done, claimed. @return list<array> rewards */
    public static function claim(array $user, int $amount): array
    {
        if (!self::enabled()) {
            throw new GuildRewardException('off');
        }
        $step = null;
        foreach (self::settings()['steps'] as $s) {
            $step = (int) $s['amount'] === $amount ? $s : $step;
        }
        if ($step === null) {
            throw new GuildRewardException('row');
        }
        $userId = (int) $user['id'];
        $month = self::month();
        Db::get()->transaction(static function (Db $db) use ($userId, $amount, $step, $month): void {
            if (self::total($userId) < $amount) {
                throw new GuildRewardException('not_done');
            }
            try {
                $db->exec('INSERT INTO topup_ladder_claims (user_id, month, step) VALUES (?, ?, ?)', [$userId, $month, $amount]);
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) {
                    throw new GuildRewardException('claimed');
                }
                throw $e;
            }
            VipRewards::grant($db, $userId, $step['rewards']);
        });
        return $step['rewards'];
    }

    /** Steps a top-up of $coins has just reached (after TopUp::credit): their amounts. @return list<int> */
    public static function reachedBy(int $userId, int $coins): array
    {
        if (!self::enabled() || $coins <= 0) {
            return [];
        }
        $after = self::total($userId);
        $before = $after - $coins;
        return array_values(array_filter(array_map(static fn ($s) => (int) $s['amount'], self::settings()['steps']), static fn ($a) => $before < $a && $after >= $a));
    }

    /** Admin form. @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $steps = [];
        foreach (array_slice(array_values(array_filter((array) ($in['steps'] ?? []), 'is_array')), 0, self::MAX_STEPS) as $i => $s) {
            $label = t('ladder.step_n', ['n' => $i + 1]);
            $rewards = [];
            foreach (array_slice(array_values(array_filter((array) ($s['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $r) {
                $reward = BattlePass::reward($r, $bad, $label, 1);
                if ($reward !== null) {
                    $rewards[] = $reward;
                }
            }
            if ($rewards === []) {
                continue;
            }
            $amount = (int) ($s['amount'] ?? 0);
            if ($amount < 1 || $amount > 100_000_000) {
                $bad[] = $label . ': ' . t('ladder.amount');
                continue;
            }
            $steps[] = ['amount' => $amount, 'rewards' => $rewards];
        }
        if (count(array_unique(array_column($steps, 'amount'))) !== count($steps)) {
            $bad[] = t('ladder.err_same');
        }
        if ($bad) {
            return $bad;
        }
        usort($steps, static fn ($a, $b) => $a['amount'] <=> $b['amount']);
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['on' => !empty($in['on']), 'steps' => $steps], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/topup_ladder.json';
    }
}
