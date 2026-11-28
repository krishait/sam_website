<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Db;

/**
 * Web push for the bell: when Notifications::notify() stores a message for an account, every browser where the player
 * turned push on (Settings → Сповіщення на телефоні) gets an empty push ("tickle"). The service worker (public/sw.js)
 * then asks /push/latest for the newest unread message and shows it, so the message never leaves the site encrypted
 * in a push service and no payload encryption is needed: only the VAPID signature (ES256 JWT, RFC 8292).
 *
 * Keys: config.php 'push' => ['public_key' => '<base64url, 65 bytes>', 'private_key' => '<PEM>', 'subject' =>
 * 'mailto:…' or 'https://…'], made once with `php bin/vapid_keys.php`. Without them push is simply off.
 * Table push_subscriptions (sql_push.sql).
 */
final class WebPush
{
    public static function ready(): bool
    {
        static $ready = null;
        return $ready ??= self::publicKey() !== '' && (string) Config::get('push.private_key', '') !== ''
            && Db::get()->value("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'push_subscriptions'") !== null;
    }

    public static function publicKey(): string
    {
        return trim((string) Config::get('push.public_key', ''));
    }

    public static function subscribe(int $userId, string $endpoint, string $p256dh, string $auth, string $agent): void
    {
        if (!preg_match('#^https://[^\s]{10,1000}$#', $endpoint)) {
            throw new \InvalidArgumentException('endpoint');
        }
        Db::get()->exec(
            'INSERT INTO push_subscriptions (user_id, endpoint_hash, endpoint, p256dh, auth, agent) VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth = VALUES(auth), agent = VALUES(agent), created_at = NOW()',
            [$userId, hash('sha256', $endpoint), $endpoint, mb_substr($p256dh, 0, 200), mb_substr($auth, 0, 100), mb_substr($agent, 0, 255)]
        );
        self::log(sprintf('subscribe user=%d host=%s', $userId, (string) parse_url($endpoint, PHP_URL_HOST)));
    }

    public static function unsubscribe(int $userId, string $endpoint): void
    {
        Db::get()->exec('DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint_hash = ?', [$userId, hash('sha256', $endpoint)]);
    }

    /** @var array<int, true> accounts to tickle when the request ends */
    private static array $queue = [];

