<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Auth\Auth;
use Sam\Core\Db;
use Sam\Repo\BalanceRepo;
use Sam\Repo\UserRepo;

/**
 * Admin → player → «Видалити акаунт» (admins only). Not a hard delete: the account is emptied and anonymised.
 * A JSON copy of every row it had goes to `deleted_accounts` first; then its login, e-mail, password, Google / Telegram
 * links, sessions, game login tokens and push subscriptions are removed, its balances set to 0 (signed again), its site
 * progress, inventory, chat and notifications deleted, and it is banned (the game login checks the same row). Payments,
 * the item journal and other money / audit rows stay (SiteData::KEEP_ON_DELETE), shown as «Видалений акаунт #id».
 * The characters on the game servers are not touched. Staff accounts cannot be deleted (take the role away first).
 */
final class AccountDeletion
{
    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= Db::get()->value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'deleted_accounts'"
        ) !== null;
    }

    /**
     * $confirm: the account's login or id, typed again. Throws AccountDeletionException with a code: not_ready, not_found,
     * staff, self, deleted, confirm, reason. @return array{username: string, rows: array<string, int>}
     */
    public static function delete(int $userId, string $confirm, string $reason): array
    {
        if (!self::ready()) {
            throw new AccountDeletionException('not_ready');
        }
        $u = Db::get()->one('SELECT * FROM user WHERE id = ?', [$userId]);
        if ($u === null) {
            throw new AccountDeletionException('not_found');
        }
        if (in_array((int) $u['usertype'], [UserRepo::ROLE_ADMIN, UserRepo::ROLE_MODERATOR], true)) {
            throw new AccountDeletionException('staff');
        }
        if ($userId === (int) Auth::id()) {
            throw new AccountDeletionException('self');
        }
        if (SiteData::isDeleted($u)) {
            throw new AccountDeletionException('deleted');
        }
        $confirm = trim($confirm);
        if ($confirm === '' || ($confirm !== (string) $u['username'] && $confirm !== (string) $userId)) {
            throw new AccountDeletionException('confirm');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new AccountDeletionException('reason');
        }
        $snapshot = self::snapshot($u);
        $me = Auth::user();
        $rows = Db::get()->transaction(static function (Db $db) use ($u, $snapshot, $reason, $me): array {
            $db->exec('INSERT INTO deleted_accounts (user_id, username, reason, admin_id, admin_name, snapshot) VALUES (?, ?, ?, ?, ?, ?)',
                [(int) $u['id'], (string) $u['username'], $reason, isset($me['id']) ? (int) $me['id'] : null, (string) ($me['username'] ?? ''),
                    json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]);
            return self::anonymize($db, $u);
        });
        Audit::log('account_delete', ['id' => (int) $u['id'], 'username' => (string) $u['username']], ['reason' => $reason, 'rows' => array_filter($rows)]);
        return ['username' => (string) $u['username'], 'rows' => $rows];
    }

    /** Every row of the account, by table (the `user` row included). @return array<string, list<array>> */
    public static function snapshot(array $u): array
    {
        $db = Db::get();
        $out = ['user' => [$u]];
        foreach (SiteData::userRefs() as $r) {
            $v = $r['by'] === 'account' ? (string) $u['userId'] : (int) $u['id'];
            $rows = $db->all("SELECT * FROM `{$r['table']}` WHERE `{$r['column']}` = ?", [$v]);
            if ($rows) {
                $out[$r['table'] . '.' . $r['column']] = $rows;
            }
        }
        foreach (SiteData::usernameTables() as $t) {
            if ((string) $u['username'] !== '' && ($rows = $db->all("SELECT * FROM `$t` WHERE username = ?", [(string) $u['username']]))) {
                $out[$t . '.username'] = $rows;
            }
        }
        return $out;
    }

    /**
     * Empties and anonymises one account (inside a transaction): balances 0, its rows deleted but for KEEP_ON_DELETE,
     * its old login replaced by «Видалений акаунт #id» where it was written down, the `user` row cleared and banned.
     * Also used by SiteWipe for player accounts with $full = false (it has cleared the tables and balances itself).
     * @return array<string, int> rows changed per table
     */
    public static function anonymize(Db $db, array $u, bool $full = true): array
    {
        $id = (int) $u['id'];
        $new = SiteData::deletedName($id);
        $rows = [];
        foreach (!$full ? [] : $db->all('SELECT currency_type FROM user_balances WHERE user_id = ?', [$id]) as $b) {
            $cur = (string) $b['currency_type'];
            if (BalanceRepo::valid($cur)) {
                BalanceRepo::repair($db, $id, $cur, 0); // 0 with a fresh check
            } else {
                $db->exec('DELETE FROM user_balances WHERE user_id = ? AND currency_type = ?', [$id, $cur]);
            }
            $rows['user_balances'] = ($rows['user_balances'] ?? 0) + 1;
        }
        foreach (!$full ? [] : SiteData::userRefs() as $r) {
            if ($r['table'] === 'user_balances' || in_array($r['table'], SiteData::KEEP_ON_DELETE, true)) {
                continue;
            }
            $v = $r['by'] === 'account' ? (string) $u['userId'] : $id;
            $n = $db->exec("DELETE FROM `{$r['table']}` WHERE `{$r['column']}` = ?", [$v]);
            if ($n > 0) {
                $rows[$r['table']] = ($rows[$r['table']] ?? 0) + $n;
            }
        }
        if ((string) $u['username'] !== '') {
            foreach (SiteData::usernameTables() as $t) {
                $n = $db->exec("UPDATE `$t` SET username = ? WHERE username = ?", [$new, (string) $u['username']]);
                if ($n > 0) {
                    $rows[$t . '.username'] = $n;
                }
            }
        }
        $db->exec("UPDATE user SET username = ?, realName = NULL, email = NULL, google_id = NULL, telegram_id = NULL,
                password = ?, verified = 0, ban = 1, ban_until = NULL, chatban = 1, chatban_until = NULL, message = 'deleted',
                photo = DEFAULT(photo), mobilenumber = DEFAULT(mobilenumber), token_deprecated = NULL, regist_token = NULL, regist_token_expiry = NULL,
                reset_token = NULL, reset_token_expiry = NULL, two_factor_method = 0, two_factor_code = NULL, two_factor_expiry = NULL,
                two_factor_secret = NULL, premium = 0, premium_until = NULL, notify_on_new_login = 0
            WHERE id = ?", [$new, password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT), $id]);
        $rows['user'] = 1;
        return $rows;
    }

    /** Admin: the latest deletions (without the snapshot). @return list<array> */
    public static function recent(int $limit = 50): array
    {
        if (!self::ready()) {
            return [];
        }
        return Db::get()->all('SELECT id, user_id, username, reason, admin_name, created_at, LENGTH(snapshot) AS bytes FROM deleted_accounts ORDER BY id DESC LIMIT ' . max(1, $limit));
    }
}
