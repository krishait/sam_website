<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\ErrorHandler;
use Sam\Repo\UserRepo;

/**
 * Top-up through a Monobank "банка" (jar) for players in Ukraine.
 *
 * The player sends any amount to the jar's public link with their personal code in the comment (e.g. "SM-1K3-Q7").
 * The site reads the jar's statement with the owner's personal API token (GET /personal/statement/{jar}/{from}/{to},
 * at most once a minute) and credits every incoming payment whose comment holds a valid code:
 * floor(UAH × coins_per_uah) G-Coins. Each Monobank transaction id is credited once (payments.order_id "mono:<id>").
 *
 * The code is permanent per account: the account id in base 36 plus a 2-character HMAC check (security.balance_secret),
 * so it cannot be guessed for someone else and needs no table. Settings: config.php topup.monobank.token (jar_id optional)
 * (secret), admin → Payments for on/off, jar link, rate, minimum and the text for players.
 */
final class Monobank
{
    private const API = 'https://api.monobank.ua';
    private const MIN_INTERVAL = 61;       // Monobank allows one statement call per 60 s
    private const LOOKBACK = 7 * 86400;    // re-read the last week (late comments, missed runs); credits are idempotent

    public static function enabled(): bool
    {
        return (bool) Config::get('topup.monobank.enabled', false)
            && (string) Config::get('topup.monobank.token', '') !== ''
            && (string) Config::get('topup.monobank.jar_url', '') !== '';
    }

    /**
     * The jar's account id for the statement API. The public link (send.monobank.ua/jar/<sendId>) holds the jar's
     * sendId, not that id. config.php jar_id may be the real id, the link or the sendId; when it is empty the jar link
     * from admin → Payments is used. Anything that is not already known is matched once against client-info
     * (jars[].id, then jars[].sendId with or without "jar/") and the answer is remembered in storage/data/monobank.json.
     */
    public static function jarId(): string
    {
        $given = trim((string) Config::get('topup.monobank.jar_id', '')) ?: (string) Config::get('topup.monobank.jar_url', '');
        $key = self::normalizeJar($given);
        if ($key === '') {
            throw new RuntimeException('Monobank: set the jar link in admin → Payments (or topup.monobank.jar_id in config.php)');
        }
        $state = self::state();
        if (($state['jar_key'] ?? '') === $key && ($state['jar_id'] ?? '') !== '') {
            return (string) $state['jar_id'];
        }
        $found = null;
        $jars = self::jars();
        foreach ($jars as $jar) {
            if ((string) ($jar['id'] ?? '') === $key) {
                $found = (string) $jar['id'];
            }
        }
        foreach ($jars as $jar) {
            if ($found === null && self::normalizeJar((string) ($jar['sendId'] ?? '')) === $key) {
                $found = (string) $jar['id'];
            }
        }
        if ($found === null) {
            throw new RuntimeException('Monobank: none of the jars of this token matches "' . $given . '" (check the jar link / jar_id; php bin/monobank.php jars lists them)');
        }
        $state = self::state(); // re-read: sync() may have written meanwhile
        $state['jar_key'] = $key;
        $state['jar_id'] = $found;
        self::saveState($state);
        return $found;
    }

    /** Jar status for the admin page: the id once it has been resolved for the current link / jar_id, else null. */
    public static function resolvedJar(): ?string
    {
        $given = trim((string) Config::get('topup.monobank.jar_id', '')) ?: (string) Config::get('topup.monobank.jar_url', '');
        $state = self::state();
        return ($state['jar_key'] ?? '') === self::normalizeJar($given) && ($state['jar_id'] ?? '') !== '' ? (string) $state['jar_id'] : null;
    }

    /** "https://send.monobank.ua/jar/3vJuCMq9iA", "jar/3vJuCMq9iA" or "3vJuCMq9iA" → "3vJuCMq9iA"; a real id stays as is. */
    private static function normalizeJar(string $value): string
    {
        $value = trim($value);
        if (preg_match('~(?:^|/)jar/([A-Za-z0-9_\-]+)~', $value, $m)) {
            return $m[1];
        }
        return preg_match('~^[A-Za-z0-9_\-]+$~', $value) ? $value : '';
    }

    /** "SM-<id base36>-<check>" for a site account. */
    public static function codeFor(int $userId): string
    {
        $id = strtoupper(base_convert((string) $userId, 10, 36));
        return 'SM-' . $id . '-' . self::check($id);
    }

    /** The account id in a payment comment, or null when there is no valid code. */
    public static function userIdFrom(string $comment): ?int
    {
        if (!preg_match_all('/SM[\s\-_]*([0-9A-Z]{1,8})[\s\-_]*([0-9A-Z]{2})\b/i', $comment, $all, PREG_SET_ORDER)) {
            return null;
        }
        foreach ($all as $m) {
            $id = strtoupper($m[1]);
            if (hash_equals(self::check($id), strtoupper($m[2]))) {
                return (int) base_convert($id, 36, 10);
            }
        }
        return null;
    }

    public static function coinsFor(int $kopecks): int
    {
        return (int) floor($kopecks / 100 * (float) Config::get('topup.monobank.coins_per_uah', 1));
    }

    /** Link to the jar with the comment (and optionally the amount) filled in where Monobank supports it. */
    public static function payUrl(int $userId, int $uah = 0): string
    {
        $q = ['t' => self::codeFor($userId)];
        if ($uah > 0) {
            $q['a'] = $uah;
        }
        $url = (string) Config::get('topup.monobank.jar_url', '');
        return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($q);
    }

