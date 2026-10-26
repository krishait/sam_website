<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\Request;
use Sam\Game\Iweb;
use Sam\Security\RateLimiter;

/**
 * Promo codes live in sam_db.gift_code / gift_logs - the same tables the game client
 * redeems through game/samapi/Getcode.php, so a code works in both places and per-account
 * limits are shared (gift_logs.userid = the account's userId, like the game writes it).
 *
 * gift_code columns: card_num (code), title/content (mail), itemid/item_num, exp, gold,
 * ydiamond (cash), bdiamon (bound cash), vipexp, serverid (0 = any), roleid (0 = any character),
 * used_max (total uses), used_count, type (uses per account per server, 0 = unlimited),
 * time_expired (unix time, 0 = never).
 *
 * Fix over the in-game handler: the use is reserved inside a locked transaction BEFORE the
 * mail is sent and released if sending fails, so parallel requests cannot exceed the limits.
 */
final class Promo
{
    public static function db(): Db
    {
        return Db::get('db_sam');
    }

    public static function normalize(string $code): string
    {
        return trim($code);
    }

    /** @return array{title: string, character: string} */
    public static function redeem(array $user, string $rawCode, string $characterId, Request $request): array
    {
        $limiter = new RateLimiter(10, 10);
        $key = 'promo:' . $user['id'];
        if ($limiter->tooMany($key)) {
            throw new PaymentException('promo_too_many');
        }
        $limiter->hit($key);

        $code = self::normalize($rawCode);
        if (!preg_match('/^[A-Za-z0-9_\-]{3,25}$/', $code)) {
            throw new PaymentException('promo_invalid');
        }
        // "<server>:<CharacterId>": the same id can exist on another server.
        $char = \Sam\Repo\CharacterRepo::ownedBy((string) $user['userId'], $characterId);
        if ($char === null) {
            throw new PaymentException('promo_character');
        }
        $characterId = (string) $char['CharacterId'];
        $cluster = (int) $char['ServerClusterId'];
        if (Iweb::server($cluster) === null) {
            throw new PaymentException('promo_server');
        }

        // ---- 1. reserve one use ----
        [$gift, $logId] = self::db()->transaction(static function (Db $db) use ($code, $user, $characterId, $cluster, $request): array {
            $g = $db->one('SELECT * FROM gift_code WHERE card_num = ? FOR UPDATE', [$code]);
            if ($g === null) {
                throw new PaymentException('promo_invalid');
            }
            if ((int) $g['used_count'] >= (int) $g['used_max']) {
                throw new PaymentException('promo_used_up');
            }
            if ((int) $g['time_expired'] !== 0 && time() > (int) $g['time_expired']) {
                throw new PaymentException('promo_expired');
            }
            if ((int) $g['serverid'] !== 0 && (int) $g['serverid'] !== $cluster) {
                throw new PaymentException('promo_wrong_server');
            }
            if ((int) $g['roleid'] !== 0 && (string) $g['roleid'] !== $characterId) {
                throw new PaymentException('promo_not_yours');
            }
            if ((int) $g['userid'] !== 0 && (int) $g['userid'] !== (int) $user['id']) {
                throw new PaymentException('promo_not_yours');
            }
            $perAccount = (int) $g['type'];
            if ($perAccount >= 1) {
                $used = (int) $db->value(
                    'SELECT COUNT(*) FROM gift_logs WHERE userid = ? AND card_num = ? AND serverid = ?',
                    [(string) $user['userId'], $code, $cluster]
                );
                if ($used >= $perAccount) {
                    throw new PaymentException('promo_already');
                }
            }

            $db->exec('UPDATE gift_code SET used_count = used_count + 1 WHERE card_num = ?', [$code]);
            $db->exec(
                'INSERT INTO gift_logs (card_num, userid, roleid, serverid, itemid, count, ip, exp, gold, ydiamond, bdiamond, vipexp, time)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())',
                [$code, (string) $user['userId'], $characterId, $cluster, (string) $g['itemid'], (int) $g['item_num'], 'web:' . $request->ip(),
                 (int) $g['exp'], (int) $g['gold'], (int) $g['ydiamond'], (int) $g['bdiamon'], (int) $g['vipexp']]
            );
            return [$g, $db->lastId()];
        });

        // ---- 2. send ----
        $itemId = trim((string) $gift['itemid']);
        try {
            $r = Iweb::mail($cluster, $characterId, (string) $gift['title'], (string) $gift['content'], [
                'itemid' => preg_match('/^\d{1,10}$/', $itemId) && (int) $gift['item_num'] > 0 ? $itemId : '-1',
                'itemnum' => max(0, (int) $gift['item_num']),
                'exp' => max(0, (int) $gift['exp']),
                'money' => max(0, (int) $gift['gold']),
                'bindcash' => max(0, (int) $gift['bdiamon']),
                'cash' => max(0, (int) $gift['ydiamond']),
                'attachvipexp' => max(0, (int) $gift['vipexp']),
            ]);
        } catch (\InvalidArgumentException $e) {
            $r = ['status' => Iweb::REJECTED, 'raw' => $e->getMessage()];
        } catch (\Throwable $e) {
            $r = ['status' => Iweb::NO_ANSWER, 'raw' => $e->getMessage()];
        }

        // ---- 3a. no answer: the letter may have arrived. Keep the use and let an admin decide (Admin → Deliveries). ----
        if ($r['status'] === Iweb::NO_ANSWER) {
            self::db()->exec('UPDATE gift_logs SET ip = CONCAT(?, ip) WHERE LogID = ?', [self::UNCERTAIN, $logId]);
            error_log("PROMO no answer code=$code char=$characterId cluster=$cluster: {$r['raw']}");
            throw new PaymentException('promo_uncertain');
        }

        // ---- 3b. release on failure ----
        if ($r['status'] !== Iweb::OK) {
            self::db()->transaction(static function (Db $db) use ($code, $logId): void {
                $db->exec('UPDATE gift_code SET used_count = GREATEST(0, used_count - 1) WHERE card_num = ?', [$code]);
                $db->exec('DELETE FROM gift_logs WHERE LogID = ?', [$logId]);
            });
            error_log("PROMO send failed code=$code char=$characterId: {$r['status']} {$r['raw']}");
            throw new PaymentException($r['status'] === Iweb::MAILBOX_FULL ? 'promo_mailbox' : 'promo_send');
        }
        $limiter->clear($key);
        if (str_starts_with($code, self::PERSONAL_PREFIX)) {
            // One-time personal code: gone once used (the activation stays in gift_logs).
            self::db()->exec('DELETE FROM gift_code WHERE card_num = ? AND used_max > 0 AND used_count >= used_max', [$code]);
        }
        return ['title' => (string) $gift['title'], 'character' => (string) $char['HostPlayerName']];
    }

