<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Db;
use Sam\Core\ErrorHandler;
use Sam\Repo\BalanceRepo;
use Sam\Repo\CharacterRepo;
use Sam\Repo\InventoryRepo;

/**
 * VIP gifts (cabinet → VIP rewards): one gift per VIP level 1-100, set by the admin (Admin → VIP), claimed once per
 * account when the account's VIP level reaches it. A gift is up to Vip::MAX_REWARDS battle-pass-style rewards:
 * G-Coins, premium days or site items. Items go to the site inventory ('free' stack: can be sent, not sold) and, when
 * the player picked a character, are sent on to it right away by the inventory's own delivery (Delivery::send), so a
 * failed letter simply leaves them in the inventory.
 *
 * Table vip_reward_claims (sql_vip_rewards.sql): primary key (user_id, level), inserted in the same transaction as the
 * rewards, so a double click or two tabs can never claim a level twice.
 */
final class VipRewards
{
    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vip_reward_claims'"
        ) !== null;
    }

    /** @return array<int, string> level => claimed_at */
    public static function claimed(int $userId): array
    {
        if (!self::ready()) {
            return [];
        }
        $out = [];
        foreach (Db::get()->all('SELECT level, claimed_at FROM vip_reward_claims WHERE user_id = ?', [$userId]) as $r) {
            $out[(int) $r['level']] = (string) $r['claimed_at'];
        }
        return $out;
    }

    /** Levels with a gift the player may claim now (for the cabinet's VIP block). */
    public static function claimableCount(array $user, int $vipLevel): int
    {
        if (!self::ready() || $vipLevel < 1) {
            return 0;
        }
        $claimed = self::claimed((int) $user['id']);
        $n = 0;
        foreach (array_slice(Vip::levels(), 0, $vipLevel) as $i => $l) {
            $n += $l['rewards'] !== [] && !isset($claimed[$i + 1]) ? 1 : 0;
        }
        return $n;
    }

    /**
     * Throws VipException: off, level, locked, character, claimed.
     * $character: "" (items stay in the site inventory) or "<server>:<CharacterId>" of one of the account's characters.
     * @return array{rewards: list<array>, sent: list<array{reward: array, sent: int}>, kept: list<array{reward: array, reason: string}>, character: ?array}
     */
    public static function claim(array $user, int $level, string $character): array
    {
        if (!self::ready()) {
            throw new VipException('off');
        }
        $rewards = Vip::levels()[$level - 1]['rewards'] ?? [];
        if ($level < 1 || $rewards === []) {
            throw new VipException('level');
        }
        if (Vip::info(Vip::totalDonated((string) $user['username']))['level'] < $level) {
            throw new VipException('locked');
        }
        $char = null;
        if ($character !== '') {
            $char = CharacterRepo::ownedBy((string) $user['userId'], $character);
            if ($char === null) {
                throw new VipException('character');
            }
        }
        $userId = (int) $user['id'];

        Db::get()->transaction(static function (Db $db) use ($userId, $level, $char, $rewards): void {
            try {
                $db->exec(
                    'INSERT INTO vip_reward_claims (user_id, level, character_id, server_id) VALUES (?, ?, ?, ?)',
                    [$userId, $level, $char['CharacterId'] ?? null, $char !== null ? (int) $char['ServerClusterId'] : null]
                );
            } catch (\mysqli_sql_exception $e) {
                if ($e->getCode() === 1062) { // duplicate key: already claimed
                    throw new VipException('claimed');
                }
                throw $e;
            }
            self::grant($db, $userId, $rewards);
        });
        return ['rewards' => $rewards, 'character' => $char] + self::deliver($user, $char, $rewards, 'vip');
    }

    /**
     * Puts rewards (G-Coins, B-Coins of a server, premium days, site items into the 'free' stack) on the account.
     * Inside the claim's transaction. Every reward on the site goes through here. $stack: the inventory stack of the
     * items ('free', or a server-bound one: InventoryRepo::boundStack()).
     */
    public static function grant(Db $db, int $userId, array $rewards, string $stack = 'free', ?string $letter = null, ?string $to = null): void
    {
        foreach ($rewards as $r) {
            $amount = (int) $r['amount'];
            $currency = BattlePass::rewardCurrency((string) $r['type'], $userId);
            if ($currency === 'goldcoins') { // the daily cap of free G-Coins from all bonuses (Admin → Статистика бонусів)
                $amount = BonusLedger::capGc($db, $userId, $amount);
                $r['amount'] = $amount;
                if ($amount <= 0) {
                    continue;
                }
            }
            BonusLedger::record($db, $userId, $r, $currency); // Admin → Статистика бонусів
            if ($currency !== null) { // 'coins' = G-Coins, 'bcoins<N>' = B-Coins of server N, 'bcoins' = of the bonus server
                BalanceRepo::change($db, $userId, $currency, $amount);
                continue;
            }
            match ($r['type']) {
                'premium' => $db->exec(
                    'UPDATE user SET premium = 1, premium_until = GREATEST(COALESCE(premium_until, NOW()), NOW()) + INTERVAL ? DAY WHERE id = ?',
                    [$amount, $userId]
                ),
                // Items go on to the main character by themselves (send queue, after the page); without one they wait
                // in «Не доставлені».
                'item' => [InventoryRepo::add($db, $userId, (int) $r['item'], $amount, 0.0, $stack),
                    SendQueue::queueReward($userId, (int) $r['item'], $stack, $letter ??= BonusLedger::source(), $to)], // the letter names the mechanic (GameLetter)
                default => null,
            };
        }
    }

    /**
     * Item rewards on to the character (after grant() committed): one Delivery::send per item from the 'free' stack;
     * what is not sent stays in the inventory. $path labels the delivery for Admin → Deliveries.
     * @return array{sent: list<array{reward: array, sent: int}>, kept: list<array{reward: array, reason: string}>}
     */
    public static function deliver(array $user, ?array $char, array $rewards, string $path): array
    {
        $userId = (int) $user['id'];
        $sent = [];
        $kept = [];
        foreach ($rewards as $r) {
            if ($r['type'] !== 'item') {
                continue;
            }
            if ($char === null) {
                $kept[] = ['reward' => $r, 'reason' => 'inventory'];
                continue;
            }
            $slotId = (int) Db::get()->value(
                "SELECT id FROM user_inventory WHERE user_id = ? AND item_id = ? AND currency_type = 'free'",
                [$userId, (int) $r['item']]
            );
            try {
                $d = $slotId > 0 ? Delivery::send($user, $slotId, (int) $r['amount'], CharacterRepo::ref($char), $path) : null;
            } catch (ShopException $e) {
                $d = ['sent' => 0, 'status' => $e->getMessage()];
            } catch (\Throwable $e) {
                ErrorHandler::log($e);
                $d = ['sent' => 0, 'status' => 'error'];
            }
            if ($d !== null && $d['sent'] > 0) {
                $sent[] = ['reward' => $r, 'sent' => (int) $d['sent']];
            }
            if (($d['uncertain'] ?? 0) > 0) {
                $kept[] = ['reward' => $r, 'reason' => \Sam\Game\Iweb::NO_ANSWER];
            } elseif ($d === null || $d['sent'] < (int) $r['amount']) {
                $kept[] = ['reward' => $r, 'reason' => (string) ($d['status'] ?? 'not_found')];
            }
        }
        return ['sent' => $sent, 'kept' => $kept];
    }
}
