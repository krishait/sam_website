<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Lang;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Core\View;
use Sam\Mail\Mailer;
use Sam\Repo\UserRepo;
use Sam\Security\RateLimiter;
use Sam\Security\Totp;

final class AuthController
{
    private const TWO_FA_TTL = 600;      // pending 2FA login lives 10 minutes
    private const TWO_FA_MAX_TRIES = 5;

    // ---------- Login ----------

    public function showLogin(Request $request): void
    {
        // Old game clients open /login?AccountID=..&token=.. from the cabinet button.
        if ($request->query('token') !== '' && $request->query('AccountID') !== '') {
            redirect('/game/sso?' . http_build_query(['AccountID' => $request->query('AccountID'), 'token' => $request->query('token')]));
        }
        render('auth/login', ['title' => t('auth.login_title')]);
    }

    public function login(Request $request): void
    {
        $login = $request->input('login');
        $result = Auth::attempt($login, $request->raw('password'), $request);
        $remember = $request->input('remember') === '1';

        switch ($result['status']) {
            case Auth::OK:
                Auth::login($result['user'], $remember, $request);
                redirect(Session::pull('intended', '/cabinet'));

            case Auth::NEEDS_2FA:
                $this->startTwoFactor($result['user'], $remember);
                redirect('/login/2fa');

            case Auth::LOCKED:
                $error = t('auth.locked');
                break;
            case Auth::BANNED:
                $error = $result['until'] ? t('auth.banned_until', ['date' => $result['until']]) : t('auth.banned');
                break;
            case Auth::FROZEN:
                $error = t('auth.frozen');
                break;
            default:
                $error = t('auth.invalid');
        }

        Session::flash('error', $error);
        Session::withOld(['login' => $login]);
        redirect('/login');
    }

    public function logout(Request $request): void
    {
        Auth::logout();
        redirect('/');
    }

    // ---------- Two-factor ----------

    public function showTwoFactor(Request $request): void
    {
        $pending = $this->pendingTwoFactor();
        render('auth/two_factor', ['title' => t('auth.2fa_title'), 'method' => $pending['method']]);
    }

    public function verifyTwoFactor(Request $request): void
    {
        $pending = $this->pendingTwoFactor();
        $user = UserRepo::find($pending['uid']);
        $code = preg_replace('/\D/', '', $request->input('code')) ?? '';

        $ok = false;
        if ($user !== null) {
            if ($pending['method'] === 'totp') {
                $ok = Totp::verify((string) $user['two_factor_secret'], $code);
            } else {
                $expires = strtotime((string) $user['two_factor_expiry']);
                $ok = $code !== '' && $expires !== false && $expires > time()
                    && hash_equals((string) $user['two_factor_code'], $code);
                if ($ok) {
                    UserRepo::clearTwoFactorCode((int) $user['id']);
                }
            }
        }

        if (!$ok) {
            $pending['tries']++;
            if ($pending['tries'] >= self::TWO_FA_MAX_TRIES) {
                Session::forget('2fa');
                Session::flash('error', t('auth.2fa_too_many'));
                redirect('/login');
            }
            Session::put('2fa', $pending);
            Session::flash('error', t('auth.2fa_invalid'));
            redirect('/login/2fa');
        }

        Session::forget('2fa');
        Auth::login($user, $pending['remember'], $request);
        redirect(Session::pull('intended', '/cabinet'));
    }

    public function startTwoFactor(array $user, bool $remember): void
    {
        $method = (int) $user['two_factor_method'] === 2 ? 'totp' : 'email';
        Session::put('2fa', [
            'uid' => (int) $user['id'],
            'method' => $method,
            'remember' => $remember,
            'at' => time(),
            'tries' => 0,
        ]);

        if ($method === 'email') {
            $code = (string) random_int(100000, 999999);
            UserRepo::setTwoFactorCode((int) $user['id'], $code, self::TWO_FA_TTL);
            Mailer::send(
                (string) $user['email'],
                t('mail.2fa_subject'),
                View::render('mail/two_factor', ['code' => $code, 'username' => $user['username']], 'mail/layout')
            );
        }
    }

    /** @return array{uid: int, method: string, remember: bool, at: int, tries: int} */
    private function pendingTwoFactor(): array
    {
        $pending = Session::get('2fa');
        if (!is_array($pending) || time() - (int) $pending['at'] > self::TWO_FA_TTL) {
            Session::forget('2fa');
            redirect('/login');
        }
        return $pending;
    }

    // ---------- Registration ----------