    // ---------- admin ----------

    /** gift_logs.ip prefix of an activation whose letter got no answer from the game (see redeem). */
    public const UNCERTAIN = 'uncertain ';

    /** Activations waiting for an admin's decision. @return list<array<string, mixed>> */
    public static function uncertain(): array
    {
        return self::db()->all('SELECT * FROM gift_logs WHERE ip LIKE ? ORDER BY LogID DESC LIMIT 100', [self::UNCERTAIN . '%']);
    }

    /** 'delivered': the player got it, the use stays. 'return': the use is given back (as if the letter failed). */
    public static function resolveUncertain(int $logId, string $decision): void
    {
        $row = null;
        self::db()->transaction(static function (Db $db) use ($logId, $decision, &$row): void {
            $row = $db->one('SELECT * FROM gift_logs WHERE LogID = ? AND ip LIKE ? FOR UPDATE', [$logId, self::UNCERTAIN . '%']);
            if ($row === null) {
                throw new \Sam\Domain\AccountException('admin_not_pending');
            }
            if ($decision === 'return') {
                $db->exec('UPDATE gift_code SET used_count = GREATEST(0, used_count - 1) WHERE card_num = ?', [(string) $row['card_num']]);
                $db->exec('DELETE FROM gift_logs WHERE LogID = ?', [$logId]);
            } else {
                $db->exec('UPDATE gift_logs SET ip = ? WHERE LogID = ?', [substr((string) $row['ip'], strlen(self::UNCERTAIN)), $logId]);
            }
        });
        \Sam\Admin\Audit::log('promo_uncertain_' . $decision, null, ['log' => $logId]);
        // Tell the player (gift_logs.userid is the account's userId).
        $uid = (int) (Db::get()->value('SELECT id FROM user WHERE userId = ?', [(string) $row['userid']]) ?? 0);
        Notifications::notify($uid, $decision === 'return' ? 'info' : 'success',
            $decision === 'return' ? 'notif.ev_promo_back' : 'notif.ev_promo_ok', ['code' => (string) $row['card_num']], $decision === 'return' ? '/promo' : null);
    }

    /** Personal one-time bonus codes (top-up / review bonuses) start with this prefix. */
    public const PERSONAL_PREFIX = 'BNS-';

