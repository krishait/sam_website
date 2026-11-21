<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Repo\BalanceRepo;

/**
 * Gift for the first top-up (Admin → Оплата → Подарунок за перше поповнення): the account's first real top-up of at least
 * the minimum (no earlier row of TopUp::DONATED_ACTIONS of that size or more: FunPay, PayPal, Monobank, old-site and admin
 * credits; smaller earlier top-ups do not use it up) gets +percent G-Coins
 * (own payments row topup_first_bonus, order id <payment>:first, not counted as donated) and up to MAX_REWARDS gifts like
 * the VIP ones, inside TopUp::credit's transaction. It adds to the x2 / happy hours bonus (those are about the time, this
 * one about the account). Settings: storage/data/first_topup.json; no SQL.
 */
final class FirstTopUp
{
    public const ACTION = 'topup_first_bonus';
    public const MAX_PERCENT = 300;
    public const MAX_REWARDS = 2;

    private static ?array $settings = null;

    /** @return array{on: bool, percent: int, min: int, rewards: list<array>} min: smallest top-up (coins) that gets it */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            self::$settings = ['on' => (bool) ($s['on'] ?? false), 'percent' => max(0, min(self::MAX_PERCENT, (int) ($s['percent'] ?? 0))),
                'min' => max(0, (int) ($s['min'] ?? 0)), 'rewards' => array_values(array_filter((array) ($s['rewards'] ?? []), 'is_array'))];
        }
        return self::$settings;
    }

    public static function enabled(): bool
    {
        $s = self::settings();
        return $s['on'] && ($s['percent'] > 0 || $s['rewards'] !== []);
    }

    /** The account never topped up (the offer is shown to it). */
    public static function eligible(int $userId): bool
    {
        return self::enabled() && Db::get()->value('SELECT 1 FROM payments WHERE user_id = ? AND ((action IN (' . TopUp::in(TopUp::DONATED_ACTIONS) . ') AND amount >= ?) OR action = ?) LIMIT 1',
            [$userId, ...TopUp::DONATED_ACTIONS, max(1, self::settings()['min']), self::ACTION]) === null;
    }

    /**
     * Inside TopUp::credit, before the payment row is written: when this is the account's first top-up, gives the bonus.
     * The user row is locked, so two first payments at once cannot both get it. @return array{coins: int, rewards: list<array>}
     */
    public static function applyInTx(Db $db, array $user, int $coins, string $paymentId): array
    {
        $none = ['coins' => 0, 'rewards' => []];
        $s = self::settings();
        if (!self::enabled() || $coins <= 0 || $coins < $s['min']) {
            return $none;
        }
        $userId = (int) $user['id'];
        $db->value('SELECT id FROM user WHERE id = ? FOR UPDATE', [$userId]);
        if ($db->value('SELECT 1 FROM payments WHERE user_id = ? AND ((action IN (' . TopUp::in(TopUp::DONATED_ACTIONS) . ') AND amount >= ?) OR action = ?) LIMIT 1',
            [$userId, ...TopUp::DONATED_ACTIONS, max(1, $s['min']), self::ACTION]) !== null) {
            return $none;
        }
        $bonus = intdiv($coins * $s['percent'], 100);
        if ($bonus > 0) {
            BalanceRepo::change($db, $userId, 'goldcoins', $bonus);
        }
        // The row also marks the gift as given (even with 0 coins and only items).
        $db->exec('INSERT INTO payments (user_id, username, amount, action, order_id, created_at) VALUES (?, ?, ?, ?, ?, NOW())',
            [$userId, (string) $user['username'], $bonus, self::ACTION, mb_substr($paymentId, 0, 93) . ':first']);
        if ($s['rewards'] !== []) {
            VipRewards::grant($db, $userId, $s['rewards']);
        }
        return ['coins' => $bonus, 'rewards' => $s['rewards']];
    }

    /** Admin form. @return list<string> bad fields */
    public static function save(array $in): array
    {
        $bad = [];
        $percent = (int) ($in['percent'] ?? 0);
        $min = (int) ($in['min'] ?? 0);
        if ($percent < 0 || $percent > self::MAX_PERCENT) {
            $bad[] = t('first.percent', ['max' => self::MAX_PERCENT]);
        }
        if ($min < 0 || $min > 1_000_000) {
            $bad[] = t('first.min');
        }
        $rewards = [];
        foreach (array_slice(array_values(array_filter((array) ($in['rewards'] ?? []), 'is_array')), 0, self::MAX_REWARDS) as $i => $r) {
            $reward = BattlePass::reward($r, $bad, t('first.gift_n', ['n' => $i + 1]), 1);
            if ($reward !== null) {
                $rewards[] = $reward;
            }
        }
        if (!empty($in['on']) && $percent === 0 && $rewards === []) {
            $bad[] = t('first.err_empty');
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode(['on' => !empty($in['on']), 'percent' => $percent, 'min' => $min, 'rewards' => $rewards], JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    /** Admin: how many accounts got it. */
    public static function given(): int
    {
        return (int) Db::get()->value('SELECT COUNT(*) FROM payments WHERE action = ?', [self::ACTION]);
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/first_topup.json';
    }
}
