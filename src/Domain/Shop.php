<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Repo\BalanceException;
use Sam\Repo\BalanceRepo;
use Sam\Repo\InventoryRepo;
use Sam\Repo\ShopRepo;

final class Shop
{
    /**
     * Buys $packs packs of an item. Price, currency and limits are all re-checked here,
     * nothing from the browser is trusted except "which item, how many, which allowed currency".
     * @return array{items: int, cost: int, currency: string, balance: ?int}
     */
    public static function buy(array $user, int $itemId, int $packs, string $currency): array
    {
        $maxPacks = (int) Config::get('shop.max_packs', 999);
        if ($packs < 1 || $packs > $maxPacks) {
            throw new ShopException('bad_quantity', ['max' => $maxPacks]);
        }
        $userId = (int) $user['id'];
        $vipInfo = Vip::info(Vip::totalDonated((string) $user['username']));
        $discount = $vipInfo['discount'];
        $vipLevel = (int) $vipInfo['level'];
        $premium = CaseOpener::premiumActive($user);

        try {
            return Db::get()->transaction(static function (Db $db) use ($userId, $itemId, $packs, $currency, $discount, $vipLevel, $premium): array {
                $item = $db->one('SELECT * FROM shop_items WHERE id = ? AND is_visible_in_shop = 1', [$itemId]);
                if ($item === null || $item['category'] === 'test') {
                    throw new ShopException('not_found');
                }
                // Admin → Магазин → Категорії: a minimum VIP level and / or premium.
                if (!\Sam\Repo\ShopCategories::allows((string) $item['category'], $vipLevel, $premium)) {
                    throw new ShopException('category_locked', ['need' => \Sam\Repo\ShopCategories::requirement((string) $item['category'])]);
                }

                $perPack = max(1, (int) $item['quantity_per_price']);
                $items = $packs * $perPack;

                if ((int) $item['daily_limit'] > 0) {
                    // Count first, check after: the upsert locks the row, so two parallel
                    // purchases cannot both pass the limit. Rollback undoes it on failure.
                    $db->exec(
                        'INSERT INTO daily_purchase_history (user_id, item_id, quantity_purchased, purchase_date) VALUES (?, ?, ?, CURDATE())
                         ON DUPLICATE KEY UPDATE quantity_purchased = quantity_purchased + VALUES(quantity_purchased)',
                        [$userId, $itemId, $items]
                    );
                    $today = (int) $db->value(
                        'SELECT quantity_purchased FROM daily_purchase_history WHERE user_id = ? AND item_id = ? AND purchase_date = CURDATE()',
                        [$userId, $itemId]
                    );
                    if ($today > (int) $item['daily_limit']) {
                        throw new ShopException('daily_limit', ['left' => max(0, (int) $item['daily_limit'] - ($today - $items))]);
                    }
                }

                $unit = ShopRepo::priceFor($item, $discount, $currency); // the B-Coin price when the item has one
                $cost = $unit * $packs;
                $balance = null;
                if ($cost > 0) {
                    // «BC вибраного сервера» also means the B-Coins of the server of the character it is bought for (ServerShop checks which).
                    if (!in_array($currency, ShopRepo::currencies($item, $userId), true)
                        && !(ShopRepo::allowsServerBc($item) && in_array($currency, BalanceRepo::CURRENCIES, true) && $currency !== 'goldcoins')) {
                        throw new ShopException('bad_currency');
                    }
                    $balance = BalanceRepo::change($db, $userId, $currency, -$cost);
                } else {
                    $currency = 'free';
                }

                InventoryRepo::add($db, $userId, $itemId, $items, $cost / $items, $currency);

                $db->exec(
                    "INSERT INTO transaction_logs (user_id, item_id, item_ingame_id, quantity, action_type, currency_used, price_paid)
                     VALUES (?, ?, ?, ?, 'purchase', ?, ?)",
                    [$userId, $itemId, (string) $item['itemid'], $items, $currency, $cost]
                );

                return ['items' => $items, 'cost' => $cost, 'currency' => $currency, 'balance' => $balance];
            });
        } catch (BalanceException $e) {
            throw new ShopException($e->getMessage() === 'not_enough_funds' ? 'no_funds' : 'balance_integrity');
        }
    }

