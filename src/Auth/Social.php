<?php
declare(strict_types=1);

namespace Sam\Auth;

use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Repo\UserRepo;

/**
 * Google (OAuth 2 + PKCE) and Telegram (signed login data) sign-in.
 *
 * Account rules - stricter than the old site on purpose:
 *  - a provider id logs into the account it is linked to, nothing else;
 *  - linking an existing account happens only while logged into it (Settings),
 *    never by matching a username (old Telegram code: anyone could take any account
 *    by choosing the same Telegram @username) or an e-mail;
 *  - otherwise a new account is created.
 *
 * topup-style 'mock' mode (social.mock = true, debug only) replaces the provider pages
 * with a local form so the whole flow can be tested without real keys.
 */
final class Social
{
    public const PROVIDERS = ['google', 'telegram'];
    private const COLUMN = ['google' => 'google_id', 'telegram' => 'telegram_id'];
    private const TELEGRAM_MAX_AGE = 3600;

    public static function enabled(string $provider): bool
    {
        return in_array($provider, self::PROVIDERS, true) && (bool) Config::get("social.$provider.enabled", false);
    }

    public static function mock(): bool
    {
        return (bool) Config::get('social.mock', false) && (bool) Config::get('app.debug', false);
    }

    // ---------- Google ----------

