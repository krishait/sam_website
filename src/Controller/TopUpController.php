<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\FunPay;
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
            'history' => TopUp::history((string) $user['username']),
        ]);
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
            Session::flash('success', t('topup.credited', ['n' => number($r['coins'])]) . ($r['premium'] ? ' ' . t('topup.premium_bonus') : ''));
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

    public function paypalReturn(Request $request): void
    {
        try {
            $r = PayPal::capture(Auth::user(), $request->query('token'));
            Session::flash('success', t('topup.credited', ['n' => number($r['coins'])]) . ($r['premium'] ? ' ' . t('topup.premium_bonus') : ''));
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
