<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\ReferralException;
use Sam\Domain\Referrals;
use Sam\Repo\BalanceException;

/** Referrals: /r/{code} (the invitation link), cabinet → Запроси друга, Admin → Запрошення. */
final class ReferralController
{
    public function link(Request $request, string $code): void
    {
        if (!Auth::check() && Referrals::enabled()) {
            Referrals::remember($request, $code);
        }
        redirect(Auth::check() ? '/cabinet' : '/register');
    }

    public function index(Request $request): void
    {
        $on = Referrals::enabled();
        render('cabinet/referrals', [
            'title' => t('ref.title'),
            'on' => $on,
            'r' => $on ? Referrals::overview(Auth::user()) : null,
            'settings' => Referrals::settings(),
            'base' => rtrim((string) \Sam\Core\Config::get('app.url', ''), '/'),
        ]);
    }

    public function claim(Request $request): void
    {
        try {
            $rewards = Referrals::claim(Auth::user(), (int) $request->input('friend'));
            Session::flash('success', t('ref.claimed', ['reward' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards))]));
        } catch (ReferralException $e) {
            $s = Referrals::settings();
            Session::flash('error', t('ref.err_' . $e->getMessage(), ['n' => $s['level'], 'm' => $s['monthly']]));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/cabinet/referrals');
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        render('admin/referrals', [
            'title' => t('ref.admin_title'),
            'settings' => Referrals::settings(),
            'ready' => Referrals::ready(),
            'list' => Referrals::list(),
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            if ($request->input('suspicious') !== '') {
                Referrals::setSuspicious((int) $request->input('friend'), $request->input('suspicious') === '1');
                Audit::log('referral_suspicious', null, ['friend' => (int) $request->input('friend'), 'on' => $request->input('suspicious') === '1']);
                redirect('/admin/referrals#list');
                return;
            }
            $bad = Referrals::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = Referrals::settings();
                Audit::log('referrals', null, ['on' => $s['on'], 'level' => $s['level'], 'monthly' => $s['monthly']]);
                Session::flash('success', t('ref.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/referrals');
    }
}
