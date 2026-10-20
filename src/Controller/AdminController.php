<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Admin\ShopAdmin;
use Sam\Admin\UserAdmin;
use Sam\Auth\Auth;
use Sam\Core\Db;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\AccountException;
use Sam\Game\Iweb;
use Sam\Repo\BalanceException;
use Sam\Repo\BalanceRepo;
use Sam\Repo\NewsRepo;
use Sam\Repo\ShopRepo;

/** /admin/* - guarded by 'staff' (admins + moderators) or 'admin' in routes.php. */
final class AdminController
{
    public function dashboard(Request $request): void
    {
        $db = Db::get();
        render('admin/dashboard', [
            'title' => t('admin.title'),
            'stats' => [
                'users' => (int) $db->value('SELECT COUNT(*) FROM user'),
                'new_today' => (int) $db->value('SELECT COUNT(*) FROM user WHERE trn_date >= CURDATE()'),
                'active_today' => (int) $db->value('SELECT COUNT(DISTINCT user_id) FROM login_history WHERE login_time >= CURDATE()'),
                'banned' => (int) $db->value('SELECT COUNT(*) FROM user WHERE ban = 1 AND (ban_until IS NULL OR ban_until > NOW())'),
                'coins_7d' => (int) $db->value("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE action IN ('funpay_claim', 'paypal_topup') AND created_at >= NOW() - INTERVAL 7 DAY"),
                'stuck' => count(ShopAdmin::stuckDeliveries()),
            ],
            'audit' => Audit::recent(15),
        ]);
    }

    // ---------- users ----------

    public function users(Request $request): void
    {
        $q = mb_substr($request->query('q'), 0, 60);
        render('admin/users', ['title' => t('admin.users'), 'q' => $q, 'users' => UserAdmin::search($q)]);
    }

    public function user(Request $request, string $id): void
    {
        $u = ctype_digit($id) ? UserAdmin::find((int) $id) : null;
        if ($u === null) {
            throw new HttpException(404);
        }
        render('admin/user', ['title' => $u['username'], 'u' => $u, 'd' => UserAdmin::dossier($u), 'isAdmin' => $this->isAdmin()]);
    }

