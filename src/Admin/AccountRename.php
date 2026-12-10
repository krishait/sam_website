<?php
declare(strict_types=1);

namespace Sam\Admin;

use Sam\Core\Db;
use Sam\Domain\Notifications;

/**
 * Admin → player → «Змінити логін» (admins only). The new login has the game's format (6–20 latin letters, digits, _)
 * and matches no other account's login or realName (the game logs in with either, game/samapi/Login.php). The login is
 * also written down in other tables (payments — the VIP level is summed by it —, gifts, posts ...): all of them are
 * renamed in the same transaction (SiteData::usernameTables), plus the FunPay agreement. The game itself keeps only
 * the account id: characters stay; the login saved in the game client has to be typed again.
 */
final class AccountRename
{
    public const FORMAT = '/^[A-Za-z0-9_]{6,20}$/';

    /**
     * Throws AccountDeletionException with a code: not_found, deleted, format, same, taken.
     * @return array{old: string, new: string, rows: array<string, int>}
     */
    public static function rename(int $userId, string $login): array
    {
        $login = trim($login);
        $u = Db::get()->one('SELECT * FROM user WHERE id = ?', [$userId]);
        if ($u === null) {
            throw new AccountDeletionException('not_found');
        }
        if (SiteData::isDeleted($u)) {
            throw new AccountDeletionException('deleted');
        }
        if (!preg_match(self::FORMAT, $login)) {
            throw new AccountDeletionException('format');
        }
        $old = (string) $u['username'];
        if ($login === $old) {
            throw new AccountDeletionException('same');
        }
        $rows = Db::get()->transaction(static function (Db $db) use ($userId, $old, $login): array {
            $taken = $db->value('SELECT id FROM user WHERE id <> ? AND (LOWER(username) = LOWER(?) OR LOWER(realName) = LOWER(?)) LIMIT 1 FOR UPDATE',
                [$userId, $login, $login]);
            if ($taken !== null) {
                throw new AccountDeletionException('taken');
            }
            $db->exec('UPDATE user SET username = ? WHERE id = ?', [$login, $userId]);
            $rows = ['user' => 1];
            if ($old !== '') {
                foreach (SiteData::usernameTables() as $t) {
                    $n = $db->exec("UPDATE `$t` SET username = ? WHERE username = ?", [$login, $old]);
                    if ($n > 0) {
                        $rows[$t] = $n;
                    }
                }
            }
            return $rows;
        });
        try { // FunPay's own database: the donation agreement keeps the name too (by user id)
            $n = Db::get('db_funpay')->exec('UPDATE donation_agreements SET username = ? WHERE user_id = ?', [$login, $userId]);
            if ($n > 0) {
                $rows['funpay.donation_agreements'] = $n;
            }
        } catch (\Throwable) {
            // no FunPay database here: nothing to rename
        }
        Audit::log('account_rename', ['id' => $userId, 'username' => $old], ['new' => $login, 'rows' => $rows]);
        Notifications::notify($userId, 'warn', 'urename.notify', ['old' => $old, 'new' => $login], '/settings');
        return ['old' => $old, 'new' => $login, 'rows' => $rows];
    }
}
