<?php
declare(strict_types=1);

namespace Sam\Domain;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Repo\CharacterRepo;
use Sam\Repo\InventoryRepo;

/**
 * Guild treasury (cabinet → Guild bonuses): members put items from their site inventory into their guild's pool, and the
 * guild's weaker members take them into their own site inventory. Guild = server + league id of the latest game export
 * (Guilds), like the guild bonuses.
 *
 * Who may take: an account with a character in the guild whose power is below threshold % of the guild's average power,
 * in the guild for at least min_days, at most daily_takes takes a day (site time zone), never its own lots. Donors may withdraw what
 * is left of their own lots. Settings in storage/data/guild_treasury.json (Admin → Guild bonuses).
 *
 * No coins can move through it: a taken item lands in a 'free' stack bound to the character it was taken for (sent only
 * to that character, not sold, not given back to a pool: InventoryRepo::charStack), and
 * free items themselves are not accepted unless allow_free is on. A withdrawal puts the items back at the price and
 * currency they were donated with. Lots and stacks are locked (FOR UPDATE) for every change, the account row for a take
 * (daily limit), so parallel clicks never take more than there is. Tables: sql_guild_treasury.sql.
 *
 * Winding down (purchases and rewards now go straight to characters, so the site inventory no longer feeds the pools):
 * Admin → Бонуси гільдій → «Згорнути скарбницю» sets closing_at. From then nothing new can be put in; members still take
 * and donors still withdraw until that date; after it takes stop, and «Повернути все донорам» (returnAll) puts every
 * leftover back into its donor's inventory at the price and currency it was donated with and switches the treasury off.
 */
