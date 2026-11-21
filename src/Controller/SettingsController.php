<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Core\View;
use Sam\Domain\Account;
use Sam\Domain\AccountException;
use Sam\Domain\AvatarGallery;
use Sam\Security\Qr;
use Sam\Security\Totp;

final class SettingsController
{
    /** Pages the avatar dialog may send the player back to. */
    private const AVATAR_BACK = ['/settings', '/cabinet'];

    public function index(Request $request): void
    {
        $user = Auth::user();
        // The avatar dialog loads its tabs from here (?partial=avatars&av=stock|players|upload&ap=N).
        if ($request->query('partial') === 'avatars') {
            header('Cache-Control: no-store');
            echo View::partial('avatar_picker', AvatarGallery::pickerData($request->query('av'), (int) $request->query('ap'), (string) ($user['photo'] ?? '')) + ['back' => self::back($request)]);
            return;
        }
        $pendingSecret = Session::get('totp_setup');
        render('settings/index', [
            'title' => t('settings.title'),
            'user' => $user,
            'hasPassword' => Account::hasPassword($user),
            'avatar' => Account::avatarUrl($user['photo'] ?? null, (int) $user['id']),
            'totpSecret' => $pendingSecret,
            'totpQr' => $pendingSecret ? Qr::svg(Account::totpUri($user, $pendingSecret), 4) : null,
            'logins' => \Sam\Repo\UserRepo::recentLogins((int) $user['id'], 10),
            'sessions' => \Sam\Auth\Sessions::list((int) $user['id']),
            'sessionsOn' => \Sam\Auth\Sessions::ready(),
        ]);
    }

    /** POST /settings/sessions: end one session (id) or all the others (do=others). */
    public function sessions(Request $request): void
    {
        $uid = (int) Auth::id();
        if ($request->input('do') === 'others') {
            $n = \Sam\Auth\Sessions::endOthers($uid);
            Session::flash('success', t('sessions.ended_others', ['n' => $n]));
        } elseif (\Sam\Auth\Sessions::end($uid, (int) $request->input('id'))) {
            Session::flash('success', t('sessions.ended'));
        } else {
            Session::flash('error', t('sessions.not_found'));
        }
        redirect('/settings#sessions');
    }

    public function profile(Request $request): void
    {
        $this->run(function () use ($request): void {
            Account::updateProfile(Auth::user(), $request->input('display_name'), $request->input('notify') === '1');
            \Sam\Domain\ChatMail::set((int) Auth::id(), $request->input('chat_mail') === '1'); // e-mail about new chat messages
        }, 'settings.saved', '#profile');
    }

    /** POST /settings/email: a new e-mail (with the password, when the account has one): a link goes to the new address. */
    public function email(Request $request): void
    {
        $this->run(function () use ($request): void {
            $this->requirePassword($request);
            \Sam\Domain\EmailChange::request(Auth::user(), $request->input('email'));
        }, 'emailchg.sent', '#email');
    }

    /** GET /settings/email/confirm?token=…: the link from the letter (works signed in or not). */
    public function emailConfirm(Request $request): void
    {
        try {
            $r = \Sam\Domain\EmailChange::confirm($request->query('token'));
            Session::flash('success', t('emailchg.done', ['email' => $r['new']]));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        }
        redirect(Auth::check() ? '/settings#email' : '/login');
    }

    public function password(Request $request): void
    {
        $this->run(function () use ($request): void {
            Account::changePassword(Auth::user(), $request->raw('current'), $request->raw('new'), $request->raw('confirm'));
            Session::regenerate();
        }, 'settings.password_changed', '#password');
    }

    public function avatar(Request $request): void
    {
        $back = self::back($request);
        try {
            Account::saveAvatar(Auth::user(), $_FILES['avatar'] ?? []);
            Session::flash('success', t('settings.avatar_saved'));
            redirect($back);
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
            redirect($back . '?pick=1&av=upload');
        }
    }

    /** A picture from the dialog. JSON for the page script (the avatar is swapped in place), a redirect otherwise. */
    public function pickAvatar(Request $request): void
    {
        $error = null;
        try {
            Account::pickAvatar(Auth::user(), $request->input('choice'));
        } catch (AccountException $e) {
            $error = t('account.err_' . $e->getMessage());
        }
        if ($request->wantsJson()) {
            $user = Auth::user();
            json_response($error === null
                ? ['ok' => true, 'url' => Account::avatarOrDefault(\Sam\Repo\UserRepo::find((int) $user['id']) ?? $user), 'message' => t('settings.avatar_saved')]
                : ['ok' => false, 'error' => $error]);
            return;
        }
        Session::flash($error === null ? 'success' : 'error', $error ?? t('settings.avatar_saved'));
        redirect(self::back($request));
    }

    private static function back(Request $request): string
    {
        $back = $request->input('back') ?: $request->query('back');
        return in_array($back, self::AVATAR_BACK, true) ? $back : '/settings';
    }

    // ---- two-factor ----

    public function twoFactorEmail(Request $request): void
    {
        $this->run(function () use ($request): void {
            $this->requirePassword($request);
            Account::setTwoFactor(Auth::user(), 1, null);
        }, 'settings.2fa_email_on', '#security');
    }

    public function totpStart(Request $request): void
    {
        $this->run(function () use ($request): void {
            $this->requirePassword($request);
            Session::put('totp_setup', Account::newTotpSecret());
        }, null, '#security');
    }

    public function totpConfirm(Request $request): void
    {
        $secret = Session::get('totp_setup');
        $this->run(function () use ($request, $secret): void {
            if (!$secret || !Totp::verify($secret, preg_replace('/\D/', '', $request->input('code')) ?? '')) {
                throw new AccountException('totp_code');
            }
            Account::setTwoFactor(Auth::user(), 2, $secret);
            Session::forget('totp_setup');
        }, 'settings.2fa_totp_on', '#security');
    }

    public function totpCancel(Request $request): void
    {
        Session::forget('totp_setup');
        redirect('/settings#security');
    }

    public function twoFactorOff(Request $request): void
    {
        $this->run(function () use ($request): void {
            $this->requirePassword($request);
            Account::setTwoFactor(Auth::user(), 0, null);
        }, 'settings.2fa_off', '#security');
    }

    private function requirePassword(Request $request): void
    {
        $user = Auth::user();
        if (Account::hasPassword($user) && !Account::checkPassword($user, $request->raw('password'))) {
            throw new AccountException('wrong_password');
        }
    }

    private function run(callable $fn, ?string $successKey, string $anchor): never
    {
        try {
            $fn();
            if ($successKey !== null) {
                Session::flash('success', t($successKey));
            }
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        }
        redirect('/settings' . $anchor);
    }
}