    /**
     * Pushes to this account once the page has been sent (a request that notifies many players, like an admin action,
     * is not slowed down by the push services; they are all asked together at the end).
     */
    public static function queue(int $userId): void
    {
        if ($userId < 1 || !self::ready()) {
            return;
        }
        if (self::$queue === []) {
            register_shutdown_function(static function (): void {
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                }
                try {
                    self::notifyUsers(array_keys(self::$queue));
                } catch (\Throwable $e) {
                    \Sam\Core\ErrorHandler::log($e);
                }
                self::$queue = [];
            });
        }
        self::$queue[$userId] = true;
    }

    /** Tickles every browser of these accounts (best effort). Returns how many push services accepted it. */
    public static function notifyUsers(array $userIds): int
    {
        $userIds = array_values(array_filter(array_map('intval', $userIds), static fn ($id) => $id > 0));
        if ($userIds === [] || !function_exists('curl_multi_init') || !self::ready()) {
            return 0;
        }
        $ok = 0;
        foreach (array_chunk($userIds, 200) as $chunk) {
            $subs = Db::get()->all('SELECT id, endpoint FROM push_subscriptions WHERE user_id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')', $chunk);
            foreach (array_chunk($subs, 50) as $batch) {
                $ok += self::send($batch);
            }
        }
        return $ok;
    }

    /** @param list<array{id: int|string, endpoint: string}> $subs */
    private static function send(array $subs): int
    {
        if ($subs === []) {
            return 0;
        }
        $mh = curl_multi_init();
        $handles = [];
        foreach ($subs as $s) {
            $jwt = self::jwt((string) $s['endpoint']);
            if ($jwt === null) {
                self::log('no VAPID signature: check push.private_key in config.php (' . openssl_error_string() . ')');
                continue;
            }
            $ch = curl_init((string) $s['endpoint']);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => '',
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 3,
                CURLOPT_HTTPHEADER => ['TTL: 86400', 'Urgency: normal', 'Content-Length: 0',
                    'Authorization: vapid t=' . $jwt . ', k=' . self::publicKey()],
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[(int) $s['id']] = $ch;
        }
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 0.5);
            }
        } while ($running && $status === CURLM_OK);
        $ok = 0;
        $gone = [];
        $hosts = array_column(array_map(static fn ($s) => ['id' => (int) $s['id'], 'host' => (string) parse_url((string) $s['endpoint'], PHP_URL_HOST)], $subs), 'host', 'id');
        foreach ($handles as $id => $ch) {
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $answer = $code >= 200 && $code < 300 ? '' : ' ' . mb_substr(preg_replace('/\s+/', ' ', (string) curl_multi_getcontent($ch)), 0, 200) . ' ' . curl_error($ch);
            self::log(sprintf('send sub=%d host=%s http=%d%s', $id, $hosts[$id] ?? '?', $code, $answer));
            if ($code >= 200 && $code < 300) {
                $ok++;
            } elseif ($code === 404 || $code === 410) {
                $gone[] = $id; // the browser dropped the subscription
            }
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);
        }
        curl_multi_close($mh);
        if ($gone) {
            Db::get()->exec('DELETE FROM push_subscriptions WHERE id IN (' . implode(',', array_fill(0, count($gone), '?')) . ')', $gone);
        }
        return $ok;
    }

    /** VAPID JWT for the push service of $endpoint, signed with ES256. */
    private static function jwt(string $endpoint): ?string
    {
        static $cache = [];
        $p = parse_url($endpoint);
        if (!isset($p['scheme'], $p['host'])) {
            return null;
        }
        $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
        if (isset($cache[$aud]) && $cache[$aud]['exp'] > time() + 600) {
            return $cache[$aud]['jwt'];
        }
        $key = openssl_pkey_get_private((string) Config::get('push.private_key', ''));
        if ($key === false) {
            return null;
        }
        $exp = time() + 12 * 3600;
        $sub = (string) Config::get('push.subject', '') ?: (string) Config::get('app.url', 'https://snmo.fun');
        $data = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.' . self::b64(json_encode(['aud' => $aud, 'exp' => $exp, 'sub' => $sub]));
        if (!openssl_sign($data, $der, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }
        $jwt = $data . '.' . self::b64(self::derToRaw($der));
        $cache[$aud] = ['jwt' => $jwt, 'exp' => $exp];
        return $jwt;
    }

    /** ECDSA signature: DER SEQUENCE { r INTEGER, s INTEGER } -> r || s, 32 bytes each. */
    private static function derToRaw(string $der): string
    {
        $pos = 2 + (ord($der[1]) & 0x80 ? (ord($der[1]) & 0x7f) : 0);
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$pos + 1]);
            $int = substr($der, $pos + 2, $len);
            $out .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
            $pos += 2 + $len;
        }
        return $out;
    }

    /** storage/logs/push.log: one line per push sent (subscription id, push service host, its HTTP answer), no keys. */
    public static function log(string $line): void
    {
        $file = BASE_PATH . '/storage/logs/push.log';
        if (@filesize($file) > 2_000_000) {
            @rename($file, $file . '.1');
        }
        @file_put_contents($file, date('Y-m-d H:i:s') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
    }

    public static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    /** New key pair for config.php. @return array{public_key: string, private_key: string} */
    public static function newKeys(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if ($key === false || !openssl_pkey_export($key, $pem)) {
            throw new \RuntimeException('openssl cannot make an EC key: ' . openssl_error_string());
        }
        $d = openssl_pkey_get_details($key)['ec'];
        $pub = "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
        return ['public_key' => self::b64($pub), 'private_key' => $pem];
    }
}
