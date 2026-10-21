<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Core\ErrorHandler;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Core\View;
use Sam\Domain\Finance;
use Sam\Repo\InfoPages;

/** Rules / Privacy / About (own URL, or ?partial=1 for the modal) and the project finances page. */
final class InfoController
{
    public function show(Request $request, string $page): void
    {
        if (!in_array($page, InfoPages::PAGES, true)) {
            throw new HttpException(404);
        }
        $info = InfoPages::get($page);
        if ($request->query('partial') === '1') {
            echo View::partial('info_page', $info + ['page' => $page]);
            return;
        }
        render('info/show', ['title' => $info['title'], 'info' => $info, 'page' => $page]);
    }

    public function finance(Request $request): void
    {
        render('info/finance', ['title' => t('finance.title'), 'f' => Finance::stats()]);
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        render('admin/pages', ['title' => t('info.admin_title'), 'pages' => InfoPages::all(), 'fin' => Finance::settings()]);
    }

    public function adminSave(Request $request): void
    {
        try {
            InfoPages::save((array) ($_POST['page'] ?? []));
            Audit::log('info_pages', null, ['pages' => InfoPages::PAGES]);
            Session::flash('success', t('admin.done'));
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/pages');
    }

    public function adminFinance(Request $request): void
    {
        try {
            $bad = Finance::saveSettings($_POST);
            if ($bad) {
                Session::flash('error', t('admin.site_bad', ['fields' => implode(', ', array_map(static fn ($k) => t('finance.f_' . $k), $bad))]));
            } else {
                Audit::log('finance_settings', null, Finance::settings());
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/pages#finance');
    }
}
