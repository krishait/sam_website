<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Admin\ModPerms;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;

/** Admin → Права модераторів (admins only): which admin sections moderators may manage. */
final class ModPermController
{
    public function admin(Request $request): void
    {
        render('admin/mod_perms', ['title' => t('modperm.title'), 'perms' => ModPerms::all()]);
    }

    public function save(Request $request): void
    {
        try {
            $before = ModPerms::all();
            $after = ModPerms::save((array) ($_POST['perm'] ?? []));
            Audit::log('mod_perms', null, ['on' => array_keys(array_filter($after)),
                'changed' => array_keys(array_diff_assoc(array_map('intval', $after), array_map('intval', $before)))]);
            Session::flash('success', t('modperm.saved'));
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/mod-perms');
    }
}
