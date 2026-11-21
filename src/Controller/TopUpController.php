<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\FunPay;
use Sam\Domain\Monobank;
use Sam\Domain\Giveaway;
use Sam\Domain\PaymentException;
use Sam\Domain\PayPal;
use Sam\Domain\TopUp;
use Sam\Repo\BalanceException;

final class TopUpController
{
    public function index(Request $request): void
    {
        $user = Auth::user();
        $funpayOn = (bool) Config::get('topup.funpay.enabled', false);
        if ($request->query('cancelled') === '1') {
            Session::flash('warn', t('topup.paypal_cancelled'));
            redirect('/topup');
        }
        try {
            Giveaway::processDue();
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e); // never break the page because of the giveaway
        }
        $giveaway = Giveaway::active();
        render('topup/index', [
            'giveaway' => $giveaway,
            'gw' => $giveaway ? Giveaway::forUser($giveaway, (int) $user['id']) : null,
            'lastWinners' => Giveaway::lastWinners(),
            'title' => t('topup.title'),
            'funpayOn' => $funpayOn,
            'agreed' => FunPay::hasAgreed((int) $user['id']),
            'paypalOn' => PayPal::enabled(),
            'monoOn' => Monobank::enabled(),
            'monoCode' => Monobank::codeFor((int) $user['id']),
            'history' => TopUp::history((string) $user['username']),
            'x2' => TopUp::x2(),
            'firstOffer' => \Sam\Domain\FirstTopUp::eligible((int) $user['id']) ? \Sam\Domain\FirstTopUp::settings() : null,
        ]);
    }

    /** " Подарунок за перше поповнення: +N GC, …" for the success message ('' when not given). */
    private static function firstText(array $r): string
    {
        $f = $r['first'] ?? ['coins' => 0, 'rewards' => []];
        $parts = $f['coins'] > 0 ? ['+' . number($f['coins']) . ' GC'] : [];
        foreach ($f['rewards'] as $rw) {
            $parts[] = BattlePassController::rewardLabel($rw);
        }
        return $parts ? ' ' . t('first.credited', ['list' => implode(', ', $parts)]) : '';
    }

    public function agree(Request $request): void
    {
        if ($request->input('agree') === '1') {
            FunPay::agree((int) Auth::id(), (string) Auth::user()['username']);
        }
        redirect('/topup#methods');
    }

    public function funpay(Request $request): void
    {
        try {
            $r = FunPay::claim(Auth::user(), $request->input('order_id'));
            Session::flash('success', t('topup.credited', ['n' => number($r['coins'])]) . (($r['bonus'] ?? 0) > 0 ? ' ' . t('topup.bonus_credited', ['n' => number($r['bonus'])]) : '') . ($r['premium'] ? ' ' . t('topup.premium_bonus') : '') . self::firstText($r));
        } catch (PaymentException $e) {
            Session::withOld(['order_id' => $request->input('order_id')]);
            Session::flash('error', t('topup.err_' . $e->getMessage(), $e->params));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/topup#funpay');
    }

    public function paypalCreate(Request $request): void
    {
        if (!FunPay::hasAgreed((int) Auth::id())) {
            Session::flash('error', t('topup.err_agree_first'));
            redirect('/topup#rules');
        }
        try {
            redirect_external(PayPal::create(Auth::user(), (int) $request->input('coins')));
        } catch (PaymentException $e) {
            Session::flash('error', t('topup.err_' . $e->getMessage(), $e->params));
            redirect('/topup#paypal');
        }
    }

    /** "I have paid": reads the jar now (at most once a minute for everyone) and says what was credited to this player. */
    public function monobankCheck(Request $request): void
    {
        if (!Monobank::enabled()) {
            Session::flash('error', t('topup.err_method_off'));
            redirect('/topup');
        }
        $user = Auth::user();
        $sum = static fn () => (int) Db::get()->value("SELECT COALESCE(SUM(amount), 0) FROM payments WHERE user_id = ? AND action = 'monobank_jar'", [(int) $user['id']]);
        $before = $sum();
        $r = Monobank::sync();
        $got = $sum() - $before;
        if ($got > 0) {
            Session::flash('success', t('topup.credited', ['n' => number($got)]));
        } else {
            Session::flash('warn', $r['ran'] ? t('topup.mono_not_yet') : t('topup.mono_wait'));
        }
        redirect('/topup#monobank');
    }

    /** Monobank calls this on every new transaction. Nothing from the request is used: it only wakes the sync. */
    public function monobankWebhook(Request $request): void
    {
        if ($request->method === 'POST' && Monobank::enabled()) {
            Monobank::sync();
        }
        header('Content-Type: text/plain');
        echo 'ok';
    }

    public function paypalReturn(Request $request): void
    {
        try {
            $r = PayPal::capture(Auth::user(), $request->query('token'));
            Session::flash('success', t('topup.credited', ['n' => number($r['coins'])]) . (($r['bonus'] ?? 0) > 0 ? ' ' . t('topup.bonus_credited', ['n' => number($r['bonus'])]) : '') . ($r['premium'] ? ' ' . t('topup.premium_bonus') : '') . self::firstText($r));
        } catch (PaymentException $e) {
            Session::flash('error', t('topup.err_' . $e->getMessage(), $e->params));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/topup');
    }

    /** Local fake of the PayPal approval page (only with topup.paypal.mode = mock and app.debug). */
    public function paypalMock(Request $request): void
    {
        if (Config::get('topup.paypal.mode') !== 'mock' || !Config::get('app.debug')) {
            throw new HttpException(404);
        }
        $token = $request->query('token') ?: $request->input('token');
        $pending = Session::get('paypal', [])[$token] ?? null;
        if ($pending === null) {
            throw new HttpException(404);
        }
        if ($request->method === 'POST') {
            if ($request->input('decision') === 'approve') {
                Session::put('paypal_mock_approved:' . $token, true);
                redirect('/topup/paypal/return?token=' . rawurlencode($token));
            }
            redirect('/topup?cancelled=1');
        }
        render('topup/paypal_mock', ['title' => 'PayPal (test)', 'token' => $token, 'pending' => $pending]);
    }
}
