<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Auth\Social;
use Sam\Auth\SocialException;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;

final class SocialController
{
    public function start(Request $request, string $provider): void
    {
        if (!Social::enabled($provider)) {
            throw new HttpException(404);
        }
        Session::pull('game_login'); // a normal site login, not the end of an abandoned game sign-in
        redirect_external($provider === 'google' ? Social::googleAuthUrl() : Social::telegramAuthUrl());
    }

    public function googleCallback(Request $request): void
    {
        // Sign-in started from the game client (GameLoginController::google).
        $gameRequest = GameLoginController::pendingFromSession();
        if ($request->query('error') !== '') {
            if ($gameRequest !== null) {
                GameLoginController::finishSocial($gameRequest, 'google', null, 'cancelled');
            }
            $this->fail('cancelled');
        }
        try {
            $profile = Social::googleProfile($request->query('state'), $request->query('code'));
        } catch (SocialException $e) {
            if ($gameRequest !== null) {
                GameLoginController::finishSocial($gameRequest, 'google', null, $e->getMessage());
            }
            $this->fail($e->getMessage());
        }
        if ($gameRequest !== null) {
            GameLoginController::finishSocial($gameRequest, 'google', $profile, '');
        }
        $this->finish('google', $profile, $request);
    }

    /**
     * GET /auth/telegram/relay?to=<one of app.domains>&state=<that domain's state> on the main domain: Telegram sign-in
     * for the site's other domains (one bot = one domain). See Social::telegramRelayStart.
     */
    public function telegramRelay(Request $request): void
    {
        if (!Social::enabled('telegram')) {
            throw new HttpException(404);
        }
        try {
            redirect_external(Social::telegramRelayStart($request->query('to'), $request->query('state')));
        } catch (SocialException $e) {
            $this->fail($e->getMessage());
        }
    }

    /** GET /auth/telegram/relay/back?r=…: Telegram came back to the main domain; the page sends the data on (app.js). */
    public function telegramRelayBack(Request $request): void
    {
        $to = Social::telegramRelayBack($request->query('r'));
        if ($to === null) {
            $this->fail('state');
        }
        render('auth/telegram_relay', ['title' => 'Telegram', 'to' => $to]);
    }

    /** Telegram puts the signed data into the URL fragment, which only the browser can read. */
    public function telegramCallback(Request $request): void
    {
        render('auth/telegram_callback', ['title' => 'Telegram', 'state' => $request->query('state')]);
    }

    public function telegramVerify(Request $request): void
    {
        // Sign-in started from the game client (GameLoginController::social).
        $gameRequest = GameLoginController::pendingFromSession();
        try {
            Social::checkTelegramState($request->input('state'));
            $json = json_decode((string) base64_decode(strtr($request->input('payload'), '-_', '+/'), true), true);
            if (!is_array($json)) {
                throw new SocialException('failed');
            }
            $profile = Social::telegramProfile(array_map('strval', array_filter($json, 'is_scalar')));
        } catch (SocialException $e) {
            if ($gameRequest !== null) {
                GameLoginController::finishSocial($gameRequest, 'telegram', null, $e->getMessage());
            }
            $this->fail($e->getMessage());
        }
        if ($gameRequest !== null) {
            GameLoginController::finishSocial($gameRequest, 'telegram', $profile, '');
        }
        $this->finish('telegram', $profile, $request);
    }

    public function unlink(Request $request, string $provider): void
    {
        if (!in_array($provider, Social::PROVIDERS, true)) {
            throw new HttpException(404);
        }
        $ok = Social::unlink(Auth::user(), $provider);
        Session::flash($ok ? 'success' : 'error', $ok ? t('social.unlinked') : t('social.err_last_method'));
        redirect('/settings#social');
    }

    /** Local stand-in for the Google / Telegram pages (social.mock + app.debug only). */
    public function mock(Request $request, string $provider): void
    {
        if (!Social::mock() || !in_array($provider, Social::PROVIDERS, true)) {
            throw new HttpException(404);
        }
        $state = $request->query('state');
        if ($request->method !== 'POST') {
            render('auth/social_mock', ['title' => ucfirst($provider) . ' (test)', 'provider' => $provider, 'state' => $state]);
            return;
        }
        $id = preg_replace('/\D/', '', $request->input('id')) ?: '1000001';
        if ($provider === 'google') {
            Session::put('mock_profile', ['provider' => 'google', 'id' => 'g' . $id, 'email' => $request->input('email'), 'name' => $request->input('name')]);
            redirect('/auth/google/callback?' . http_build_query(['state' => $state, 'code' => 'mock']));
        }
        $data = Social::mockTelegramSign(array_filter([
            'id' => $id,
            'first_name' => $request->input('name') ?: 'Player',
            'username' => $request->input('username'),
            'auth_date' => (string) (time() - (int) $request->input('age', '0')),
        ], static fn ($v) => $v !== ''));
        $payload = rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');
        redirect('/auth/telegram/callback?state=' . rawurlencode($state) . '#tgAuthResult=' . $payload);
    }

    private function finish(string $provider, array $profile, Request $request): never
    {
        $r = Social::resolve($provider, $profile, $request);
        switch ($r['action']) {
            case 'autolinked': // the first Google sign-in of an account registered with that e-mail
                Session::flash('success', t('social.autolinked', ['p' => ucfirst($provider)]));
                redirect(\Sam\Core\Router::intended());
            case 'login':
                redirect(\Sam\Core\Router::intended());
            case 'created':
                Session::flash('success', t('social.created', ['name' => $r['user']['username']]));
                redirect('/cabinet');
            case '2fa':
                (new AuthController())->startTwoFactor($r['user'], false);
                redirect('/login/2fa');
            case 'linked':
                Session::flash('success', t('social.linked', ['p' => ucfirst($provider)]));
                redirect('/settings#social');
            default:
                $this->fail($r['action'], Auth::check() ? '/settings#social' : '/login');
        }
    }

    private function fail(string $key, ?string $to = null): never
    {
        Session::flash('error', t('social.err_' . $key));
        redirect($to ?? (Auth::check() ? '/settings#social' : '/login'));
    }
}