    /** Mail of the top-up bonus code in the game, by the player's site language. */
    private const TOPUP_MAIL = [
        'uk' => ['Бонус за поповнення', 'Дякуємо за покупку та підтримку проєкту!'],
        'ru' => ['Бонус за пополнение', 'Спасибо за покупку и поддержку проекта!'],
        'en' => ['Top-up Bonus', 'Thank you for your purchase and for supporting the project!'],
    ];

    /** Monobank top-up → its BNS- code: BNS-MB + 12 hex of the payment id (stable, fits card_num varchar(25)). */
    public static function topUpCode(string $orderId): string
    {
        return self::PERSONAL_PREFIX . 'MB' . strtoupper(substr(hash('sha256', $orderId), 0, 12));
    }

    /**
     * The same bonus code the FunPay bot gives for an order (bots/funpay_parser, BNS-<order id>): per 100 G-Coins
     * bought 1 000 000 Gold and 100 000 B.Diamond (at least 10 coins counted), one use, any server and character,
     * no expiry, type 1. INSERT IGNORE: a code that already exists is left alone.
     * $db is either the promo connection (table gift_code) or the main one when both databases are on the same
     * MySQL server (see sameServerTable), so the code is written in the top-up's own transaction.
     */
    public static function insertTopUpCode(Db $db, string $table, string $card, int $coins, string $lang): void
    {
        $coins = max($coins, 10);
        [$title, $content] = self::TOPUP_MAIL[$lang] ?? self::TOPUP_MAIL['en'];
        $db->exec(
            "INSERT IGNORE INTO $table (card_num, title, content, itemid, item_num, serverid, userid, roleid, used_max, used_count, time_expired, exp, gold, ydiamond, bdiamon, vipexp, type, create_date)
             VALUES (?, ?, ?, '0', 0, 0, 0, 0, 1, 0, 0, 0, ?, 0, ?, 0, 1, CURDATE())",
            [$card, $title, $content, intdiv(1_000_000 * $coins, 100), intdiv(100_000 * $coins, 100)]
        );
    }

    /**
     * `promo_db`.gift_code when the promo database is on the same server with the same login as the main one
     * (then the main connection can write it inside a transaction), else null.
     */
    public static function sameServerTable(): ?string
    {
        $a = (array) Config::get('db', []);
        $b = (array) Config::get('db_sam', []);
        foreach (['host', 'port', 'user'] as $k) {
            if ((string) ($a[$k] ?? '') !== (string) ($b[$k] ?? '')) {
                return null;
            }
        }
        $name = (string) ($b['name'] ?? '');
        return $name === '' ? null : '`' . str_replace('`', '``', $name) . '`.gift_code';
    }

    /**
     * Admin list: 'general' codes or the personal 'bns' ones, with an optional search.
     * @return list<array<string, mixed>>
     */
    public static function all(string $q = '', string $kind = 'general', int $limit = 1000): array
    {
        $where = $kind === 'bns' ? 'card_num LIKE ?' : 'card_num NOT LIKE ?';
        $params = [self::PERSONAL_PREFIX . '%'];
        if ($q !== '') {
            $where .= ' AND (card_num LIKE ? OR title LIKE ?)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            array_push($params, $like, $like);
        }
        return self::db()->all("SELECT * FROM gift_code WHERE $where ORDER BY create_date DESC, card_num LIMIT $limit", $params);
    }

    /** @return array{general: int, bns: int, bns_used: int} */
    public static function counts(): array
    {
        $p = self::PERSONAL_PREFIX . '%';
        $r = self::db()->one(
            'SELECT SUM(card_num NOT LIKE ?) AS general, SUM(card_num LIKE ?) AS bns, SUM(card_num LIKE ? AND used_max > 0 AND used_count >= used_max) AS bns_used FROM gift_code',
            [$p, $p, $p]
        );
        return ['general' => (int) ($r['general'] ?? 0), 'bns' => (int) ($r['bns'] ?? 0), 'bns_used' => (int) ($r['bns_used'] ?? 0)];
    }

    /**
     * Deletes personal codes that are used up. Their activations stay in gift_logs (history); only the code row goes,
     * so the game's Getcode.php then answers "no such code" instead of "already used". Returns how many were removed.
     */
    public static function purgeUsedPersonal(): int
    {
        return self::db()->exec('DELETE FROM gift_code WHERE card_num LIKE ? AND used_max > 0 AND used_count >= used_max', [self::PERSONAL_PREFIX . '%']);
    }