    public static function googleAuthUrl(): string
    {
        $state = bin2hex(random_bytes(16));
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        Session::put('oauth_google', ['state' => $state, 'verifier' => $verifier, 'at' => time()]);
        if (self::mock()) {
            return '/auth/mock/google?state=' . $state;
        }
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
            'client_id' => Config::get('social.google.client_id'),
            'redirect_uri' => url_here('/auth/google/callback'), // the domain the player is on (app.domains)
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'prompt' => 'select_account',
        ]);
    }

    /** @return array{id: string, email: ?string, name: string, nick: string} */
    public static function googleProfile(string $state, string $code): array
    {
        $saved = Session::pull('oauth_google');
        if (!is_array($saved) || !hash_equals($saved['state'], $state) || time() - $saved['at'] > 600) {
            throw new SocialException('state');
        }
        if (self::mock()) {
            $p = Session::pull('mock_profile');
            if (!is_array($p) || $p['provider'] !== 'google') {
                throw new SocialException('failed');
            }
            return ['id' => $p['id'], 'email' => $p['email'] ?: null, 'name' => $p['name'], 'nick' => strtok((string) $p['email'], '@') ?: 'player'];
        }

        $token = self::postJson('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => Config::get('social.google.client_id'),
            'client_secret' => Config::get('social.google.client_secret'),
            'redirect_uri' => url_here('/auth/google/callback'), // the domain the player is on (app.domains)
            'grant_type' => 'authorization_code',
            'code_verifier' => $saved['verifier'],
        ]);
        if (empty($token['access_token'])) {
            throw new SocialException('failed');
        }
        $info = self::getJson('https://openidconnect.googleapis.com/v1/userinfo', (string) $token['access_token']);
        if (empty($info['sub'])) {
            throw new SocialException('failed');
        }
        $email = !empty($info['email']) && !empty($info['email_verified']) ? mb_strtolower((string) $info['email']) : null;
        return [
            'id' => (string) $info['sub'],
            'email' => $email,
            'name' => (string) ($info['name'] ?? ''),
            'nick' => $email ? (string) strtok($email, '@') : 'player',
        ];
    }

    // ---------- Telegram ----------

    /**
     * The state travels in return_to and must come back with the signed data: without it,
     * a link with someone else's signed Telegram data could be used to attach their
     * Telegram to the victim's logged-in account.
     */
    public static function telegramAuthUrl(): string
    {
        $state = bin2hex(random_bytes(16));
        Session::put('oauth_telegram', ['state' => $state, 'at' => time()]);
        if (self::mock()) {
            return '/auth/mock/telegram?state=' . $state;
        }
        // Telegram lets a bot sign in on one domain only (BotFather /setdomain = the main one, app.url). On another of the
        // site's domains (app.domains) the sign-in goes through the main domain, which sends the signed data straight
        // back here (telegramRelayUrl): this domain then checks its own state and Telegram's signature as always.
        // The bot's domain: social.telegram.domain (another copy of the site on another server, e.g. snmo.fun, whose
        // app.domains lists this one), else this site's main domain.
        $main = strtolower((string) (Config::get('social.telegram.domain') ?: parse_url((string) Config::get('app.url'), PHP_URL_HOST)));
        $here = (string) parse_url(url_here('/'), PHP_URL_HOST);
        if ($here !== '' && $main !== '' && $here !== $main) {
            return 'https://' . $main . '/auth/telegram/relay?' . http_build_query(['to' => $here, 'state' => $state]);
        }
        $botId = strtok((string) Config::get('social.telegram.bot_token'), ':');
        return 'https://oauth.telegram.org/auth?' . http_build_query([
            'bot_id' => $botId,
            'origin' => rtrim((string) Config::get('app.url'), '/'),
            'request_access' => 'write',
            'return_to' => url('/auth/telegram/callback?state=' . $state),
        ]);
    }

    /**
     * Main domain, step 1 of the relay: «to» must be one of the site's other domains (app.domains) and «state» the
     * other domain's own state (it is checked there, not here). Remembers both, then sends the player to Telegram
     * with this domain as origin and /auth/telegram/relay/back as the way back. Throws SocialException('state').
     */
    public static function telegramRelayStart(string $to, string $state): string
    {
        $to = strtolower($to);
        $domains = array_map('strtolower', (array) Config::get('app.domains', []));
        if (!in_array($to, $domains, true) || !preg_match('/^[a-f0-9]{32}$/', $state)) {
            throw new SocialException('state');
        }
        $relay = bin2hex(random_bytes(16));
        Session::put('tg_relay', ['to' => $to, 'state' => $state, 'relay' => $relay, 'at' => time()]);
        $botId = strtok((string) Config::get('social.telegram.bot_token'), ':');
        return 'https://oauth.telegram.org/auth?' . http_build_query([
            'bot_id' => $botId,
            'origin' => rtrim((string) Config::get('app.url'), '/'),
            'request_access' => 'write',
            'return_to' => url('/auth/telegram/relay/back?r=' . $relay),
        ]);
    }

    /**
     * Main domain, step 2: Telegram came back. The address on the other domain the browser goes on to, with the
     * Telegram data still in the URL fragment (it never touches this server); null when the relay is unknown or old.
     */
    public static function telegramRelayBack(string $relay): ?string
    {
        $saved = Session::pull('tg_relay');
        if (!is_array($saved) || !hash_equals((string) $saved['relay'], $relay) || time() - (int) $saved['at'] > 600
            || !in_array($saved['to'], array_map('strtolower', (array) Config::get('app.domains', [])), true)) {
            return null;
        }
        return 'https://' . $saved['to'] . '/auth/telegram/callback?state=' . rawurlencode((string) $saved['state']);
    }

    public static function checkTelegramState(string $state): void
    {
        $saved = Session::pull('oauth_telegram');
        if (!is_array($saved) || !hash_equals($saved['state'], $state) || time() - $saved['at'] > 600) {
            throw new SocialException('state');
        }
    }

    /**
     * Verifies the login data Telegram signed with our bot token.
     * @param array<string, string> $data id, first_name, username, photo_url, auth_date, hash
     * @return array{id: string, email: null, name: string, nick: string}
     */
    public static function telegramProfile(array $data): array
    {
        $hash = (string) ($data['hash'] ?? '');
        unset($data['hash']);
        $data = array_filter($data, static fn ($v, $k) => is_scalar($v) && preg_match('/^[a-z_]+$/', (string) $k), ARRAY_FILTER_USE_BOTH);
        ksort($data);
        $check = implode("\n", array_map(static fn ($k, $v) => "$k=$v", array_keys($data), $data));

        $secret = self::mock() ? 'mock-telegram-secret' : (string) Config::get('social.telegram.bot_token');
        $expected = hash_hmac('sha256', $check, hash('sha256', $secret, true));
        if ($hash === '' || !hash_equals($expected, $hash)) {
            throw new SocialException('signature');
        }
        // The old site accepted signed data of any age, so a leaked login link worked forever.
        if (!ctype_digit((string) ($data['auth_date'] ?? '')) || time() - (int) $data['auth_date'] > self::TELEGRAM_MAX_AGE) {
            throw new SocialException('expired');
        }
        if (!ctype_digit((string) ($data['id'] ?? ''))) {
            throw new SocialException('failed');
        }
        return [
            'id' => (string) $data['id'],
            'email' => null,
            'name' => trim(((string) ($data['first_name'] ?? '')) . ' ' . ((string) ($data['last_name'] ?? ''))),
            'nick' => (string) ($data['username'] ?? ('tg_' . $data['id'])),
        ];
    }

    /** Signs mock Telegram data the same way Telegram does (dev only). */
    public static function mockTelegramSign(array $data): array
    {
        ksort($data);
        $check = implode("\n", array_map(static fn ($k, $v) => "$k=$v", array_keys($data), $data));
        $data['hash'] = hash_hmac('sha256', $check, hash('sha256', 'mock-telegram-secret', true));
        return $data;
    }

    // ---------- Account resolution ----------

    /**
     * @return array{action: string, user?: array} action: login | autolinked | 2fa | linked | created | blocked | taken | email_exists
     */
    public static function resolve(string $provider, array $profile, Request $request): array
    {
        $column = self::COLUMN[$provider];
        $db = Db::get();
        $linkedId = $db->value("SELECT id FROM user WHERE $column = ? LIMIT 1", [$profile['id']]);
        $autoLinked = false;
        if ($linkedId === null && !Auth::check() && ($linkedId = self::autoLink($provider, $profile)) !== null) {
            $autoLinked = true;
        }

        // Logged in: this is "link my account" from Settings.
        if (Auth::check()) {
            $me = Auth::user();
            if ($linkedId !== null && (int) $linkedId !== (int) $me['id']) {
                return ['action' => 'taken'];
            }
            $db->exec("UPDATE user SET $column = ? WHERE id = ?", [$profile['id'], (int) $me['id']]);
            return ['action' => 'linked'];
        }

        if ($linkedId !== null) {
            $user = UserRepo::find((int) $linkedId);
            if ($user === null) {
                return ['action' => 'blocked'];
            }
            $status = Auth::statusWithoutPassword($user);
            if ($status === Auth::OK) {
                Auth::login($user, false, $request);
                return ['action' => $autoLinked ? 'autolinked' : 'login', 'user' => $user];
            }
            return ['action' => $status === Auth::NEEDS_2FA ? '2fa' : 'blocked', 'user' => $user];
        }

        // An account with this e-mail exists: do not merge automatically, ask to log in and link.
        if ($profile['email'] !== null && UserRepo::emailTaken($profile['email'])) {
            return ['action' => 'email_exists'];
        }

        $id = self::createAccount($provider, $profile);
        $user = UserRepo::find($id);
        Auth::login($user, false, $request);
        return ['action' => 'created', 'user' => $user];
    }

    /**
     * Google / Telegram sign-in started by the game client (see Sam\Domain\GameLogin): same account rules as resolve(),
     * but it never links or logs into the site in this browser.
     * @return array{action: string, user?: array, created?: bool} action: ok | blocked | email_exists
     */
    public static function resolveForGame(string $provider, array $profile): array
    {
        $column = self::COLUMN[$provider];
        $linkedId = Db::get()->value("SELECT id FROM user WHERE $column = ? LIMIT 1", [$profile['id']]) ?? self::autoLink($provider, $profile);
        if ($linkedId !== null) {
            $user = UserRepo::find((int) $linkedId);
            if ($user === null) {
                return ['action' => 'blocked'];
            }
            // In the game a password login does not ask for the site 2FA either; Google itself is the second proof.
            $status = Auth::statusWithoutPassword($user);
            if ($status !== Auth::OK && $status !== Auth::NEEDS_2FA) {
                return ['action' => 'blocked'];
            }
            return ['action' => 'ok', 'user' => $user, 'created' => false];
        }
        if ($profile['email'] !== null && UserRepo::emailTaken($profile['email'])) {
            return ['action' => 'email_exists'];
        }
        $user = UserRepo::find(self::createAccount($provider, $profile));
        return $user === null ? ['action' => 'failed'] : ['action' => 'ok', 'user' => $user, 'created' => true];
    }

    /**
     * The first Google sign-in of someone who registered with the same e-mail: Google has confirmed the address belongs to
     * them, so their Google is linked to that account (and the e-mail counts as verified) instead of «log in and link».
     * Only when exactly one account has the e-mail and it has no other Google linked. Returns the account id or null.
     */
    private static function autoLink(string $provider, array $profile): ?int
    {
        if ($provider !== 'google' || empty($profile['email'])) { // Telegram gives no e-mail; Google's is verified (googleProfile)
            return null;
        }
        $column = self::COLUMN[$provider];
        $db = Db::get();
        $rows = $db->all("SELECT id, $column AS linked FROM user WHERE LOWER(email) = ? LIMIT 2", [mb_strtolower((string) $profile['email'])]);
        if (count($rows) !== 1 || (string) ($rows[0]['linked'] ?? '') !== '') {
            return null;
        }
        $id = (int) $rows[0]['id'];
        $db->exec("UPDATE user SET $column = ?, verified = 1 WHERE id = ? AND ($column IS NULL OR $column = '')", [$profile['id'], $id]);
        return $id;
    }

    public static function unlink(array $user, string $provider): bool
    {
        $column = self::COLUMN[$provider];
        // Never leave an account without any way to log in.
        $others = (string) ($user['password'] ?? '') !== ''
            || array_filter(self::COLUMN, static fn ($c, $p) => $p !== $provider && !empty($user[$c]), ARRAY_FILTER_USE_BOTH);
        if (!$others) {
            return false;
        }
        Db::get()->exec("UPDATE user SET $column = NULL WHERE id = ?", [(int) $user['id']]);
        return true;
    }

    private static function createAccount(string $provider, array $profile): int
    {
        $base = preg_replace('/[^A-Za-z0-9_]/', '', (string) $profile['nick']) ?? '';
        if (strlen($base) < 3) {
            $base = ($provider === 'telegram' ? 'tg_' : 'g_') . substr($profile['id'], -6);
        }
        $base = substr($base, 0, 16);
        $username = $base;
        for ($i = 0; UserRepo::usernameTaken($username); $i++) {
            $username = substr($base, 0, 14) . random_int(10, 9999);
            if ($i > 20) {
                throw new SocialException('failed');
            }
        }

        $id = UserRepo::create($username, $profile['email'] ?? '', '', 'uk', true, null);
        \Sam\Domain\Referrals::attach($id, \Sam\Core\Request::current()); // registered through a friend's invitation link
        $db = Db::get();
        $db->exec(
            'UPDATE user SET ' . self::COLUMN[$provider] . ' = ?, realName = ?, password = NULL, email = ? WHERE id = ?',
            [$profile['id'], mb_substr($profile['name'], 0, 30) ?: null, $profile['email'], $id]
        );
        return $id;
    }

    private static function postJson(string $url, array $form): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($form),
            CURLOPT_TIMEOUT => 15,
        ]);
        $res = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        return is_array($res) ? $res : [];
    }

    private static function getJson(string $url, string $bearer): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $bearer],
        ]);
        $res = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        return is_array($res) ? $res : [];
    }
}
