<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Game\Iweb;
use Sam\Repo\CharacterRepo;
use Sam\Repo\InventoryRepo;

/**
 * Inventory → «Відправити вибране»: many stacks to one character, sent in the background one by one.
 *
 * Choosing writes one row per stack to send_queue (sql_send_queue.sql), status «queued»; nothing is taken from the
 * inventory yet. A worker (right after the choice, once the page has been sent, and cron/send_queue.php every minute,
 * one at a time under a MySQL lock) sends each row through Delivery::send(), the same path and safety as a single send:
 * the stack is taken only when its letters go out, unsent items go back at once, a letter the game never answered is
 * «uncertain» for Admin → Відправки (never sent twice). A full mailbox stops the rest of the queue for that character
 * (those stacks stay in the inventory). A row stuck «sending» (the worker died) becomes «check». The player sees the
 * queue on the inventory page, can cancel rows that are still queued, and gets a bell message when a batch is done.
 * Settings (Admin → Сайт → Масова відправка): storage/data/send_queue.json.
 */
final class SendQueue
{
    public const ACTIVE = ['queued', 'sending'];
    private const LOCK = 'sam_send_queue';

    private static ?array $settings = null;

    /** @return array{on: bool, max_items: int, per_run: int} per_run: rows the worker sends per run (a minute) */
    public static function settings(): array
    {
        if (self::$settings === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            $s = is_array($s) ? $s : [];
            self::$settings = ['on' => (bool) ($s['on'] ?? true), 'max_items' => max(1, min(200, (int) ($s['max_items'] ?? 50))),
                'per_run' => max(1, min(300, (int) ($s['per_run'] ?? 60)))];
        }
        return self::$settings;
    }

