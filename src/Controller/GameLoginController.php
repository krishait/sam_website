<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Auth\Social;
use Sam\Core\Db;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\GameLogin;
use Sam\Repo\BalanceRepo;
use Sam\Repo\UserRepo;
use Sam\Security\RateLimiter;

/** Google / Telegram sign-in for the game client, see Sam\Domain\GameLogin. */
final class GameLoginController
{
    /** POST /api/game/login/start (from the game, no CSRF: it only creates a pending request). */
    public function start(Request $request): void
    {
        $provider = $request->input('provider', 'google');
        if (!in_array($provider, Social::PROVIDERS, true) || !Social::enabled($provider)) {
            json_response(['ok' => false, 'error' => 'disabled'], 503);
            return;
        }
        try {
            $r = GameLogin::start($request);
            $r['url'] .= '?p=' . $provider;
            json_response(['ok' => true] + $r);
        } catch (\RuntimeException $e) {
            json_response(['ok' => false, 'error' => $e->getMessage()], 429);
        }
    }

    /** POST /api/game/login/poll {req, secret} (from the game; the secret is the proof). */
    public function poll(Request $request): void
    {
        json_response(GameLogin::poll($request->input('req'), $request->raw('secret'), $request));
    }

    /** GET /game/login/{id}: the page the game opens in the browser. */
    public function page(Request $request, string $id): void
    {
        $row = GameLogin::findPending($id);
        if ($row === null) {
            self::show('expired');
            return;
        }
        $provider = $request->query('p', 'google');
        if (!in_array($provider, Social::PROVIDERS, true) || !Social::enabled($provider)) {
            self::show('error', ['message' => t('game_login.disabled')]);
            return;
        }
        self::show('start', ['id' => $id, 'code' => $row['code'], 'provider' => $provider]);
    }

    /** GET /game/login/{id}/{provider}: remembers the request and goes to Google / Telegram. */
    public function social(Request $request, string $id, string $provider): void
    {
        if (GameLogin::findPending($id) === null || !in_array($provider, Social::PROVIDERS, true) || !Social::enabled($provider)) {
            self::show('expired');
            return;
        }
        $url = $provider === 'google' ? Social::googleAuthUrl() : Social::telegramAuthUrl();
        Session::put('game_login', ['id' => $id, 'at' => time()]);
        redirect_external($url);
    }

    /**
     * GET /game/sso?AccountID=<uid>&token=<token>[&next=/path]
     * The game's cabinet button (DlgHostMain) opens this in the in-game webview / browser.
     * token = the raw game token from samapi/Login.php or the game Google/Telegram login (auth_tokens).
     * Site remember-me rows hold sha256 hashes, so a site cookie can not be used here and vice versa.
     * Accounts with site 2FA are not logged in automatically: they get the normal login page.
     */
    public function sso(Request $request): void
    {
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store');
        $next = $request->query('next', '/cabinet');
        if (!str_starts_with($next, '/') || str_starts_with($next, '//') || str_contains($next, '\\')) {
            $next = '/cabinet';
        }
        $token = strtolower($request->query('token'));
        $accountId = $request->query('AccountID');

        $limiter = new RateLimiter(10, 15);
        $key = 'sso:' . $request->ip();
        if (!preg_match('/^[0-9a-f]{64}$/', $token) || $limiter->tooMany($key)) {
            redirect(Auth::check() ? $next : '/login');
        }

        set_game_mode(); // opened from the game client: compact layout with the game tabs
        $user = self::userFromGameToken($token);
        if ($user === null) {
            $limiter->hit($key);
            error_log('game sso: unknown or expired token, AccountID=' . substr($accountId, 0, 32) . ' ip=' . $request->ip());
            redirect(Auth::check() ? $next : '/login');
        }
        if ($accountId !== '' && $accountId !== (string) $user['userId'] && $accountId !== (string) $user['id']) {
            // Not fatal (the token alone identifies the account), only logged to find mismatches.
            error_log('game sso: AccountID ' . substr($accountId, 0, 32) . ' != userId ' . $user['userId'] . ' (id ' . $user['id'] . ')');
        }

        if (Auth::check() && Auth::id() === (int) $user['id']) {
            redirect($next);
        }
        if (Auth::statusWithoutPassword($user) !== Auth::OK) {
            // banned / frozen / site 2FA: normal login page
            if (Auth::check()) {
                Auth::logout();
            }
            redirect('/login');
        }
        if (Auth::check()) {
            Auth::logout();
            Session::start($request);
        }
        Auth::login($user, true, $request);
        redirect($next);
    }

