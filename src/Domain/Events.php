<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Repo\BalanceRepo;
use Sam\Repo\ShopRepo;

/**
 * Scheduled events (Admin → Події): from starts_at to ends_at (site time zone) an enabled event
 *  - xp: multiplies every battle pass XP gain (check-in, cases, purchases, quests);
 *  - discount: a shop discount for some categories (or all), only on items that allow the VIP discount; like the VIP
 *    and the item's own discount it is never added to them: the largest one counts, capped as before (ShopRepo);
 *  - case: a limited case in the cabinet, N opens per account, optional G-Coins price, prizes by weight given like the
 *    VIP rewards (G-Coins, premium days, items to the unsellable free stack).
 * Overlapping events of one type: the largest multiplier / discount counts. A banner with a countdown shows on every
 * page. Tables: sql_events.sql.
 */
final class Events
{
    public const TYPES = ['xp', 'discount', 'case'];
    public const MAX_PRIZES = 8;
    public const MAX_XP = 10.0;
    /** Upcoming events show in the banner this long before they start. */
    private const SOON = 86400;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('site_events', 'site_event_opens')"
        ) == 2;
    }

    /** @var list<array>|null enabled events not finished yet, for this request */
    private static ?array $current = null;

    /** Enabled events running now (and with $soon those starting within a day), each with params decoded, start / end as timestamps. */
    public static function active(bool $soon = false): array
    {
        if (self::$current === null) {
            self::$current = [];
            if (self::ready()) {
                foreach (Db::get()->all('SELECT * FROM site_events WHERE enabled = 1 AND ends_at > ? ORDER BY starts_at, id', [date('Y-m-d H:i:s')]) as $e) {
                    self::$current[] = self::decode($e);
                }
            }
        }
        $now = time();
        return array_values(array_filter(self::$current, static fn ($e) => $e['start'] <= $now ? $e['end'] > $now : $soon && $e['start'] - $now <= self::SOON));
    }

    /** Battle pass XP after the running XP events (the largest multiplier). */
    public static function xp(int $xp): int
    {
        $mult = 1.0;
        foreach (self::active() as $e) {
            if ($e['type'] === 'xp') {
                $mult = max($mult, (float) $e['params']['mult']);
            }
        }
        return $xp > 0 ? (int) round($xp * $mult) : $xp;
    }

    /** The running event discount (%) for a shop item: 0 when none applies or the item does not allow discounts. */
    public static function discount(array $item): int
    {
        if ((int) ($item['vip_discount'] ?? 1) !== 1) {
            return 0;
        }
        $best = 0;
        foreach (self::active() as $e) {
            if ($e['type'] === 'discount' && ($e['params']['categories'] === [] || in_array((string) ($item['category'] ?? ''), $e['params']['categories'], true))) {
                $best = max($best, (int) $e['params']['percent']);
            }
        }
        return $best;
    }

    /** The running limited case (the one that ends first), or null. */
    public static function activeCase(): ?array
    {
        foreach (self::active() as $e) {
            if ($e['type'] === 'case') {
                return $e;
            }
        }
        return null;
    }

    /** How many times the account may still open the event's case. */
    public static function opensLeft(array $event, int $userId): int
    {
        $used = (int) Db::get()->value('SELECT COUNT(*) FROM site_event_opens WHERE event_id = ? AND user_id = ?', [(int) $event['id'], $userId]);
        return max(0, (int) $event['params']['limit'] - $used);
    }

    /**
     * Opens the running limited case once, inside the caller's transaction (CaseOpener). The user row is locked, so
     * parallel requests cannot pass the per-account limit. Throws CaseException / BalanceException.
     * @return array{type: string, kind: string, prize: array, item?: array, amount?: int, currency?: string, balance?: int, remaining: int}
     */
    public static function openCase(Db $db, array $user): array
    {
        $event = self::activeCase();
        if ($event === null) {
            throw new CaseException('event_over');
        }
        $userId = (int) $user['id'];
        $db->value('SELECT id FROM user WHERE id = ? FOR UPDATE', [$userId]);
        $left = self::opensLeft($event, $userId);
        if ($left < 1) {
            throw new CaseException('none_left');
        }
        $price = (int) $event['params']['price'];
        $balance = $price > 0 ? BalanceRepo::change($db, $userId, 'goldcoins', -$price) : null;
        $prize = self::roll($event['params']['prizes']);
        VipRewards::grant($db, $userId, [$prize]);
        $currency = $balance === null ? null : 'goldcoins';
        $prizeCurrency = BattlePass::rewardCurrency((string) $prize['type'], $userId);
        if ($prizeCurrency !== null) { // G-Coins or B-Coins won: show that wallet's new balance
            $currency = $prizeCurrency;
            $balance = (int) $db->value('SELECT balance FROM user_balances WHERE user_id = ? AND currency_type = ?', [$userId, $prizeCurrency]);
        }
        if ($prize['type'] === 'item') {
            $item = $db->one('SELECT id, itemid, name_key, description_key, icon, rarity FROM shop_items WHERE id = ?', [(int) $prize['item']]);
            $db->exec(
                "INSERT INTO transaction_logs (user_id, item_id, item_ingame_id, quantity, action_type, currency_used, price_paid)
                 VALUES (?, ?, ?, ?, 'case_open', 'free', 0)",
                [$userId, (int) $prize['item'], (string) ($item['itemid'] ?? ''), (int) $prize['amount']]
            );
        }
        $db->exec('INSERT INTO site_event_opens (event_id, user_id, prize, paid) VALUES (?, ?, ?, ?)', [(int) $event['id'], $userId, json_encode($prize), $price]);
        return ['type' => 'event', 'kind' => 'reward', 'prize' => $prize, 'item' => $item ?? null, 'balance' => $balance, 'currency' => $currency, 'remaining' => $left - 1];
    }

    /** @param list<array> $prizes each with a weight */
    private static function roll(array $prizes): array
    {
        $roll = random_int(1, max(1, array_sum(array_column($prizes, 'weight'))));
        foreach ($prizes as $p) {
            $roll -= (int) $p['weight'];
            if ($roll <= 0) {
                return $p;
            }
        }
        return $prizes[array_key_last($prizes)];
    }

    /** The event's title in the page language (Ukrainian when that one is empty). */
    public static function title(array $e): string
    {
        $t = trim((string) ($e['title_' . Lang::locale()] ?? ''));
        return $t !== '' ? $t : (string) $e['title_uk'];
    }

    /** The prize chances of a case, in % (for the cabinet card and the admin list). @return list<array{prize: array, chance: float}> */
    public static function chances(array $event): array
    {
        $total = max(1, array_sum(array_column($event['params']['prizes'], 'weight')));
        return array_map(static fn ($p) => ['prize' => $p, 'chance' => round($p['weight'] * 100 / $total, 1)], $event['params']['prizes']);
    }

    // ---- admin ----

    /** @return list<array> every event, newest start first, with how many times a case was opened */
    public static function all(): array
    {
        if (!self::ready()) {
            return [];
        }
        $opens = array_column(Db::get()->all('SELECT event_id, COUNT(*) AS n, COUNT(DISTINCT user_id) AS users, SUM(paid) AS paid FROM site_event_opens GROUP BY event_id'), null, 'event_id');
        return array_map(static fn ($e) => self::decode($e) + ['opens' => $opens[$e['id']] ?? ['n' => 0, 'users' => 0, 'paid' => 0]],
            Db::get()->all('SELECT * FROM site_events ORDER BY starts_at DESC, id DESC LIMIT 200'));
    }

    public static function find(int $id): ?array
    {
        $e = self::ready() ? Db::get()->one('SELECT * FROM site_events WHERE id = ?', [$id]) : null;
        return $e === null ? null : self::decode($e);
    }

    /**
     * Creates ($id 0) or updates an event from the admin form. A case that was already opened keeps its type.
     * @return array{0: int, 1: list<string>} the id and the bad fields (nothing saved when there are any)
     */
    public static function save(array $in, int $id): array
    {
        $bad = [];
        $type = (string) ($in['type'] ?? '');
        $old = $id > 0 ? self::find($id) : null;
        if ($id > 0 && $old === null) {
            return [0, [t('event.not_found')]];
        }
        if (!in_array($type, self::TYPES, true)) {
            $bad[] = t('event.type');
        }
        if ($old !== null && $old['type'] === 'case' && $type !== 'case' && (int) Db::get()->value('SELECT COUNT(*) FROM site_event_opens WHERE event_id = ?', [$id]) > 0) {
            $bad[] = t('event.type') . ': ' . t('event.err_type_opened');
        }
        $titles = [];
        foreach (['uk', 'en', 'ru'] as $l) {
            $titles[$l] = mb_substr(trim((string) ($in['title_' . $l] ?? '')), 0, 100);
        }
        if ($titles['uk'] === '') {
            $bad[] = t('event.title_field');
        }
        $start = self::parseTime((string) ($in['starts_at'] ?? ''));
        $end = self::parseTime((string) ($in['ends_at'] ?? ''));
        if ($start === null || $end === null || $end <= $start) {
            $bad[] = t('event.period');
        }
        $params = [];
        if ($type === 'xp') {
            $mult = (float) str_replace(',', '.', (string) ($in['mult'] ?? ''));
            if ($mult <= 1 || $mult > self::MAX_XP) {
                $bad[] = t('event.mult');
            }
            $params = ['mult' => round($mult, 2)];
        } elseif ($type === 'discount') {
            $percent = (int) ($in['percent'] ?? 0);
            if ($percent < 1 || $percent > ShopRepo::MAX_DISCOUNT) {
                $bad[] = t('event.percent', ['max' => ShopRepo::MAX_DISCOUNT]);
            }
            $params = ['percent' => $percent, 'categories' => array_values(array_intersect(\Sam\Repo\ShopCategories::keys(), array_map('strval', (array) ($in['categories'] ?? []))))];
        } elseif ($type === 'case') {
            $prizes = [];
            foreach (array_slice(array_values(array_filter((array) ($in['prizes'] ?? []), 'is_array')), 0, self::MAX_PRIZES) as $i => $p) {
                $label = t('event.prize_n', ['n' => $i + 1]);
                $prize = BattlePass::reward($p, $bad, $label, 1);
                if ($prize === null) {
                    continue;
                }
                $weight = (int) ($p['weight'] ?? 0);
                if ($weight < 1 || $weight > 1_000_000) {
                    $bad[] = $label . ': ' . t('event.weight');
                }
                $prizes[] = $prize + ['weight' => $weight];
            }
            if ($prizes === []) {
                $bad[] = t('event.prizes');
            }
            $limit = (int) ($in['limit'] ?? 0);
            $price = (int) ($in['price'] ?? 0);
            if ($limit < 1 || $limit > 100) {
                $bad[] = t('event.limit');
            }
            if ($price < 0 || $price > 1_000_000) {
                $bad[] = t('event.price');
            }
            $params = ['prizes' => $prizes, 'limit' => $limit, 'price' => $price];
        }
        if ($bad) {
            return [$id, $bad];
        }
        $row = [$type, $titles['uk'], $titles['en'], $titles['ru'], date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $end), json_encode($params), empty($in['enabled']) ? 0 : 1];
        $db = Db::get();
        if ($id > 0) {
            $db->exec('UPDATE site_events SET type = ?, title_uk = ?, title_en = ?, title_ru = ?, starts_at = ?, ends_at = ?, params = ?, enabled = ? WHERE id = ?', [...$row, $id]);
        } else {
            $db->exec('INSERT INTO site_events (type, title_uk, title_en, title_ru, starts_at, ends_at, params, enabled) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', $row);
            $id = $db->lastId();
        }
        self::$current = null;
        return [$id, []];
    }

    /** Deletes an event; a case that was opened is only switched off (its opens stay in the history). @return bool deleted */
    public static function delete(int $id): bool
    {
        $db = Db::get();
        if ((int) $db->value('SELECT COUNT(*) FROM site_event_opens WHERE event_id = ?', [$id]) > 0) {
            $db->exec('UPDATE site_events SET enabled = 0 WHERE id = ?', [$id]);
            self::$current = null;
            return false;
        }
        $db->exec('DELETE FROM site_events WHERE id = ?', [$id]);
        self::$current = null;
        return true;
    }

    /** "2026-10-31T18:00" (site time zone, from datetime-local) → timestamp. */
    private static function parseTime(string $v): ?int
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', trim($v), app_tz());
        return $d === false ? null : $d->getTimestamp();
    }

    private static function decode(array $e): array
    {
        $p = json_decode((string) $e['params'], true);
        $p = is_array($p) ? $p : [];
        $p += ['mult' => 1, 'percent' => 0, 'categories' => [], 'prizes' => [], 'limit' => 0, 'price' => 0];
        $e['params'] = $p;
        $e['start'] = (int) strtotime((string) $e['starts_at']);
        $e['end'] = (int) strtotime((string) $e['ends_at']);
        return $e;
    }
}
