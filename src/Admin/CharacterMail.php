<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Core\Db;
use Sam\Domain\AccountException;
use Sam\Game\Iweb;
use Sam\Repo\GameItems;

/** Admin tool: send items and currency to one character by in-game mail. */
final class CharacterMail
{
    public const MAX_ITEMS = 10;
    private const MAX_LETTERS = 50;
    private const MAX_COUNT = 1_000_000;

    /** Characters by name part or exact CharacterId, optionally on one server. @return list<array<string, mixed>> */
    public static function findCharacters(string $q, int $server = 0, int $limit = 20): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $where = ctype_digit($q) ? '(c.CharacterId = ? OR c.HostPlayerName LIKE ?)' : 'c.HostPlayerName LIKE ?';
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $params = ctype_digit($q) ? [$q, $like] : [$like];
        if ($server > 0) {
            $where .= ' AND c.ServerClusterId = ?';
            $params[] = (string) $server;
        }
        return Db::get()->all(
            "SELECT c.CharacterId, c.HostPlayerName, c.ServerClusterId, c.ServerName, c.HostPlayerLevel, u.id AS user_id, u.username
               FROM characters c LEFT JOIN user u ON u.userId = c.AccountID
              WHERE $where
              ORDER BY c.HostPlayerName = ? DESC, CAST(c.HostPlayerLevel AS UNSIGNED) DESC
              LIMIT $limit",
            [...$params, $q]
        );
    }

    /**
     * One character by id on one server. The same CharacterId can exist on several servers (the key is
     * CharacterId + ServerClusterId): without a server the id must be unique, otherwise nothing is returned.
     */
    public static function character(string $characterId, int $server = 0): ?array
    {
        if (!preg_match('/^\d{1,20}$/', $characterId)) {
            return null;
        }
        $rows = Db::get()->all(
            'SELECT c.CharacterId, c.HostPlayerName, c.ServerClusterId, c.ServerName, c.HostPlayerLevel, c.AccountID, u.id AS user_id, u.username
               FROM characters c LEFT JOIN user u ON u.userId = c.AccountID WHERE c.CharacterId = ?' . ($server > 0 ? ' AND c.ServerClusterId = ?' : '') . ' LIMIT 2',
            $server > 0 ? [$characterId, (string) $server] : [$characterId]
        );
        return count($rows) === 1 ? $rows[0] : null;
    }

    /**
     * Validates the whole request before anything is sent.
     * @param list<array{id: mixed, count: mixed}> $items
     * @return list<array{itemid: string, count: int, stack: int, name: string}>
     */
    public static function validateItems(array $items): array
    {
        $out = [];
        foreach ($items as $row) {
            $id = trim((string) ($row['id'] ?? ''));
            $count = trim((string) ($row['count'] ?? ''));
            if ($id === '' && ($count === '' || $count === '1')) {
                continue; // empty row
            }
            if (!preg_match('/^\d{1,10}$/', $id) || !ctype_digit($count) || (int) $count < 1 || (int) $count > self::MAX_COUNT) {
                throw new AccountException('send_items');
            }
            $game = GameItems::find((int) $id);
            if ($game === null && GameItems::all() !== []) {
                throw new AccountException('send_unknown_item');
            }
            $out[] = ['itemid' => $id, 'count' => (int) $count, 'stack' => $game['stack'] ?? (int) $count, 'name' => $game['name'] ?? ('#' . $id)];
        }
        if (count($out) > self::MAX_ITEMS) {
            throw new AccountException('send_items');
        }
        return $out;
    }

    /**
     * One letter per stack of each item; gold/diamonds ride on the first letter (or a letter of their own).
     * Stops at the first failed letter so nothing is sent twice when the admin retries the rest.
     * @param array{money: int, cash: int, bindcash: int} $currency
     * @return array{character: array, letters: list<array{what: string, status: string}>, ok: bool}
     */
    public static function send(string $characterId, int $server, array $items, array $currency, string $title, string $text): array
    {
        $char = self::character($characterId, $server);
        if ($char === null) {
            throw new AccountException('admin_char');
        }
        $cluster = (int) $char['ServerClusterId'];
        if (Iweb::server($cluster) === null) {
            throw new AccountException('send_server');
        }
        $items = self::validateItems($items);
        foreach (['money' => 2_000_000_000, 'cash' => 100_000_000, 'bindcash' => 100_000_000] as $k => $max) {
            $currency[$k] = (int) ($currency[$k] ?? 0);
            if ($currency[$k] < 0 || $currency[$k] > $max) {
                throw new AccountException('send_currency');
            }
        }
        $hasCurrency = $currency['money'] + $currency['cash'] + $currency['bindcash'] > 0;
        if ($items === [] && !$hasCurrency) {
            throw new AccountException('send_nothing');
        }

        $letters = [];
        foreach ($items as $it) {
            for ($left = $it['count']; $left > 0; $left -= $it['stack']) {
                $letters[] = ['itemid' => $it['itemid'], 'itemnum' => min($left, $it['stack']), 'name' => $it['name']];
            }
        }
        if ($letters === []) {
            $letters[] = ['itemid' => '-1', 'itemnum' => 0, 'name' => ''];
        }
        if (count($letters) > self::MAX_LETTERS) {
            throw new AccountException('send_too_many_letters');
        }

        $results = [];
        $ok = true;
        foreach ($letters as $i => $l) {
            $attach = ['itemid' => $l['itemid'], 'itemnum' => $l['itemnum']] + ($i === 0 ? $currency : []);
            $r = Iweb::mail($cluster, $characterId, $title, $text, $attach);
            $what = trim(($l['itemid'] !== '-1' ? $l['name'] . ' ×' . $l['itemnum'] : '') . ($i === 0 && $hasCurrency ? ' +currency' : ''));
            $results[] = ['what' => $what, 'status' => $r['status']];
            if ($l['itemid'] !== '-1') {
                $shopId = (int) Db::get()->value('SELECT id FROM shop_items WHERE itemid = ? LIMIT 1', [$l['itemid']]);
                Db::get()->exec(
                    "INSERT INTO transaction_logs (user_id, character_id, item_id, item_ingame_id, quantity, action_type, server_response) VALUES (?, ?, ?, ?, ?, 'admin_recovery', ?)",
                    [(int) ($char['user_id'] ?? 0), $characterId, $shopId, $l['itemid'], $r['status'] === Iweb::OK ? $l['itemnum'] : 0, mb_substr($r['status'] . ' ' . $r['raw'], 0, 255)]
                );
            }
            if ($r['status'] !== Iweb::OK) {
                $ok = false;
                break;
            }
        }

        Audit::log('mail_send', $char['user_id'] ? ['id' => (int) $char['user_id'], 'username' => $char['username']] : null, [
            'character' => $characterId, 'name' => $char['HostPlayerName'], 'server' => $cluster,
            'items' => array_map(static fn ($it) => $it['itemid'] . '×' . $it['count'], $items),
            'currency' => array_filter($currency), 'title' => $title,
            'letters' => count($letters), 'sent' => count(array_filter($results, static fn ($r) => $r['status'] === Iweb::OK)),
            'result' => $ok ? 'ok' : end($results)['status'],
        ]);
        return ['character' => $char, 'letters' => $results, 'ok' => $ok, 'planned' => count($letters)];
    }
}