    public static function save(array $in): void
    {
        $data = ['on' => !empty($in['on']), 'max_items' => max(1, min(200, (int) ($in['max_items'] ?? 50))), 'per_run' => max(1, min(300, (int) ($in['per_run'] ?? 60)))];
        if (@file_put_contents(self::file(), json_encode($data, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$settings = null;
    }

    private static ?bool $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'send_queue'"
        ) !== null;
    }

    public static function enabled(): bool
    {
        return self::settings()['on'] && self::ready();
    }

    /**
     * Queues whole stacks for a character. Throws ShopException: off, bad_character, none (nothing sendable chosen),
     * too_many. @param list<int> $slotIds @return int rows queued
     */
    public static function enqueue(array $user, array $slotIds, string $character, string $letter = ''): int
    {
        if (!self::enabled()) {
            throw new ShopException('sendq_off');
        }
        $char = CharacterRepo::ownedBy((string) $user['userId'], $character);
        if ($char === null || Iweb::server((int) $char['ServerClusterId']) === null) {
            throw new ShopException('bad_character');
        }
        $userId = (int) $user['id'];
        $max = self::settings()['max_items'];
        $slotIds = array_values(array_unique(array_filter(array_map('intval', $slotIds), static fn ($id) => $id > 0)));
        $db = Db::get();
        $waiting = (int) $db->value("SELECT COUNT(*) FROM send_queue WHERE user_id = ? AND status = 'queued'", [$userId]);
        if (count($slotIds) + $waiting > $max) {
            throw new ShopException('sendq_too_many', ['max' => $max]);
        }
        $ref = CharacterRepo::ref($char);
        $toName = char_name($char) . ' · ' . ($char['ServerName'] ?: '#' . $char['ServerClusterId']);
        $batch = bin2hex(random_bytes(8));
        $n = 0;
        foreach ($slotIds as $slotId) {
            $slot = InventoryRepo::slot($userId, $slotId);
            if ($slot === null || (int) $slot['quantity'] < 1 || (int) $slot['can_be_sent_to_char'] !== 1) {
                continue;
            }
            $already = $db->value("SELECT 1 FROM send_queue WHERE user_id = ? AND slot_id = ? AND status IN ('queued', 'sending')", [$userId, $slotId]);
            if ($already !== null) {
                continue; // that stack is on its way already
            }
            if (self::hasLetter()) { // where the items came from, for the letter's title and text (GameLetter)
                $db->exec('INSERT INTO send_queue (user_id, batch, slot_id, item_id, name, qty, to_ref, to_name, letter) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$userId, $batch, $slotId, (int) $slot['id'], mb_substr((string) $slot['name'], 0, 190), (int) $slot['quantity'], $ref, mb_substr($toName, 0, 190), mb_substr($letter, 0, 64)]);
            } else {
                $db->exec('INSERT INTO send_queue (user_id, batch, slot_id, item_id, name, qty, to_ref, to_name) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$userId, $batch, $slotId, (int) $slot['id'], mb_substr((string) $slot['name'], 0, 190), (int) $slot['quantity'], $ref, mb_substr($toName, 0, 190)]);
            }
            $n++;
        }
        if ($n === 0) {
            throw new ShopException('sendq_none');
        }
        return $n;
    }

    /** How many stacks the account may still queue now (settings max_items minus the ones waiting). */
    public static function room(int $userId): int
    {
        if (!self::ready()) {
            return 0;
        }
        $waiting = (int) Db::get()->value("SELECT COUNT(*) FROM send_queue WHERE user_id = ? AND status = 'queued'", [$userId]);
        return max(0, self::settings()['max_items'] - $waiting);
    }

    /**
     * Inventory stacks that may go to this character (sendable, not bound to another server / character, not on their
     * way already), for «Відправити все». @return list<int> slot ids
     */
    public static function sendableTo(int $userId, array $char): array
    {
        $server = (int) $char['ServerClusterId'];
        $busy = self::ready() ? array_map('intval', array_column(Db::get()->all(
            "SELECT slot_id FROM send_queue WHERE user_id = ? AND status IN ('queued', 'sending')", [$userId]), 'slot_id')) : [];
        $out = [];
        foreach (InventoryRepo::forUser($userId) as $s) {
            $cur = (string) $s['currency_type'];
            if ((int) $s['quantity'] < 1 || (int) $s['can_be_sent_to_char'] !== 1 || in_array((int) $s['slot_id'], $busy, true)
                || (($b = InventoryRepo::boundServer($cur)) !== null && $b !== $server)
                || (($c = InventoryRepo::boundChar($cur)) !== null && $c !== (string) $char['CharacterId'])) {
                continue;
            }
            $out[] = (int) $s['slot_id'];
        }
        return $out;
    }

    /** Cancels a row that is still queued (nothing was taken from the inventory for it). */
    public static function cancel(int $userId, int $id): bool
    {
        return Db::get()->exec("UPDATE send_queue SET status = 'cancelled', note = '' WHERE id = ? AND user_id = ? AND status = 'queued'", [$id, $userId]) > 0;
    }

    /** The account's queue: rows of the last 3 days, newest first. @return list<array> */
    public static function rows(int $userId, int $limit = 40): array
    {
        if (!self::ready()) {
            return [];
        }
        return Db::get()->all('SELECT id, batch, name, qty, sent, to_name, status, note, created_at, updated_at FROM send_queue
            WHERE user_id = ? AND (status IN (\'queued\', \'sending\') OR updated_at > NOW() - INTERVAL 3 DAY) ORDER BY id DESC LIMIT ' . max(1, $limit), [$userId]);
    }

    public static function activeCount(int $userId): int
    {
        try {
            return self::ready() ? (int) Db::get()->value("SELECT COUNT(*) FROM send_queue WHERE user_id = ? AND status IN ('queued', 'sending')", [$userId]) : 0;
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
            return 0; // a badge must never break the shop page
        }
    }

    /**
     * The worker: sends queued rows, oldest first, for up to $seconds and at most per_run rows. One worker at a time
     * (MySQL named lock); a second one returns at once. @return int rows handled
     */
    public static function process(int $seconds = 50): int
    {
        if (!self::ready()) {
            return 0;
        }
        $db = Db::get();
        if (!$db->lock(self::LOCK, 0)) {
            return 0;
        }
        $done = 0;
        try {
            // A worker that died while sending: the Delivery log row (pending / uncertain) tells the admin what to check.
            $db->exec("UPDATE send_queue SET status = 'check', note = 'interrupted' WHERE status = 'sending' AND updated_at < NOW() - INTERVAL 15 MINUTE");
            $until = time() + $seconds;
            $limit = self::settings()['per_run'];
            while ($done < $limit && time() < $until) {
                $row = $db->one("SELECT * FROM send_queue WHERE status = 'queued' ORDER BY id LIMIT 1");
                if ($row === null) {
                    break;
                }
                if ($db->exec("UPDATE send_queue SET status = 'sending' WHERE id = ? AND status = 'queued'", [(int) $row['id']]) !== 1) {
                    continue;
                }
                self::sendRow($row);
                $done++;
                self::finishBatch((int) $row['user_id'], (string) $row['batch']);
            }
        } finally {
            $db->unlock(self::LOCK);
        }
        return $done;
    }

    /** @var array<string, array{0: int, 1: int, 2: string}> item rewards to pass on to the main character */
    private static array $rewards = [];

    /**
     * An item reward just went into the inventory (VipRewards::grant): once the request is over (its transaction
     * committed) the stack is queued for the account's main character and the worker runs. No main character, no
     * queue, a stack already taken meanwhile (a reward sent at once by its own page): it simply stays.
     */
    public static function queueReward(int $userId, int $itemId, string $stack, string $letter = '', ?string $to = null): void
    {
        if (!self::enabled()) {
            return;
        }
        if (self::$rewards === []) {
            register_shutdown_function(static function (): void {
                $todo = self::$rewards;
                self::$rewards = [];
                $queued = 0;
                foreach ($todo as [$uid, $item, $st, $letter, $to]) {
                    try {
                        $main = $to ?? \Sam\Repo\MainCharacter::get($uid); // $to: one character (Шлях героя), else the main one
                        $user = $main !== null ? Db::get()->one('SELECT * FROM user WHERE id = ?', [$uid]) : null;
                        $slot = $user !== null ? Db::get()->value('SELECT id FROM user_inventory WHERE user_id = ? AND item_id = ? AND currency_type = ? AND quantity > 0', [$uid, $item, $st]) : null;
                        $bound = InventoryRepo::boundServer($st);
                        $boundChar = InventoryRepo::boundChar($st);
                        $mainServer = (int) strtok((string) $main, ':');
                        $fits = ($bound === null || $bound === $mainServer) && ($boundChar === null || $main === $bound . ':' . $boundChar);
                        if ($slot !== null && $fits) { // a stack bound to another server / character waits for its own
                            $queued += self::enqueue($user, [(int) $slot], $main, $letter);
                        }
                    } catch (\Throwable $e) {
                        // nothing sendable / wrong server / queue full: the item waits in «Не доставлені»
                    }
                }
                if ($queued > 0) {
                    if (function_exists('fastcgi_finish_request')) {
                        @fastcgi_finish_request();
                    }
                    ignore_user_abort(true);
                    @set_time_limit(90);
                    try {
                        self::process(60);
                    } catch (\Throwable $e) {
                        \Sam\Core\ErrorHandler::log($e);
                    }
                }
            });
        }
        self::$rewards[$userId . ':' . $itemId . ':' . $stack . ':' . $to] = [$userId, $itemId, $stack, $letter, $to];
    }

    /** send_queue.letter exists (sql_game_rewards.sql). */
    private static function hasLetter(): bool
    {
        static $has = null;
        return $has ??= Db::get()->value(
            "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'send_queue' AND COLUMN_NAME = 'letter'"
        ) !== null;
    }

    /** Where an item reward of this account goes (queueReward): «sent to <main> (<server>)» or «waits in Не доставлені». */
    public static function rewardNote(int $userId, bool $many = false): string
    {
        $ref = self::enabled() ? \Sam\Repo\MainCharacter::get($userId) : null;
        $acc = $ref !== null ? (string) Db::get()->value('SELECT userId FROM user WHERE id = ?', [$userId]) : '';
        $c = $ref !== null ? \Sam\Repo\CharacterRepo::ownedBy($acc, $ref) : null;
        return $c !== null
            ? t($many ? 'reward.to_char_many' : 'reward.to_char', ['name' => char_name($c), 'server' => (string) ($c['ServerName'] ?: '#' . $c['ServerClusterId'])])
            : t($many ? 'reward.to_undelivered_many' : 'reward.to_undelivered');
    }

    /** Runs the worker after the current page has been sent to the browser (the player does not wait for it). */
    public static function kickAfterResponse(): void
    {
        register_shutdown_function(static function (): void {
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            ignore_user_abort(true);
            @set_time_limit(90);
            try {
                self::process(60);
            } catch (\Throwable $e) {
                \Sam\Core\ErrorHandler::log($e);
            }
        });
    }

    private static function sendRow(array $row): void
    {
        $db = Db::get();
        $id = (int) $row['id'];
        $user = $db->one('SELECT * FROM user WHERE id = ?', [(int) $row['user_id']]);
        if ($user === null) {
            $db->exec("UPDATE send_queue SET status = 'failed', note = 'no account' WHERE id = ?", [$id]);
            return;
        }
        $left = (int) $row['qty'];
        $sent = 0;
        $status = 'done';
        $note = '';
        try {
            while ($left > 0) {
                $slot = InventoryRepo::slot((int) $user['id'], (int) $row['slot_id']);
                $have = (int) ($slot['quantity'] ?? 0);
                if ($have < 1) {
                    $status = $sent > 0 ? 'partial' : 'failed';
                    $note = 'not_found'; // used, sold or sent meanwhile
                    break;
                }
                $qty = min($left, $have);
                try {
                    $r = Delivery::send($user, (int) $row['slot_id'], $qty, (string) $row['to_ref'], 'inventory', (string) ($row['letter'] ?? ''));
                } catch (ShopException $e) {
                    if ($e->getMessage() === 'bad_quantity' && (int) ($e->params['max'] ?? 0) > 0 && (int) $e->params['max'] < $qty) {
                        $r = Delivery::send($user, (int) $row['slot_id'], (int) $e->params['max'], (string) $row['to_ref'], 'inventory', (string) ($row['letter'] ?? '')); // a big stack: in parts
                    } else {
                        throw $e;
                    }
                }
                $sent += $r['sent'];
                $left -= $r['sent'];
                if ($r['uncertain'] > 0) {
                    [$status, $note] = ['check', 'uncertain'];
                    break;
                }
                if ($r['status'] === Iweb::MAILBOX_FULL) {
                    [$status, $note] = ['full', 'mailbox_full'];
                    // The rest of the queue for this character waits for nothing: it stays in the inventory.
                    $db->exec("UPDATE send_queue SET status = 'full', note = 'mailbox_full' WHERE user_id = ? AND to_ref = ? AND status = 'queued'",
                        [(int) $row['user_id'], (string) $row['to_ref']]);
                    break;
                }
                if ($r['sent'] < $r['requested']) {
                    [$status, $note] = [$sent > 0 ? 'partial' : 'failed', 'game_' . $r['status']];
                    break;
                }
            }
        } catch (ShopException $e) {
            [$status, $note] = [$sent > 0 ? 'partial' : 'failed', $e->getMessage()];
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
            [$status, $note] = ['check', 'error'];
        }
        $db->exec('UPDATE send_queue SET status = ?, sent = ?, note = ? WHERE id = ?', [$status, $sent, mb_substr($note, 0, 255), $id]);
    }

    /** Bell message once every row of a batch is finished. */
    private static function finishBatch(int $userId, string $batch): void
    {
        $db = Db::get();
        if ($db->value("SELECT 1 FROM send_queue WHERE batch = ? AND status IN ('queued', 'sending') LIMIT 1", [$batch]) !== null) {
            return;
        }
        $rows = $db->all("SELECT status, to_name FROM send_queue WHERE batch = ? AND status <> 'cancelled'", [$batch]);
        if ($rows === []) {
            return;
        }
        $ok = count(array_filter($rows, static fn ($r) => $r['status'] === 'done'));
        Notifications::notify($userId, $ok === count($rows) ? 'success' : 'warn', 'sendq.batch_done',
            ['ok' => $ok, 'n' => count($rows), 'to' => (string) $rows[0]['to_name']], '/inventory#send-queue');
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/send_queue.json';
    }
}