    /** Days of premium one item gives (itemid «premium:<days>»), or 0. */
    public static function premiumDays(array $item): int
    {
        return preg_match('/^premium:(\d{1,4})$/', (string) ($item['itemid'] ?? ''), $m) ? (int) $m[1] : 0;
    }

    /**
     * Uses $qty premium items from a stack: premium for days × qty, added to a running premium. @return int days added
     */
    public static function activatePremium(array $user, int $slotId, int $qty): int
    {
        $userId = (int) $user['id'];
        return Db::get()->transaction(static function (Db $db) use ($userId, $slotId, $qty): int {
            $slot = InventoryRepo::slot($userId, $slotId, true);
            $days = $slot ? self::premiumDays($slot) : 0;
            if ($slot === null || $days < 1) {
                throw new ShopException('not_found');
            }
            if ($qty < 1 || $qty > (int) $slot['quantity']) {
                throw new ShopException('bad_quantity', ['max' => (int) $slot['quantity']]);
            }
            $total = $days * $qty;
            InventoryRepo::take($db, (int) $slot['slot_id'], $qty, (int) $slot['quantity']);
            $db->exec('UPDATE user SET premium = 1, premium_until = GREATEST(COALESCE(premium_until, NOW()), NOW()) + INTERVAL ? DAY WHERE id = ?', [$total, $userId]);
            return $total;
        });
    }

    /**
     * Sells items back for what was paid (average buy price of the stack), like the old site.
     * Items that were free or won in cases (buy_price 0) cannot be sold.
     * @return array{qty: int, refund: int, currency: string, balance: int}
     */
    public static function sell(array $user, int $slotId, int $qty): array
    {
        $userId = (int) $user['id'];
        try {
            return Db::get()->transaction(static function (Db $db) use ($userId, $slotId, $qty): array {
                $slot = InventoryRepo::slot($userId, $slotId, true);
                if ($slot === null) {
                    throw new ShopException('not_found');
                }
                if ($qty < 1 || $qty > (int) $slot['quantity']) {
                    throw new ShopException('bad_quantity', ['max' => (int) $slot['quantity']]);
                }
                if ((int) $slot['can_sell'] === 0) {
                    throw new ShopException('not_sellable');
                }
                $price = (float) $slot['buy_price'];
                $currency = (string) $slot['currency_type'];
                // Free items have exactly 0 (or the 'free' currency). A big pack of a cheap item has a tiny but real price
                // (1 G-Coin for 1 000 000 items = 0.000001 each): it can be sold in amounts worth at least 1 coin.
                if ($price < 1e-12 || !in_array($currency, BalanceRepo::CURRENCIES, true)) {
                    throw new ShopException('free_item');
                }
                $refund = (int) floor($price * $qty);
                if ($refund < 1) {
                    throw new ShopException('too_cheap', ['min' => (int) ceil(1 / $price)]);
                }

                InventoryRepo::take($db, (int) $slot['slot_id'], $qty, (int) $slot['quantity']);
                $balance = BalanceRepo::change($db, $userId, $currency, $refund);
                $db->exec(
                    "INSERT INTO transaction_logs (user_id, item_id, item_ingame_id, quantity, action_type, currency_used, price_paid)
                     VALUES (?, ?, ?, ?, 'sell', ?, ?)",
                    [$userId, (int) $slot['id'], (string) $slot['itemid'], $qty, $currency, $refund]
                );
                return ['qty' => $qty, 'refund' => $refund, 'currency' => $currency, 'balance' => $balance];
            });
        } catch (BalanceException $e) {
            throw new ShopException('balance_integrity');
        }
    }
}