    /**
     * Reads the jar statement and credits new payments. Rate-limited, so it is safe to call from the cron, the webhook
     * and the player's "Check" button. @return array{ran: bool, credited: int, unmatched: int}
     */
    public static function sync(): array
    {
        $res = ['ran' => false, 'credited' => 0, 'unmatched' => 0];
        if (!self::enabled()) {
            return $res;
        }
        $db = Db::get();
        if (!$db->lock('sam3_mono_sync', 0)) {
            return $res; // another run is busy
        }
        try {
            $state = self::state();
            if (time() - (int) ($state['last_call'] ?? 0) < self::MIN_INTERVAL) {
                return $res;
            }
            $state['last_call'] = time();
            self::saveState($state);
            $res['ran'] = true;
            $to = time();
            $items = self::api('/personal/statement/' . rawurlencode(self::jarId()) . '/' . ($to - self::LOOKBACK) . '/' . $to);
            foreach ($items as $it) {
                $amount = (int) ($it['amount'] ?? 0);
                $txn = (string) ($it['id'] ?? '');
                if ($amount <= 0 || $txn === '') {
                    continue; // outgoing or malformed
                }
                $orderId = 'mono:' . $txn;
                if ($db->value('SELECT 1 FROM payments WHERE order_id = ? LIMIT 1', [$orderId]) !== null) {
                    continue;
                }
                $userId = self::userIdFrom(((string) ($it['comment'] ?? '')) . ' ' . ((string) ($it['description'] ?? '')));
                $user = $userId ? UserRepo::find($userId) : null;
                $coins = self::coinsFor($amount);
                if ($user === null || $amount < (int) Config::get('topup.monobank.min_uah', 1) * 100 || $coins < 1) {
                    $res['unmatched']++;
                    self::logUnmatched($txn, $amount, (string) ($it['comment'] ?? ''), (int) ($it['time'] ?? 0));
                    continue;
                }
                // Bonus code like the FunPay bot's BNS-<order>: in the credit's transaction when gift_code is reachable
                // from the main connection, else right after it (logged if that fails, the coins stay credited).
                $card = Promo::topUpCode($orderId);
                $lang = (string) ($user['lang'] ?? 'en');
                $table = Promo::sameServerTable();
                $inTx = $table === null ? null : static fn (Db $tx) => Promo::insertTopUpCode($tx, $table, $card, $coins, $lang);
                try {
                    TopUp::withLock($orderId, static fn () => TopUp::credit($user, $coins, 'monobank_jar', $orderId, $inTx));
                    $res['credited']++;
                    Notifications::notify((int) $user['id'], 'success', 'notif.ev_topup', ['n' => number($coins), 'method' => 'Monobank'], '/cabinet');
                } catch (PaymentException $e) {
                    continue; // already credited by a parallel run
                }
                if ($inTx === null) {
                    try {
                        Promo::insertTopUpCode(Promo::db(), 'gift_code', $card, $coins, $lang);
                    } catch (\Throwable $e) {
                        ErrorHandler::log(new RuntimeException("Monobank: bonus code $card for $orderId ($coins G-Coins) not created, add it by hand", 0, $e));
                    }
                }
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
        } finally {
            $db->unlock('sam3_mono_sync');
        }
        return $res;
    }

    /** Jars of the token's owner (to find jar_id). @return list<array<string, mixed>> */
    public static function jars(): array
    {
        return (array) (self::api('/personal/client-info')['jars'] ?? []);
    }

    /** Registers (or clears with '') the URL Monobank calls on every new transaction. */
    public static function setWebhook(string $url): void
    {
        self::api('/personal/webhook', ['webHookUrl' => $url]);
    }

    private static function api(string $path, ?array $post = null): array
    {
        $token = (string) Config::get('topup.monobank.token', '');
        if ($token === '') {
            throw new RuntimeException('topup.monobank.token is not set in config.php');
        }
        $ch = curl_init(rtrim((string) Config::get('topup.monobank.api', self::API), '/') . $path); // api: only for a local fake
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => array_merge(['X-Token: ' . $token], $post !== null ? ['Content-Type: application/json'] : []),
        ]);
        if ($post !== null) {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($post));
        }
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $code >= 400) {
            throw new RuntimeException('Monobank API ' . $path . ': HTTP ' . $code . ' ' . mb_substr((string) $body, 0, 200));
        }
        $json = json_decode((string) $body, true);
        return is_array($json) ? $json : [];
    }

    private static function check(string $id36): string
    {
        $h = hash_hmac('sha256', 'mono|' . $id36, (string) Config::get('security.balance_secret', ''));
        return strtoupper(substr(base_convert(substr($h, 0, 10), 16, 36), -2));
    }

    private static function state(): array
    {
        $s = json_decode((string) @file_get_contents(BASE_PATH . '/storage/data/monobank.json'), true);
        return is_array($s) ? $s : [];
    }

    private static function saveState(array $state): void
    {
        @file_put_contents(BASE_PATH . '/storage/data/monobank.json', json_encode($state), LOCK_EX);
    }

    /** Payments without a valid code: kept for the admin to credit by hand (no personal data beyond the comment). */
    private static function logUnmatched(string $txn, int $kopecks, string $comment, int $time): void
    {
        $file = BASE_PATH . '/storage/logs/monobank_unmatched.log';
        $line = $txn . "\t" . date('Y-m-d H:i', $time ?: time()) . "\t" . number_format($kopecks / 100, 2, '.', '') . " UAH\t" . str_replace(["\t", "\n", "\r"], ' ', mb_substr($comment, 0, 200));
        if (!str_contains((string) @file_get_contents($file), $txn . "\t")) {
            @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
        }
    }
}
