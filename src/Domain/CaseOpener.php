<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Repo\BalanceRepo;
use Sam\Repo\CaseRepo;

/**
 * Opens one case for a user. Everything happens in one transaction with the
 * counter row locked, so double clicks / parallel requests cannot open a case twice.
 *
 * Differences from the old site (bugs fixed):
 *  - bonus server must be chosen (1..5) on the server side, not only by a disabled button;
 *  - random_int() instead of rand();
 *  - mystery prizes never include test/site items or the mystery case itself;
 *  - mystery prizes go to a separate "free" stack with buy_price 0, so they cannot be
 *    merged into a bought stack and sold back for coins.
 */
final class CaseOpener
{
    public const TYPES = ['daily', 'weekly', 'premium', 'vip', 'mystery', 'event'];
    /** Mystery cases opened at once by the «×10» button. */
    public const MANY = 10;

    /** gifts.gift_type values used by the old site. */
    private const GIFT_TYPE = ['daily' => 1, 'premium' => 2, 'weekly' => 3, 'vip' => 4];

    private const DEFAULT_REWARDS = [
        // [min, max] for normal players, [min, max] for premium
        'daily' => [[20, 40], [40, 80]],
        'weekly' => [[200, 250], [400, 450]],
        'premium' => [[400, 450], [600, 650]],
    ];

    private const DEFAULT_EXCLUDED = ['gems', 'blessings', 'other', 'vipshop', 'test', 'siteitem'];