    public function showRegister(Request $request): void
    {
        render('auth/register', ['title' => t('auth.register_title')]);
    }

    public function register(Request $request): void
    {
        $username = $request->input('username');
        $email = mb_strtolower($request->input('email'));
        $password = $request->raw('password');
        $confirm = $request->raw('password_confirm');
        Session::withOld(['username' => $username, 'email' => $email]);

        // Bots fill every field; people never see this one.
        if ($request->input('website') !== '') {
            redirect('/register');
        }

        $limiter = new RateLimiter(3, 60);
        $key = 'reg:' . $request->ip();
        if ($limiter->tooMany($key)) {
            $this->fail(t('auth.register_limit'));
        }

        $error = $this->validateRegistration($username, $email, $password, $confirm, $request->input('rules') === '1');
        if ($error !== null) {
            $this->fail($error);
        }

        $needsVerification = (bool) Config::get('security.require_email_verification', true);
        $token = $needsVerification ? bin2hex(random_bytes(32)) : null;
        $id = UserRepo::create($username, $email, Auth::hashPassword($password), Lang::locale(), !$needsVerification, $token);
        \Sam\Domain\Referrals::attach($id, $request); // registered through a friend's invitation link
        $limiter->hit($key);

        if ($token !== null) {
            $this->sendVerificationMail($email, $username, $token);
        }

        $user = UserRepo::find($id);
        Auth::login($user, false, $request);
        Session::flash('success', $needsVerification ? t('auth.register_ok_verify') : t('auth.register_ok'));
        redirect('/cabinet');
    }

    private function validateRegistration(string $username, string $email, string $password, string $confirm, bool $rules): ?string
    {
        if ($username === '' || $email === '' || $password === '') {
            return t('auth.fields_required');
        }
        if (!preg_match('/^[A-Za-z0-9_-]{3,20}$/', $username)) {
            return t('auth.username_rules');
        }
        foreach ($this->bannedWords() as $word) {
            if ($word !== '' && stripos($username, $word) !== false) {
                return t('auth.username_reserved');
            }
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 50) {
            return t('auth.email_invalid');
        }
        if (strlen($password) < 8 || strlen($password) > 72) {
            return t('auth.password_rules');
        }
        if (!hash_equals($password, $confirm)) {
            return t('auth.password_mismatch');
        }
        if (!$rules) {
            return t('auth.rules_required');
        }
        if (UserRepo::usernameTaken($username)) {
            return t('auth.username_taken');
        }
        if (UserRepo::emailTaken($email)) {
            return t('auth.email_taken');
        }
        return null;
    }

    /** @return list<string> */
    private function bannedWords(): array
    {
        $file = BASE_PATH . '/config/banned_words.json';
        if (!is_file($file)) {
            return [];
        }
        $json = json_decode((string) file_get_contents($file), true);
        return is_array($json['bannedWords'] ?? null) ? array_map('strval', $json['bannedWords']) : [];
    }

    private function fail(string $message): never
    {
        Session::flash('error', $message);
        redirect('/register');
    }

    // ---------- E-mail verification ----------

    public function verifyEmail(Request $request): void
    {
        $token = $request->query('token');
        $ok = preg_match('/^[a-f0-9]{64}$/', $token) === 1 && UserRepo::verifyByToken($token);
        Session::flash($ok ? 'success' : 'error', $ok ? t('auth.verify_ok') : t('auth.verify_bad'));
        redirect(Auth::check() ? '/cabinet' : '/login');
    }

    public function resendVerification(Request $request): void
    {
        $user = Auth::user();
        if ((int) $user['verified'] === 1) {
            redirect('/cabinet');
        }

        $limiter = new RateLimiter(3, 60);
        $key = 'mail:' . $user['id'];
        if ($limiter->tooMany($key)) {
            Session::flash('error', t('auth.resend_limit'));
            redirect('/cabinet');
        }
        $limiter->hit($key);

        $token = bin2hex(random_bytes(32));
        UserRepo::setVerifyToken((int) $user['id'], $token);
        $this->sendVerificationMail((string) $user['email'], (string) $user['username'], $token);
        Session::flash('success', t('auth.resend_ok'));
        redirect('/cabinet');
    }

    private function sendVerificationMail(string $email, string $username, string $token): void
    {
        Mailer::send(
            $email,
            t('mail.verify_subject'),
            View::render('mail/verify', ['username' => $username, 'link' => url('/verify?token=' . $token)], 'mail/layout')
        );
    }
}
