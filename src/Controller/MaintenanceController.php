<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\AccountDeletion;
use Sam\Admin\SiteWipe;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;

/** Admin → Обслуговування (what a fresh start would clear, deleted accounts) and Admin → player → «Видалити акаунт». */
final class MaintenanceController
{
    public function page(Request $request): void
    {
        $preset = SiteWipe::DEFAULT_PRESET; // the one chosen for the fresh start; the others only from the command line
        render('admin/maintenance', [
            'title' => t('maint.title'),
            'preset' => $preset,
            'plan' => SiteWipe::plan($preset),
            'allowed' => SiteWipe::allowed(),
            'phrase' => SiteWipe::phrase(),
            'deleted' => AccountDeletion::recent(50),
            'deleteReady' => AccountDeletion::ready(),
        ]);
    }

    /** POST /admin/users/{id}/rename: the new login (Admin\AccountRename). */
    public function renameAccount(Request $request, string $id): void
    {
        $userId = (int) $id;
        try {
            $r = \Sam\Admin\AccountRename::rename($userId, $request->input('login'));
            Session::flash('success', t('urename.done', ['old' => $r['old'], 'new' => $r['new'], 'n' => array_sum($r['rows'])]));
        } catch (\Sam\Admin\AccountDeletionException $e) {
            Session::flash('error', t('urename.err_' . $e->getMessage()));
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/users/' . $userId);
    }

    /** POST /admin/users/{id}/delete: confirm = the login or id typed again, reason. */
    public function deleteAccount(Request $request, string $id): void
    {
        $userId = (int) $id;
        try {
            $r = AccountDeletion::delete($userId, $request->input('confirm'), $request->input('reason'));
            Session::flash('success', t('udel.done', ['name' => $r['username'], 'n' => array_sum($r['rows'])]));
        } catch (\Sam\Admin\AccountDeletionException $e) {
            Session::flash('error', t('udel.err_' . $e->getMessage()));
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/users/' . $userId);
    }
}