    /**
     * @return array{type: string, kind: string, amount?: int, currency?: string, item?: array, remaining: int|null}
     * @throws CaseException with a translation key under "cases.err_"
     */
    public static function open(array $user, string $type): array
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new CaseException('unknown');
        }
        return Db::get()->transaction(static fn (Db $db) => match ($type) {
            'daily', 'weekly', 'premium' => self::openCoinCase($db, $user, $type),
            'vip' => self::openVip($db, $user),
            'mystery' => self::openMystery($db, $user),
            'event' => Events::openCase($db, $user), // the limited case of a running event (Admin → Події)
        });
    }

    /**
     * Opens $n mystery cases at once, in one transaction: all of them or none (not enough cases, no prizes, any error).
     * Every case is judged exactly like a single open. @return list<array> the results in order
     */
    public static function openMysteryMany(array $user, int $n): array
    {
        return Db::get()->transaction(static function (Db $db) use ($user, $n): array {
            $have = (int) $db->value(
                'SELECT COALESCE(SUM(ui.quantity), 0) FROM user_inventory ui JOIN shop_items si ON si.id = ui.item_id WHERE ui.user_id = ? AND si.itemid = ? FOR UPDATE',
                [(int) $user['id'], CaseRepo::MYSTERY_ITEM_ID]
            );
            if ($have < $n) {
                throw new CaseException('not_enough_many');
            }
            $out = [];
            for ($i = 0; $i < $n; $i++) {
                $out[] = self::openMystery($db, $user);
            }
            return $out;
        });
    }

    private static function openCoinCase(Db $db, array $user, string $type): array
    {
        $userId = (int) $user['id'];
        $currency = self::bonusCurrency($user);

        $count = $db->value(
            'SELECT available_count FROM user_case_status WHERE user_id = ? AND case_type = ? FOR UPDATE',
            [$userId, $type]
        );
        if ($count === null || (int) $count <= 0) {
            throw new CaseException('none_left');
        }

        // Admin → Бонусні кейси (defaults: config.php cases.rewards, the old site's numbers).
        [$min, $max] = \Sam\Repo\CaseSettings::range($type, self::premiumActive($user));
        // Best of two rolls, like the old site (can be turned off in the admin).
        $amount = \Sam\Repo\CaseSettings::all()['best_of_two'] ? max(random_int($min, $max), random_int($min, $max)) : random_int($min, $max);

        $db->exec(
            'UPDATE user_case_status SET available_count = available_count - 1, last_opened_at = NOW() WHERE user_id = ? AND case_type = ?',
            [$userId, $type]
        );
        BonusLedger::capAndRecord($db, $userId, $amount, $currency, 'CaseOpener'); // bonus statistics (B-Coins: not capped)
        $balance = BalanceRepo::change($db, $userId, $currency, $amount);
        self::logGift($db, (string) $user['username'], self::GIFT_TYPE[$type], $amount);

        return ['type' => $type, 'kind' => 'coins', 'amount' => $amount, 'currency' => $currency, 'balance' => $balance, 'remaining' => (int) $count - 1];
    }

    /** Premium as before: the premium flag (it is switched off outside the site when premium_until passes). */
    public static function premiumActive(array $user): bool
    {
        return (int) ($user['premium'] ?? 0) === 1;
    }

    private static function openVip(Db $db, array $user): array
    {
        $userId = (int) $user['id'];
        $level = Vip::info(Vip::totalDonated((string) $user['username']))['level'];
        if ($level < 1) {
            throw new CaseException('vip_required');
        }

        // Make sure the row exists, then lock it.
        $db->exec(
            "INSERT IGNORE INTO user_case_status (user_id, case_type, available_count, last_opened_at) VALUES (?, 'vip_weekly', 0, NULL)",
            [$userId]
        );
        $last = $db->value("SELECT last_opened_at FROM user_case_status WHERE user_id = ? AND case_type = 'vip_weekly' FOR UPDATE", [$userId]);
        if (CaseRepo::vipCooldownLeft($last === null ? null : (string) $last) > 0) {
            throw new CaseException('vip_cooldown');
        }

        $amount = Vip::chestCoins($level); // Admin → VIP per level, default level × 100
        $db->exec("UPDATE user_case_status SET last_opened_at = NOW() WHERE user_id = ? AND case_type = 'vip_weekly'", [$userId]);
        $amount = BonusLedger::capAndRecord($db, $userId, $amount, 'goldcoins', 'CaseOpener'); // free G-Coins: the daily cap
        $balance = $amount > 0 ? BalanceRepo::change($db, $userId, 'goldcoins', $amount) : (int) $db->value("SELECT balance FROM user_balances WHERE user_id = ? AND currency_type = 'goldcoins'", [$userId]);
        self::logGift($db, (string) $user['username'], self::GIFT_TYPE['vip'], $amount);

        return ['type' => 'vip', 'kind' => 'coins', 'amount' => $amount, 'currency' => 'goldcoins', 'balance' => $balance, 'remaining' => null];
    }

    private static function openMystery(Db $db, array $user): array
    {
        $userId = (int) $user['id'];

        // The case can sit in several stacks (bought with different currencies): take one from the biggest.
        $stack = $db->one(
            'SELECT ui.id, ui.quantity FROM user_inventory ui
               JOIN shop_items si ON si.id = ui.item_id
              WHERE ui.user_id = ? AND si.itemid = ? AND ui.quantity > 0
              ORDER BY ui.quantity DESC LIMIT 1 FOR UPDATE',
            [$userId, CaseRepo::MYSTERY_ITEM_ID]
        );
        if ($stack === null) {
            throw new CaseException('none_left');
        }

        // Admin → Бонусні кейси → Таємний кейс: the admin's own prize list…
        $mystery = \Sam\Repo\MysterySettings::all();
        if ($mystery['mode'] === 'list') {
            $reward = self::pickListPrize($mystery['prizes']) ?? throw new CaseException('no_prizes');
            if ((int) $stack['quantity'] > 1) {
                $db->exec('UPDATE user_inventory SET quantity = quantity - 1 WHERE id = ?', [(int) $stack['id']]);
            } else {
                $db->exec('DELETE FROM user_inventory WHERE id = ?', [(int) $stack['id']]);
            }
            BonusLedger::paid(static fn () => VipRewards::grant($db, $userId, [$reward])); // a bought case: its prize is not capped
            $itemRow = null;
            if ($reward['type'] === 'item') {
                $itemRow = $db->one('SELECT id, itemid, name_key, description_key, icon, rarity FROM shop_items WHERE id = ?', [(int) $reward['item']]);
                $db->exec(
                    "INSERT INTO transaction_logs (user_id, item_id, item_ingame_id, quantity, action_type, currency_used, price_paid) VALUES (?, ?, ?, ?, 'case_open', 'free', 0)",
                    [$userId, (int) $reward['item'], (string) ($itemRow['itemid'] ?? ''), (int) $reward['amount']]
                );
            }
            $remaining = (int) $db->value(
                'SELECT COALESCE(SUM(ui.quantity), 0) FROM user_inventory ui JOIN shop_items si ON si.id = ui.item_id WHERE ui.user_id = ? AND si.itemid = ?',
                [$userId, CaseRepo::MYSTERY_ITEM_ID]
            );
            return ['type' => 'mystery', 'kind' => 'reward', 'prize' => $reward, 'item' => $itemRow, 'remaining' => $remaining];
        }
        // …or, as before, any item for sale (categories and rarity weights set there too).
        $prize = self::pickMysteryPrize($db);
        if ($prize === null) {
            throw new CaseException('no_prizes');
        }

        if ((int) $stack['quantity'] > 1) {
            $db->exec('UPDATE user_inventory SET quantity = quantity - 1 WHERE id = ?', [(int) $stack['id']]);
        } else {
            $db->exec('DELETE FROM user_inventory WHERE id = ?', [(int) $stack['id']]);
        }

        $db->exec(
            "INSERT INTO user_inventory (user_id, item_id, quantity, buy_price, currency_type) VALUES (?, ?, 1, 0, 'free')
             ON DUPLICATE KEY UPDATE quantity = quantity + 1",
            [$userId, (int) $prize['id']]
        );
        SendQueue::queueReward($userId, (int) $prize['id'], 'free', 'CaseOpener'); // on to the main character after the page (or it waits in «Не доставлені»)
        $db->exec(
            "INSERT INTO transaction_logs (user_id, item_id, item_ingame_id, quantity, action_type, currency_used, price_paid)
             VALUES (?, ?, ?, 1, 'case_open', 'free', 0)",
            [$userId, (int) $prize['id'], (string) $prize['itemid']]
        );

        $remaining = (int) $db->value(
            'SELECT COALESCE(SUM(ui.quantity), 0) FROM user_inventory ui JOIN shop_items si ON si.id = ui.item_id
              WHERE ui.user_id = ? AND si.itemid = ?',
            [$userId, CaseRepo::MYSTERY_ITEM_ID]
        );

        return ['type' => 'mystery', 'kind' => 'item', 'item' => $prize, 'remaining' => $remaining];
    }

    /**
     * Weighted by rarity when cases.mystery.rarity_weights is set in config,
     * otherwise every item has the same chance (old site behaviour).
     */
    private static function pickMysteryPrize(Db $db): ?array
    {
        $excluded = \Sam\Repo\MysterySettings::all()['exclude'] ?: ['test'];
        $in = implode(',', array_fill(0, count($excluded), '?'));
        $items = $db->all(
            "SELECT id, itemid, name_key, description_key, icon, rarity FROM shop_items
              WHERE is_visible = 1 AND is_visible_in_shop = 1 AND itemid <> ? AND category NOT IN ($in)",
            [CaseRepo::MYSTERY_ITEM_ID, ...$excluded]
        );
        if (!$items) {
            return null;
        }

        $weights = \Sam\Repo\MysterySettings::all()['weights'];
        $total = 0;
        $table = [];
        foreach ($items as $item) {
            $w = $weights ? (int) ($weights[$item['rarity']] ?? 0) : 1;
            if ($w > 0) {
                $total += $w;
                $table[] = [$total, $item];
            }
        }
        if ($total === 0) {
            return null;
        }
        $roll = random_int(1, $total);
        foreach ($table as [$upTo, $item]) {
            if ($roll <= $upTo) {
                return $item;
            }
        }
        return null;
    }

    /** One prize of the admin's list by weight. */
    private static function pickListPrize(array $prizes): ?array
    {
        $total = array_sum(array_map(static fn ($p) => (int) $p['weight'], $prizes));
        if ($total < 1) {
            return null;
        }
        $roll = random_int(1, $total);
        foreach ($prizes as $p) {
            $roll -= (int) $p['weight'];
            if ($roll <= 0) {
                unset($p['weight']);
                return $p;
            }
        }
        return null;
    }

    private static function bonusCurrency(array $user): string
    {
        $svr = Servers::bonusOf($user); // the main character's server
        if ($svr < 1) {
            throw new CaseException('no_server');
        }
        return BalanceRepo::coinColumnForServer($svr);
    }

    private static function logGift(Db $db, string $username, int $giftType, int $amount): void
    {
        $db->exec('INSERT INTO gifts (username, gift_type, coins) VALUES (?, ?, ?)', [$username, (string) $giftType, $amount]);
    }
}
