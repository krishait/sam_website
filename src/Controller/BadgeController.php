<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\Badges;

/** Badges: cabinet → Значки (earned and locked with progress) and Admin → Значки (on / off, a reward per badge). */
final class BadgeController
{
    public function index(Request $request): void
    {
        $on = Badges::enabled();
        if ($on) {
            Badges::sync(Auth::user());
        }
        render('cabinet/badges', [
            'title' => t('badge.title'),
            'on' => $on,
            'badges' => $on ? Badges::overview(Auth::user()) : [],
        ]);
    }

    public function admin(Request $request): void
    {
        render('admin/badges', [
            'title' => t('badge.admin_title'),
            'settings' => Badges::settings(),
            'ready' => Badges::ready(),
            'counts' => Badges::ready() ? array_column(\Sam\Core\Db::get()->all('SELECT badge, COUNT(*) AS n FROM user_badges GROUP BY badge'), 'n', 'badge') : [],
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = Badges::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                Audit::log('badges', null, ['on' => Badges::settings()['on'], 'badges' => Badges::active()]);
                Session::flash('success', t('badge.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/badges');
    }
}