final class GuildTreasury
{
    private const MAX_QTY = 1_000_000_000;

    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'guild_treasury_log'"
        ) !== null;
    }

    /** @var array<string, mixed>|null */
    private static ?array $settings = null;

    /** @return array{on: bool, threshold: int, min_days: int, daily_takes: int, take_max: int, allow_free: bool, closing_at: int} */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            self::$settings = [
                'on' => (bool) ($s['on'] ?? true),
                'threshold' => max(1, min(1000, (int) ($s['threshold'] ?? 100))),
                'min_days' => max(0, (int) ($s['min_days'] ?? 3)),
                'daily_takes' => max(0, (int) ($s['daily_takes'] ?? 3)),
                'take_max' => max(0, (int) ($s['take_max'] ?? 0)),
                'allow_free' => (bool) ($s['allow_free'] ?? false),
                'closing_at' => max(0, (int) ($s['closing_at'] ?? 0)),
            ];
        }
        return self::$settings;
    }

    /** Winding down: nothing new goes in (closing_at set). */
    public static function closing(): bool
    {
        return self::settings()['closing_at'] > 0;
    }

    /** The closing date has come: no takes either, the leftovers wait for «Повернути все донорам». */
    public static function closed(): bool
    {
        return self::closing() && time() >= self::settings()['closing_at'];
    }

    /** Admin form → guild_treasury.json. @return list<string> bad fields (nothing saved then) */
    public static function save(array $in): array
    {
        $bad = [];
        $num = static function (string $k, int $min, int $max) use ($in, &$bad): int {
            $v = (int) ($in[$k] ?? 0);
            if ((string) ($in[$k] ?? '') === '' || $v < $min || $v > $max) {
                $bad[] = t('treasury.' . $k);
            }
            return $v;
        };
        $data = [
            'on' => !empty($in['on']),
            'threshold' => $num('threshold', 1, 1000),
            'min_days' => $num('min_days', 0, 365),
            'daily_takes' => $num('daily_takes', 0, 100),
            'take_max' => $num('take_max', 0, self::MAX_QTY),
            'allow_free' => !empty($in['allow_free']),
            'closing_at' => 0,
        ];
        // «Згорнути скарбницю»: the closing date (end of that day, site time); empty = the one set before, else in 14 days.
        if (!empty($in['closing'])) {
            $date = trim((string) ($in['closing_date'] ?? ''));
            if ($date !== '') {
                $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, app_tz());
                if ($day === false || $day < new DateTimeImmutable('today', app_tz())) {
                    $bad[] = t('treasury.closing_date');
                } else {
                    $data['closing_at'] = $day->setTime(23, 59, 59)->getTimestamp();
                }
            } else {
                $data['closing_at'] = self::settings()['closing_at'] ?: (new DateTimeImmutable('today', app_tz()))->modify('+14 days')->setTime(23, 59, 59)->getTimestamp();
            }
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($data, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return [];
    }

    public static function enabled(): bool
    {
        return self::ready() && self::settings()['on'];
    }

    /**
     * The guilds of the account's characters with their pools, as the cabinet shows them.
     * @return list<array{key: string, server: int, guild: array, avg: int, chars: list<array>, taker: ?array, why: ?array,
     *   lots: list<array>, log: list<array>, takes_left: int}>
     *   chars: the account's characters in the guild (power, days); taker: the one that takes (the weakest that may), or
     *   why nobody may: ['power' => avg limit] / ['days' => n] / ['limit' => n]
     */
    public static function overview(array $user): array
    {
        $userId = (int) $user['id'];
        $guilds = [];
        foreach (CharacterRepo::forAccount((string) $user['userId']) as $c) {
            $server = (int) $c['ServerClusterId'];
            $m = Guilds::membership($server, (string) $c['CharacterId']);
            if ($m === null) {
                continue;
            }
            $key = $server . ':' . $m['guild']['id'];
            $guilds[$key] ??= ['key' => $key, 'server' => $server, 'guild' => $m['guild'], 'avg' => self::averagePower($server, (string) $m['guild']['id']), 'chars' => []];
            $guilds[$key]['chars'][] = $c + ['member' => $m['member']];
        }
        $left = self::takesLeft($userId);
        foreach ($guilds as &$g) {
            [$g['taker'], $g['why']] = self::taker($g['chars'], $g['avg'], $left);
            $g['takers'] = $g['taker'] !== null ? self::eligible($g['chars'], $g['avg']) : [];
            $g['lots'] = self::lots($g['server'], (string) $g['guild']['id']);
            $g['log'] = self::recent($g['server'], (string) $g['guild']['id']);
            $g['takes_left'] = $left;
        }
        unset($g);
        return array_values($guilds);
    }

    /** Lots of a guild, oldest first, with item name and icon. @return list<array> */
    public static function lots(int $server, string $leagueId): array
    {
        if (!self::ready()) {
            return [];
        }
        $rows = Db::get()->all(
            'SELECT t.id, t.item_id, t.quantity, t.donor_user_id, t.donor_name, t.created_at, si.name_key, si.icon, si.rarity
               FROM guild_treasury t JOIN shop_items si ON si.id = t.item_id
              WHERE t.server_id = ? AND t.league_id = ? AND t.quantity > 0 ORDER BY t.id',
            [$server, $leagueId]
        );
        foreach ($rows as &$r) {
            $r['name'] = Lang::item((string) $r['name_key']);
        }
        return $rows;
    }

    /** The guild's latest donations / takes / withdrawals. @return list<array> */
    public static function recent(int $server, string $leagueId, int $limit = 15): array
    {
        if (!self::ready()) {
            return [];
        }
        $rows = Db::get()->all(
            'SELECT l.action, l.character_name, l.quantity, l.created_at, si.name_key
               FROM guild_treasury_log l JOIN shop_items si ON si.id = l.item_id
              WHERE l.server_id = ? AND l.league_id = ? ORDER BY l.id DESC LIMIT ' . max(1, $limit),
            [$server, $leagueId]
        );
        foreach ($rows as &$r) {
            $r['name'] = Lang::item((string) $r['name_key']);
        }
        return $rows;
    }

    /** Inventory stacks the account may put into a pool (sendable items; free ones only with allow_free). @return list<array> */
    public static function donatable(int $userId): array
    {
        $free = self::settings()['allow_free'];
        return array_values(array_filter(InventoryRepo::forUser($userId), static fn ($s) => self::slotProblem($s, $free) === null));
    }

    /**
     * Puts $qty of an inventory stack into the pool of the guild of one of the account's characters ("<server>:<id>").
     * Throws GuildTreasuryException: off, character, guild, slot, qty, free, item.
     * @return array{qty: int, name: string, guild: string}
     */
    public static function donate(array $user, string $character, int $slotId, int $qty): array
    {
        if (!self::enabled()) {
            throw new GuildTreasuryException('off');
        }
        if (self::closing()) {
            throw new GuildTreasuryException('closing');
        }
        [$char, $m] = self::memberChar($user, $character);
        if ($qty < 1 || $qty > self::MAX_QTY) {
            throw new GuildTreasuryException('qty');
        }
        $userId = (int) $user['id'];
        $server = (int) $char['ServerClusterId'];
        $league = (string) $m['guild']['id'];
        $name = (string) ($m['member']['n'] ?? '') !== '' ? (string) $m['member']['n'] : char_name($char);
        $free = self::settings()['allow_free'];
        $item = Db::get()->transaction(static function (Db $db) use ($userId, $slotId, $qty, $server, $league, $char, $name, $free): array {
            $slot = InventoryRepo::slot($userId, $slotId, true);
            if ($slot === null || (int) $slot['quantity'] < 1) {
                throw new GuildTreasuryException('slot');
            }
            if ($qty > (int) $slot['quantity']) {
                throw new GuildTreasuryException('qty');
            }
            $problem = self::slotProblem($slot, $free);
            if ($problem !== null) {
                throw new GuildTreasuryException($problem);
            }
            InventoryRepo::take($db, (int) $slot['slot_id'], $qty, (int) $slot['quantity']);
            $db->exec(
                'INSERT INTO guild_treasury (server_id, league_id, item_id, quantity, unit_price, currency, donor_user_id, donor_character_id, donor_name)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$server, $league, (int) $slot['id'], $qty, (string) $slot['buy_price'], (string) $slot['currency_type'], $userId, (string) $char['CharacterId'], mb_substr($name, 0, 64)]
            );
            self::log($db, (int) $db->lastId(), $server, $league, 'donate', $userId, $char, $name, $userId, (int) $slot['id'], $qty);
            return $slot;
        });
        return ['qty' => $qty, 'name' => (string) $item['name'], 'guild' => (string) $m['guild']['name']];
    }

    /**
     * Takes $qty from a lot of the guild of one of the account's characters into the account's site inventory ('free'
     * stack). Throws GuildTreasuryException: off, gone, guild, own, power, days, limit, qty.
     * @return array{qty: int, name: string, left: int}
     */
    public static function take(array $user, int $lotId, int $qty, string $for = ''): array
    {
        if (!self::enabled()) {
            throw new GuildTreasuryException('off');
        }
        if (self::closed()) {
            throw new GuildTreasuryException('closed');
        }
        $userId = (int) $user['id'];
        $lot = Db::get()->one('SELECT * FROM guild_treasury WHERE id = ? AND quantity > 0', [$lotId]);
        if ($lot === null) {
            throw new GuildTreasuryException('gone');
        }
        if ((int) $lot['donor_user_id'] === $userId) {
            throw new GuildTreasuryException('own');
        }
        $server = (int) $lot['server_id'];
        $league = (string) $lot['league_id'];
        $chars = [];
        foreach (CharacterRepo::forAccount((string) $user['userId']) as $c) {
            $m = (int) $c['ServerClusterId'] === $server ? Guilds::membership($server, (string) $c['CharacterId']) : null;
            if ($m !== null && (string) $m['guild']['id'] === $league) {
                $chars[] = $c + ['member' => $m['member']];
            }
        }
        if ($chars === []) {
            throw new GuildTreasuryException('guild');
        }
        $max = self::settings()['take_max'];
        if ($qty < 1 || ($max > 0 && $qty > $max)) {
            throw new GuildTreasuryException('qty');
        }
        $avg = self::averagePower($server, $league);
        $res = Db::get()->transaction(static function (Db $db) use ($userId, $lotId, $qty, $chars, $avg, $server, $league, $for): array {
            // The account row serialises this account's takes: the daily count below cannot be passed by parallel requests.
            $db->one('SELECT id FROM user WHERE id = ? FOR UPDATE', [$userId]);
            [$taker, $why] = self::taker($chars, $avg, self::takesLeft($userId));
            if ($taker === null) {
                throw new GuildTreasuryException((string) array_key_first($why ?? ['guild' => 1]));
            }
            // The character the items are for: one that qualifies itself (the weakest by default).
            if ($for !== '') {
                $pick = array_values(array_filter(self::eligible($chars, $avg), static fn ($c) => (string) $c['CharacterId'] === $for));
                $taker = $pick[0] ?? throw new GuildTreasuryException('character');
            }
            $stack = InventoryRepo::charStack($server, (string) $taker['CharacterId']) ?? throw new GuildTreasuryException('character');
            $lot = $db->one('SELECT * FROM guild_treasury WHERE id = ? FOR UPDATE', [$lotId]);
            if ($lot === null || (int) $lot['quantity'] < 1) {
                throw new GuildTreasuryException('gone');
            }
            if ($qty > (int) $lot['quantity']) {
                throw new GuildTreasuryException('qty');
            }
            $db->exec('UPDATE guild_treasury SET quantity = quantity - ? WHERE id = ?', [$qty, $lotId]);
            InventoryRepo::add($db, $userId, (int) $lot['item_id'], $qty, 0.0, $stack);
            $name = (string) ($taker['member']['n'] ?? '') !== '' ? (string) $taker['member']['n'] : char_name($taker);
            self::log($db, $lotId, $server, $league, 'take', $userId, $taker, $name, (int) $lot['donor_user_id'], (int) $lot['item_id'], $qty);
            return ['lot' => $lot, 'name' => $name];
        });
        $item = Lang::item((string) Db::get()->value('SELECT name_key FROM shop_items WHERE id = ?', [(int) $res['lot']['item_id']]));
        Notifications::notify((int) $res['lot']['donor_user_id'], 'info', 'treasury.notify_taken',
            ['name' => $res['name'], 'n' => $qty, 'item' => $item], '/cabinet/guild-rewards#treasury');
        return ['qty' => $qty, 'name' => $item, 'left' => (int) $res['lot']['quantity'] - $qty];
    }

    /**
     * Puts what is left of one of the account's own lots back into its inventory, at the price it was donated with.
     * Works after leaving the guild too. Throws GuildTreasuryException: gone, own.
     * @return array{qty: int, name: string}
     */
    public static function withdraw(array $user, int $lotId): array
    {
        if (!self::ready()) {
            throw new GuildTreasuryException('off');
        }
        $userId = (int) $user['id'];
        $lot = Db::get()->transaction(static function (Db $db) use ($userId, $lotId): array {
            $lot = $db->one('SELECT * FROM guild_treasury WHERE id = ? FOR UPDATE', [$lotId]);
            if ($lot === null || (int) $lot['quantity'] < 1) {
                throw new GuildTreasuryException('gone');
            }
            if ((int) $lot['donor_user_id'] !== $userId) {
                throw new GuildTreasuryException('not_own');
            }
            $qty = (int) $lot['quantity'];
            $db->exec('UPDATE guild_treasury SET quantity = 0 WHERE id = ?', [$lotId]);
            InventoryRepo::add($db, $userId, (int) $lot['item_id'], $qty, (float) $lot['unit_price'], (string) $lot['currency']);
            self::log($db, $lotId, (int) $lot['server_id'], (string) $lot['league_id'], 'withdraw', $userId,
                ['CharacterId' => (string) $lot['donor_character_id']], (string) $lot['donor_name'], $userId, (int) $lot['item_id'], $qty);
            return $lot;
        });
        $item = Lang::item((string) Db::get()->value('SELECT name_key FROM shop_items WHERE id = ?', [(int) $lot['item_id']]));
        return ['qty' => (int) $lot['quantity'], 'name' => $item];
    }

    /**
     * «Повернути все донорам»: every lot with something left goes back to its donor's inventory (at the price and currency
     * it was donated with, like a withdrawal; logged as one), the donor is told, and the treasury is switched off.
     * @return array{lots: int, items: int, donors: int}
     */
    public static function returnAll(): array
    {
        if (!self::ready()) {
            throw new GuildTreasuryException('off');
        }
        $ids = array_map('intval', array_column(Db::get()->all('SELECT id FROM guild_treasury WHERE quantity > 0 ORDER BY id'), 'id'));
        $lots = 0;
        $items = 0;
        $donors = [];
        foreach ($ids as $lotId) {
            $lot = Db::get()->transaction(static function (Db $db) use ($lotId): ?array {
                $lot = $db->one('SELECT * FROM guild_treasury WHERE id = ? FOR UPDATE', [$lotId]);
                if ($lot === null || (int) $lot['quantity'] < 1) {
                    return null; // taken or withdrawn meanwhile
                }
                $donor = (int) $lot['donor_user_id'];
                $db->exec('UPDATE guild_treasury SET quantity = 0 WHERE id = ?', [$lotId]);
                InventoryRepo::add($db, $donor, (int) $lot['item_id'], (int) $lot['quantity'], (float) $lot['unit_price'], (string) $lot['currency']);
                self::log($db, $lotId, (int) $lot['server_id'], (string) $lot['league_id'], 'withdraw', $donor,
                    ['CharacterId' => (string) $lot['donor_character_id']], (string) $lot['donor_name'], $donor, (int) $lot['item_id'], (int) $lot['quantity']);
                return $lot;
            });
            if ($lot !== null) {
                $lots++;
                $items += (int) $lot['quantity'];
                $donors[(int) $lot['donor_user_id']] = ($donors[(int) $lot['donor_user_id']] ?? 0) + (int) $lot['quantity'];
            }
        }
        foreach ($donors as $uid => $n) {
            Notifications::notify($uid, 'gift', 'treasury.notify_returned', ['n' => $n], '/inventory');
        }
        $s = self::settings();
        $s['on'] = false;
        if (@file_put_contents(self::file(), json_encode($s, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
        return ['lots' => $lots, 'items' => $items, 'donors' => count($donors)];
    }

    /** Lots still in the pools (the admin's «Повернути все донорам»). @return array{lots: int, items: int} */
    public static function leftovers(): array
    {
        if (!self::ready()) {
            return ['lots' => 0, 'items' => 0];
        }
        $r = Db::get()->one('SELECT COUNT(*) AS lots, COALESCE(SUM(quantity), 0) AS items FROM guild_treasury WHERE quantity > 0');
        return ['lots' => (int) ($r['lots'] ?? 0), 'items' => (int) ($r['items'] ?? 0)];
    }

    /** Average power of a guild's members (latest export), 0 when unknown. */
    public static function averagePower(int $server, string $leagueId): int
    {
        $g = Guilds::find($server, $leagueId);
        $f = array_map(static fn ($m) => (int) ($m['f'] ?? 0), (array) ($g['members'] ?? []));
        return $f ? (int) round(array_sum($f) / count($f)) : 0;
    }

    /**
     * Treasury rows of an account for Admin → user → item operations (donated, taken, withdrawn), shaped like
     * UserAdmin::itemLog rows (action_type 'treasury'). @return list<array>
     */
    public static function adminRows(int $userId): array
    {
        if (!self::ready()) {
            return [];
        }
        $rows = Db::get()->all(
            'SELECT l.id, l.action, l.server_id, l.league_id, l.character_id, l.character_name, l.donor_user_id, l.item_id, l.quantity, l.created_at,
                    si.itemid, d.username AS donor
               FROM guild_treasury_log l LEFT JOIN shop_items si ON si.id = l.item_id LEFT JOIN user d ON d.id = l.donor_user_id
              WHERE l.user_id = ? ORDER BY l.id DESC',
            [$userId]
        );
        return array_map(static fn ($r) => [
            'id' => 0, 'item_id' => (int) $r['item_id'], 'item_ingame_id' => (string) ($r['itemid'] ?? ''), 'quantity' => (int) $r['quantity'],
            'action_type' => 'treasury', 'source' => (string) $r['action'], 'currency_used' => '', 'price_paid' => null,
            'character_id' => (string) $r['character_id'], 'cluster' => (int) $r['server_id'], 'transaction_date' => (string) $r['created_at'], 'archived' => 0,
            'server_response' => trim(t('treasury.guild_n', ['id' => $r['league_id']]) . ' · ' . $r['character_name']
                . ($r['action'] === 'take' ? ' · ' . t('treasury.from_donor', ['name' => (string) $r['donor']]) : '')),
        ], $rows);
    }

    // ---- rules ----

    /**
     * The character of the account that takes in a guild (the weakest that qualifies) or why none may.
     * @param list<array> $chars the account's characters in the guild, with 'member'
     * @return array{0: ?array, 1: ?array}
     */
    private static function taker(array $chars, int $avg, int $takesLeft): array
    {
        $s = self::settings();
        usort($chars, static fn ($a, $b) => (int) $a['member']['f'] <=> (int) $b['member']['f']);
        $why = null;
        foreach ($chars as $c) {
            $limit = (int) floor($avg * $s['threshold'] / 100);
            if ($avg <= 0 || (int) $c['member']['f'] >= $limit) {
                $why ??= ['power' => $limit];
                continue;
            }
            $since = (int) ($c['member']['j'] ?? 0);
            $need = $since + $s['min_days'] * 86400;
            if ($s['min_days'] > 0 && ($since === 0 || $need > time())) {
                $why = ['days' => $since === 0 ? $s['min_days'] : (int) ceil(($need - time()) / 86400)];
                continue;
            }
            if ($takesLeft < 1) {
                return [null, ['limit' => $s['daily_takes']]];
            }
            return [$c, null];
        }
        return [null, $why];
    }

    /** The account's characters in a guild that may take (power and days; the daily limit is the account's). @return list<array> */
    private static function eligible(array $chars, int $avg): array
    {
        $s = self::settings();
        $limit = (int) floor($avg * $s['threshold'] / 100);
        $out = array_values(array_filter($chars, static function ($c) use ($s, $avg, $limit): bool {
            if ($avg <= 0 || (int) $c['member']['f'] >= $limit) {
                return false;
            }
            $since = (int) ($c['member']['j'] ?? 0);
            return $s['min_days'] <= 0 || ($since > 0 && $since + $s['min_days'] * 86400 <= time());
        }));
        usort($out, static fn ($a, $b) => (int) $a['member']['f'] <=> (int) $b['member']['f']);
        return $out;
    }

    /** Takes the account has left today (day (site time zone)). */
    private static function takesLeft(int $userId): int
    {
        $limit = self::settings()['daily_takes'];
        if (!self::ready()) {
            return 0;
        }
        $since = (new DateTimeImmutable('today', app_tz()))->setTimezone(new DateTimeZone(date_default_timezone_get()));
        $n = (int) Db::get()->value("SELECT COUNT(*) FROM guild_treasury_log WHERE user_id = ? AND action = 'take' AND created_at >= ?",
            [$userId, $since->format('Y-m-d H:i:s')]);
        return max(0, $limit - $n);
    }

    /** Why a stack cannot go into a pool, or null. */
    private static function slotProblem(array $slot, bool $allowFree): ?string
    {
        if ((int) $slot['can_be_sent_to_char'] !== 1 || $slot['category'] === 'test' || (string) $slot['itemid'] === \Sam\Repo\CaseRepo::MYSTERY_ITEM_ID) {
            return 'item';
        }
        if (\Sam\Repo\InventoryRepo::boundServer((string) $slot['currency_type']) !== null) {
            return 'item'; // a new server bonus stays with its owner
        }
        $free = (float) $slot['buy_price'] < 1e-12 || !\Sam\Repo\BalanceRepo::valid((string) $slot['currency_type']);
        return $free && !$allowFree ? 'free' : null;
    }

    /** One of the account's characters ("<server>:<id>") with its guild. @return array{0: array, 1: array} */
    private static function memberChar(array $user, string $character): array
    {
        $char = CharacterRepo::ownedBy((string) $user['userId'], $character);
        if ($char === null) {
            throw new GuildTreasuryException('character');
        }
        $m = Guilds::membership((int) $char['ServerClusterId'], (string) $char['CharacterId']);
        if ($m === null) {
            throw new GuildTreasuryException('guild');
        }
        return [$char, $m];
    }

    /**
     * Admin: possible use of the loophole closed on 16.11.2026 (until then a taken item went to the account's common
     * 'free' stack and could be sent to any character). For every take: sends of the same item from a 'free' stack, after
     * the take, to another character than the one it was taken for. The 'free' stack can also hold the same item from
     * rewards or gifts, so a row is a possibility, not proof; «suspect» = at most what was taken.
     * @return list<array{user_id: int, username: string, takes: list<array>, taken: int, suspect: int}>
     */
    public static function loopholeReport(int $limit = 300): array
    {
        if (!self::ready()) {
            return [];
        }
        $db = Db::get();
        $users = [];
        foreach ($db->all(
            "SELECT l.id, l.user_id, u.username, l.server_id, l.league_id, l.character_id, l.character_name, l.item_id, l.quantity, l.created_at, si.name_key
               FROM guild_treasury_log l LEFT JOIN user u ON u.id = l.user_id LEFT JOIN shop_items si ON si.id = l.item_id
              WHERE l.action = 'take' ORDER BY l.created_at DESC LIMIT " . max(1, min(5000, $limit * 10))
        ) as $t) {
            $sends = $db->all(
                "SELECT t.character_id, SUM(t.quantity) AS qty, MIN(t.transaction_date) AS first_at, MAX(c.CharacterName) AS name, MAX(c.ServerClusterId) AS cluster
                   FROM transaction_logs t LEFT JOIN characters c ON c.CharacterId = t.character_id
                  WHERE t.user_id = ? AND t.item_id = ? AND t.action_type = 'send_to_char' AND t.currency_used = 'free'
                    AND t.quantity > 0 AND t.transaction_date >= ? AND t.character_id <> ?
                  GROUP BY t.character_id",
                [(int) $t['user_id'], (int) $t['item_id'], (string) $t['created_at'], (string) $t['character_id']]
            );
            if ($sends === []) {
                continue;
            }
            $sent = array_sum(array_map(static fn ($s) => (int) $s['qty'], $sends));
            $uid = (int) $t['user_id'];
            $users[$uid] ??= ['user_id' => $uid, 'username' => (string) ($t['username'] ?? '#' . $uid), 'takes' => [], 'taken' => 0, 'suspect' => 0];
            $users[$uid]['takes'][] = $t + ['item' => \Sam\Core\Lang::item((string) ($t['name_key'] ?? '')), 'sends' => $sends, 'sent' => $sent];
            $users[$uid]['taken'] += (int) $t['quantity'];
            $users[$uid]['suspect'] += min((int) $t['quantity'], $sent);
        }
        usort($users, static fn ($a, $b) => $b['suspect'] <=> $a['suspect']);
        return array_slice(array_values($users), 0, $limit);
    }

    private static function log(Db $db, int $lotId, int $server, string $league, string $action, int $userId, array $char, string $name, int $donor, int $itemId, int $qty): void
    {
        $db->exec(
            'INSERT INTO guild_treasury_log (lot_id, server_id, league_id, action, user_id, character_id, character_name, donor_user_id, item_id, quantity)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$lotId, $server, $league, $action, $userId, (string) $char['CharacterId'], mb_substr($name, 0, 64), $donor, $itemId, $qty]
        );
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/guild_treasury.json';
    }
}