    /**
     * The player's own unused BNS- codes. The FunPay bot names them BNS-<FunPay order id>; the order is the player's
     * when they credited it on the site (payments: action funpay_claim, order_id). Monobank top-ups get
     * BNS-MB<hash of the payment id> (topUpCode). gift_code itself has no owner.
     * @return list<array<string, mixed>>
     */
    public static function personalFor(array $user): array
    {
        $orders = Db::get()->all(
            "SELECT DISTINCT action, TRIM(LEADING '#' FROM order_id) AS o FROM payments
              WHERE user_id = ? AND action IN ('funpay_claim', 'monobank_jar') AND order_id <> '' LIMIT 500",
            [(int) $user['id']]
        );
        $codes = array_values(array_filter(array_map(
            static fn ($r) => $r['action'] === 'monobank_jar' ? self::topUpCode((string) $r['o'])
                : (preg_match('/^[A-Z0-9]{4,20}$/', (string) $r['o']) ? self::PERSONAL_PREFIX . $r['o'] : null),
            $orders
        )));
        if ($codes === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($codes), '?'));
        return self::db()->all(
            "SELECT * FROM gift_code WHERE card_num IN ($in) AND used_count < used_max AND (time_expired = 0 OR time_expired > ?) ORDER BY create_date DESC",
            [...$codes, time()]
        );
    }

    /**
     * Codes this player can still activate, for the cabinet: their own BNS- codes (see personalFor) and public ones
     * that are not expired, have uses left, match server/character/account and are not used up by this account.
     * @param list<array{CharacterId: mixed, ServerClusterId: mixed}> $characters
     * @return list<array<string, mixed>>
     */
    public static function availableFor(array $user, array $characters): array
    {
        return [...array_map(static fn ($g) => $g + ['personal' => true], self::personalFor($user)), ...self::publicFor($user, $characters)];
    }

    /**
     * The last codes this account activated (gift_logs), for the cabinet's greyed "activated" cards. Codes still
     * listed in $available (they can be used again) are left out. Used BNS- codes are deleted from gift_code,
     * so a card may only have the code and the date.
     * @param list<array<string, mixed>> $available
     * @return list<array<string, mixed>> gift_code row (or just card_num) + used_at
     */
    public static function usedBy(array $user, array $available, int $limit = 10): array
    {
        $logs = self::db()->all(
            'SELECT card_num, MAX(time) AS used_at FROM gift_logs WHERE userid = ? GROUP BY card_num ORDER BY used_at DESC LIMIT 50',
            [(string) $user['userId']]
        );
        $skip = array_fill_keys(array_map(static fn ($g) => (string) $g['card_num'], $available), true);
        $logs = array_slice(array_values(array_filter($logs, static fn ($l) => !isset($skip[(string) $l['card_num']]))), 0, $limit);
        if ($logs === []) {
            return [];
        }
        $codes = array_column($logs, 'card_num');
        $rows = [];
        foreach (self::db()->all('SELECT * FROM gift_code WHERE card_num IN (' . implode(',', array_fill(0, count($codes), '?')) . ')', $codes) as $g) {
            $rows[(string) $g['card_num']] = $g;
        }
        return array_map(static fn ($l) => ($rows[(string) $l['card_num']] ?? ['card_num' => (string) $l['card_num']]) + [
            'used_at' => (string) $l['used_at'],
            'personal' => str_starts_with((string) $l['card_num'], self::PERSONAL_PREFIX),
        ], $logs);
    }

    /** @return list<array<string, mixed>> */
    private static function publicFor(array $user, array $characters): array
    {
        $roles = array_map(static fn ($c) => (string) $c['CharacterId'], $characters);
        $servers = array_values(array_unique(array_map(static fn ($c) => (int) $c['ServerClusterId'], $characters)));
        $rows = self::db()->all(
            'SELECT * FROM gift_code
              WHERE card_num NOT LIKE ? AND used_count < used_max AND (time_expired = 0 OR time_expired > ?)
                AND (userid = 0 OR userid = ?)
              ORDER BY create_date DESC, card_num LIMIT 100',
            [self::PERSONAL_PREFIX . '%', time(), (int) $user['id']]
        );
        $used = [];
        foreach (self::db()->all('SELECT card_num, serverid, COUNT(*) n FROM gift_logs WHERE userid = ? GROUP BY card_num, serverid', [(string) $user['userId']]) as $l) {
            $used[(string) $l['card_num']][(int) $l['serverid']] = (int) $l['n'];
        }
        $out = [];
        foreach ($rows as $g) {
            if ((int) $g['roleid'] !== 0 && !in_array((string) $g['roleid'], $roles, true)) {
                continue;
            }
            // A code for one character on one server: that CharacterId on another server does not count.
            if ((int) $g['roleid'] !== 0 && (int) $g['serverid'] !== 0 && !array_filter($characters, static fn ($c) => (string) $c['CharacterId'] === (string) $g['roleid'] && (int) $c['ServerClusterId'] === (int) $g['serverid'])) {
                continue;
            }
            $where = (int) $g['serverid'] === 0 ? $servers : array_values(array_intersect($servers, [(int) $g['serverid']]));
            if ($where === []) {
                continue; // no character on a server where the code works
            }
            $perAccount = (int) $g['type'];
            if ($perAccount >= 1 && array_filter($where, static fn ($s) => ($used[(string) $g['card_num']][$s] ?? 0) < $perAccount) === []) {
                continue;
            }
            $out[] = $g;
            if (count($out) >= 20) {
                break;
            }
        }
        return $out;
    }

    public static function find(string $code): ?array
    {
        return self::db()->one('SELECT * FROM gift_code WHERE card_num = ?', [$code]);
    }

    /** @return list<array<string, mixed>> */
    public static function log(string $code, int $limit = 200): array
    {
        return self::db()->all('SELECT * FROM gift_logs WHERE card_num = ? ORDER BY LogID DESC LIMIT ?', [$code, $limit]);
    }

    public static function generateCode(int $length = 10): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O, 1/I
        $s = '';
        for ($i = 0; $i < $length; $i++) {
            $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        return $s;
    }

    /** Validates the admin form. @return array<string, int|string> */
    public static function validate(array $in): array
    {
        $int = static fn (string $k, int $max) => min($max, max(0, (int) ($in[$k] ?? 0)));
        $expires = trim((string) ($in['expires'] ?? ''));
        $v = [
            'card_num' => self::normalize((string) ($in['card_num'] ?? '')),
            'title' => mb_substr(trim((string) ($in['title'] ?? '')), 0, 45),
            'content' => mb_substr(trim((string) ($in['content'] ?? '')), 0, 128),
            'itemid' => trim((string) ($in['itemid'] ?? '')) ?: '-1',
            'item_num' => $int('item_num', 1_000_000),
            'exp' => $int('exp', 2_000_000_000),
            'gold' => $int('gold', 2_000_000_000),
            'ydiamond' => $int('ydiamond', 100_000_000),
            'bdiamon' => $int('bdiamon', 100_000_000),
            'vipexp' => $int('vipexp', 100_000_000),
            'serverid' => $int('serverid', 1000),
            'roleid' => $int('roleid', 2_147_483_647),
            'userid' => $int('userid', 2_147_483_647),
            'used_max' => $int('used_max', 10_000_000),
            'type' => $int('type', 1000),
            'time_expired' => $expires === '' ? 0 : (int) strtotime($expires),
        ];
        if (!preg_match('/^[A-Za-z0-9_\-]{3,25}$/', $v['card_num'])) {
            throw new \Sam\Domain\AccountException('promo_code');
        }
        if ($v['title'] === '' || $v['used_max'] < 1 || !preg_match('/^(-1|\d{1,10})$/', (string) $v['itemid'])
            || ($v['itemid'] !== '-1' && $v['item_num'] < 1) || ($expires !== '' && $v['time_expired'] <= 0)
            || ($v['serverid'] !== 0 && !array_key_exists($v['serverid'], (array) Config::get('iweb', [])))) {
            throw new \Sam\Domain\AccountException('promo_fields');
        }
        return $v;
    }

    public static function save(?string $original, array $in): string
    {
        $v = self::validate($in);
        $db = self::db();
        $cols = array_keys($v);
        if ($original === null) {
            if (self::find($v['card_num']) !== null) {
                throw new \Sam\Domain\AccountException('promo_exists');
            }
            $db->exec(
                'INSERT INTO gift_code (' . implode(', ', $cols) . ', used_count) VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ', 0)',
                array_values($v)
            );
        } else {
            unset($v['card_num']); // the code itself cannot be renamed (logs point to it)
            $db->exec('UPDATE gift_code SET ' . implode(', ', array_map(static fn ($c) => "$c = ?", array_keys($v))) . ' WHERE card_num = ?', [...array_values($v), $original]);
            $v['card_num'] = $original;
        }
        \Sam\Admin\Audit::log($original === null ? 'promo_create' : 'promo_update', null, $v);
        return $v['card_num'];
    }

    public static function delete(string $code): void
    {
        self::db()->exec('DELETE FROM gift_code WHERE card_num = ?', [$code]);
        \Sam\Admin\Audit::log('promo_delete', null, ['code' => $code]);
    }
}