    /** GET /game/exit: back to the normal site layout (the in-game one is kept by the sam3_game cookie). */
    public function exitGame(Request $request): void
    {
        clear_game_mode();
        redirect(Auth::check() ? '/cabinet' : '/');
    }

    /**
     * GET /api/game/bonus-count?AccountID=..&token=..[&ClusterId=N] (the game polls it every few minutes).
     * With ClusterId it also returns the site coins for the game's coin indicator:
     * coins of that server (same column as samapi/Buybin.php) + donate coins (goldcoins).
     */
    public function bonusCount(Request $request): void
    {
        header('Cache-Control: no-store');
        $token = strtolower($request->query('token'));
        $user = preg_match('/^[0-9a-f]{64}$/', $token) ? self::userFromGameToken($token) : null;
        $state = $user === null ? null : Auth::statusWithoutPassword($user);
        if ($state === null || $state === Auth::BANNED || $state === Auth::FROZEN) {
            json_response(['ok' => false, 'count' => 0], 403);
            return;
        }
        $answer = ['ok' => true, 'count' => CabinetController::bonusCount($user)];
        $cluster = $request->query('ClusterId');
        if ($cluster !== '' && ctype_digit($cluster)) {
            $answer['coins'] = self::coins((int) $user['id'], (int) $cluster);
        }
        json_response($answer);
    }

    /** Coins Buybin.php can spend on this server: its own column first, then goldcoins. */
    private static function coins(int $userId, int $cluster): array
    {
        $balances = BalanceRepo::forUser($userId);
        $column = BalanceRepo::coinColumnForServer($cluster);
        // A row with a broken checksum can not be spent (Buybin refuses), so it counts as 0.
        $server = $balances[$column]['valid'] ? $balances[$column]['balance'] : 0;
        $gold = $balances['goldcoins']['valid'] ? $balances['goldcoins']['balance'] : 0;
        return ['server' => $server, 'gold' => $gold, 'total' => $server + $gold];
    }

    /** Account of a raw game token (samapi/Login.php or the game Google/Telegram login), if not expired. */
    private static function userFromGameToken(string $token): ?array
    {
        $userId = Db::get()->value('SELECT user_id FROM auth_tokens WHERE token = ? AND expires_at > NOW() LIMIT 1', [$token]);
        return $userId !== null ? UserRepo::find((int) $userId) : null;
    }

    /** The game request started in this browser session, if it is still recent. */
    public static function pendingFromSession(): ?string
    {
        $saved = Session::pull('game_login');
        if (!is_array($saved) || time() - (int) ($saved['at'] ?? 0) > GameLogin::TTL) {
            return null;
        }
        return (string) $saved['id'];
    }

    /**
     * Called from the Google / Telegram callback when the sign-in was started by the game.
     * Never touches the site login of this browser (no linking, no site session).
     */
    public static function finishSocial(string $id, string $provider, ?array $profile, string $error): never
    {
        if ($profile === null) {
            GameLogin::deny($id, $error);
            self::show('error', ['message' => t('social.err_' . $error)]);
            exit;
        }
        $r = Social::resolveForGame($provider, $profile);
        if ($r['action'] !== 'ok') {
            GameLogin::deny($id, $r['action']);
            self::show('error', ['message' => t('social.err_' . $r['action'])]);
            exit;
        }
        if (!GameLogin::approve($id, (int) $r['user']['id'])) {
            self::show('expired');
            exit;
        }
        $name = (string) ($r['user']['realName'] ?: $r['user']['username']);
        self::show('done', ['name' => $name, 'created' => $r['created'] ? (string) $r['user']['username'] : '']);
        exit;
    }

    private static function show(string $state, array $data = []): void
    {
        render('auth/game_login', ['title' => t('game_login.title'), 'state' => $state] + $data);
    }
}
