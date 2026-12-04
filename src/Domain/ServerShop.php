<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Db;
use Sam\Repo\BalanceRepo;
use Sam\Repo\CharacterRepo;
use Sam\Repo\ShopRepo;

/**
 * Shop rules per server (Admin → Сервери) when an item is bought straight for a character:
 *  - B-Coins: only those of the character's server (BalanceRepo::coinColumnForServer: the common ones, or a new server's
 *    own wallet), so savings of other servers never reach a new one;
 *  - G-Coins: on a new server at most gc_daily_limit a day per account (table server_gc_spend, sql_server_gc.sql).
 */
final class ServerShop
{
    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'server_gc_spend'"
        ) !== null;
    }

    /**
     * Throws ShopException when the coin does not fit the character's server. Returns the server id when a G-Coin
     * purchase there must be counted (a new server), else null. $to: CharacterRepo::ref or '' / 'inventory'.
     */
    public static function check(array $user, string $to, string $currency, int $itemId, int $packs): ?int
    {
        if ($to === '' || $to === 'inventory' || !Servers::ready()) {
            return null;
        }
        $char = CharacterRepo::ownedBy((string) $user['userId'], $to);
        if ($char === null) {
            return null; // Delivery refuses it later with its own message
        }
        $server = (int) $char['ServerClusterId'];
        $wallet = BalanceRepo::coinColumnForServer($server);
        if ($currency !== 'goldcoins' && $currency !== $wallet) {
            throw new ShopException('wrong_server_coin', ['cur' => currency_label($wallet)]);
        }
        $s = Servers::get($server);
        if ($currency !== 'goldcoins' || $s === null || !$s['is_new'] || !self::ready()) {
            return null;
        }
        $item = ShopRepo::forSale($itemId);
        $vip = Vip::info(Vip::totalDonated((string) $user['username']))['discount'];
        $cost = $item !== null ? ShopRepo::priceFor($item, $vip, 'goldcoins') * max(1, $packs) : 0;
        $spent = (int) Db::get()->value('SELECT amount FROM server_gc_spend WHERE user_id = ? AND server_id = ? AND day = CURDATE()', [(int) $user['id'], $server]);
        if ($spent + $cost > $s['gc_daily_limit']) {
            throw new ShopException('gc_day_limit', ['left' => number(max(0, $s['gc_daily_limit'] - $spent)), 'max' => number($s['gc_daily_limit']), 'server' => $s['name']]);
        }
        return $server;
    }

    public static function recordGc(int $userId, int $server, int $cost): void
    {
        if ($cost <= 0 || !self::ready()) {
            return;
        }
        Db::get()->exec('INSERT INTO server_gc_spend (user_id, server_id, day, amount) VALUES (?, ?, CURDATE(), ?) ON DUPLICATE KEY UPDATE amount = amount + VALUES(amount)',
            [$userId, $server, $cost]);
    }
}
