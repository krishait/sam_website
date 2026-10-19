<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Core\View;
use Sam\Domain\Account;
use Sam\Domain\AccountException;
use Sam\Mail\Mailer;
use Sam\Security\RateLimiter;

final class PasswordResetController
{
    public function showForgot(Request $request): void
    {
        render('auth/forgot', ['title' => t('reset.title')]);
    }

    public function forgot(Request $request): void
    {
        $limiter = new RateLimiter(5, 60);
        $key = 'forgot:' . $request->ip();
        if ($limiter->tooMany($key)) {
            Session::flash('error', t('reset.too_many'));
            redirect('/forgot');
        }
        $limiter->hit($key);

        $email = $request->input('email');
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $r = Account::startReset($email);
            if ($r !== null) {
                Mailer::send(
                    (string) $r['user']['email'],
                    t('mail.reset_subject'),
                    View::render('mail/reset', ['username' => $r['user']['username'], 'link' => url('/reset?token=' . $r['token'])], 'mail/layout')
                );
            }
        }
        // Same answer whether the e-mail exists or not.
        Session::flash('success', t('reset.sent'));
        redirect('/login');
    }

    public function showReset(Request $request): void
    {
        $token = $request->query('token');
        if (Account::userForResetToken($token) === null) {
            Session::flash('error', t('account.err_reset_invalid'));
            redirect('/forgot');
        }
        render('auth/reset', ['title' => t('reset.new_title'), 'token' => $token]);
    }

    public function reset(Request $request): void
    {
        $token = $request->input('token');
        try {
            Account::finishReset($token, $request->raw('password'), $request->raw('password_confirm'));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
            redirect($e->getMessage() === 'reset_invalid' ? '/forgot' : '/reset?token=' . rawurlencode($token));
        }
        Session::flash('success', t('reset.done'));
        redirect('/login');
    }
}