    public function userAction(Request $request, string $id): void
    {
        $u = ctype_digit($id) ? UserAdmin::find((int) $id) : null;
        if ($u === null) {
            throw new HttpException(404);
        }
        $op = $request->input('op');
        $hours = (int) $request->input('hours');
        $reason = mb_substr($request->input('reason'), 0, 255);
        try {
            match ($op) {
                'ban' => UserAdmin::ban($u, $hours, $reason),
                'unban' => UserAdmin::unban($u),
                'chatban' => UserAdmin::chatBan($u, $hours, $reason),
                'chatunban' => UserAdmin::chatUnban($u),
                'balance' => UserAdmin::changeBalance($u, in_array($request->input('currency'), BalanceRepo::CURRENCIES, true) ? $request->input('currency') : 'goldcoins', (int) $request->input('amount'), $request->input('kind'), $reason),
                'premium' => UserAdmin::setPremium($u, (int) $request->input('days')),
                'cases' => UserAdmin::changeCases($u, $request->input('case_type'), (int) $request->input('delta')),
                'role' => UserAdmin::setRole($u, (int) $request->input('usertype')),
                'verify' => UserAdmin::verifyEmail($u),
                'reset2fa' => UserAdmin::resetTwoFactor($u),
                default => throw new AccountException('admin_unknown'),
            };
            Session::flash('success', t('admin.done'));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (BalanceException $e) {
            Session::flash('error', t('balance.' . $e->getMessage()));
        }
        redirect('/admin/users/' . (int) $u['id']);
    }

    public function massCases(Request $request): void
    {
        try {
            if ($request->input('confirm') !== 'YES') {
                throw new AccountException('admin_confirm');
            }
            $n = UserAdmin::massCases($request->input('case_type'), (int) $request->input('count'));
            Session::flash('success', t('admin.mass_done', ['n' => $n]));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        }
        redirect('/admin');
    }

    // ---------- news ----------

    public function news(Request $request): void
    {
        render('admin/news', ['title' => t('admin.news'), 'posts' => NewsRepo::page(1, 100)]);
    }

    public function newsEdit(Request $request, string $id): void
    {
        $post = $id === 'new' ? ['id' => null, 'title' => '', 'content' => ''] : (ctype_digit($id) ? NewsRepo::find((int) $id) : null);
        if ($post === null) {
            throw new HttpException(404);
        }
        render('admin/news_edit', ['title' => t('admin.news'), 'post' => $post]);
    }

    public function newsSave(Request $request): void
    {
        $id = (int) $request->input('id');
        $title = mb_substr($request->input('title'), 0, 255);
        $html = $request->raw('content');
        if ($title === '' || trim(strip_tags($html)) === '') {
            Session::flash('error', t('admin.news_empty'));
            redirect('/admin/news/' . ($id ?: 'new'));
        }
        if ($id > 0) {
            NewsRepo::update($id, $title, $html);
            Audit::log('news_update', null, ['post' => $id, 'title' => $title]);
        } else {
            $id = NewsRepo::create($title, $html, (string) Auth::user()['username']);
            Audit::log('news_create', null, ['post' => $id, 'title' => $title]);
        }
        Session::flash('success', t('admin.done'));
        redirect('/admin/news');
    }

    public function newsDelete(Request $request): void
    {
        $id = (int) $request->input('id');
        NewsRepo::delete($id);
        Audit::log('news_delete', null, ['post' => $id]);
        Session::flash('success', t('admin.done'));
        redirect('/admin/news');
    }

    // ---------- shop ----------

    public function shop(Request $request): void
    {
        $cat = in_array($request->query('cat'), ShopRepo::CATEGORIES, true) ? $request->query('cat') : '';
        $q = mb_substr($request->query('q'), 0, 50);
        render('admin/shop', ['title' => t('admin.shop'), 'items' => ShopAdmin::items($q, $cat), 'cat' => $cat, 'q' => $q]);
    }

    public function shopEdit(Request $request, string $id): void
    {
        $item = $id === 'new' ? null : (ctype_digit($id) ? ShopAdmin::find((int) $id) : null);
        if ($id !== 'new' && $item === null) {
            throw new HttpException(404);
        }
        render('admin/shop_edit', ['title' => t('admin.shop'), 'item' => $item, 'icons' => ShopRepo::allIcons()]);
    }

    public function shopSave(Request $request): void
    {
        $id = (int) $request->input('id');
        try {
            $id = ShopAdmin::save($id > 0 ? $id : null, $_POST);
            Session::flash('success', t('admin.done'));
            redirect('/admin/shop/' . $id);
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
            redirect('/admin/shop/' . ($id > 0 ? $id : 'new'));
        }
    }

    // ---------- deliveries / in-game mail ----------

    public function deliveries(Request $request): void
    {
        render('admin/deliveries', ['title' => t('admin.deliveries'), 'rows' => ShopAdmin::stuckDeliveries()]);
    }

    public function resolveDelivery(Request $request): void
    {
        try {
            ShopAdmin::resolveDelivery((int) $request->input('log'), $request->input('decision') === 'return' ? 'return' : 'delivered');
            Session::flash('success', t('admin.done'));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        }
        redirect('/admin/deliveries');
    }

    public function mail(Request $request): void
    {
        render('admin/mail', ['title' => t('admin.mail')]);
    }

    public function mailSend(Request $request): void
    {
        try {
            $r = ShopAdmin::mailItem(
                $request->input('character'),
                $request->input('itemid'),
                (int) $request->input('count'),
                mb_substr($request->input('mail_title') ?: 'Sword and Magic', 0, 60),
                mb_substr($request->input('mail_text') ?: 'Gift from the administration', 0, 300)
            );
            Session::flash($r['status'] === Iweb::OK ? 'success' : 'error', t('admin.mail_result', ['s' => $r['status'], 'name' => $r['character']['HostPlayerName']]));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (\InvalidArgumentException) {
            Session::flash('error', t('account.err_admin_item'));
        }
        redirect('/admin/mail');
    }

    public function audit(Request $request): void
    {
        render('admin/audit', ['title' => t('admin.audit'), 'rows' => Audit::recent(300)]);
    }

    private function isAdmin(): bool
    {
        return (int) Auth::user()['usertype'] === 2;
    }
}
