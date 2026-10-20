<?php
declare(strict_types=1);

namespace Sam\Security;

use Sam\Core\Config;
use Sam\Core\HttpException;

/**
 * Machine-to-machine requests (the game server's export script) instead of a browser form:
 *   X-Timestamp: unix seconds (accepted for 5 minutes)
 *   X-Signature: hex HMAC-SHA256 over "<timestamp>\n<raw body>" with config api.secret
 * No secret configured = the endpoints do not exist (404).
 */
final class SignedRequest
{
    private const MAX_AGE = 300;

    private static ?string $body = null;

    public static function body(): string
    {
        return self::$body ??= (string) file_get_contents('php://input');
    }

    public static function verify(): void
    {
        $secret = (string) Config::get('api.secret', '');
        if (strlen($secret) < 32) {
            throw new HttpException(404);
        }
        $ts = (string) ($_SERVER['HTTP_X_TIMESTAMP'] ?? '');
        $sig = strtolower((string) ($_SERVER['HTTP_X_SIGNATURE'] ?? ''));
        if (!ctype_digit($ts) || abs(time() - (int) $ts) > self::MAX_AGE || !preg_match('/^[a-f0-9]{64}$/', $sig)) {
            throw new HttpException(403);
        }
        if (!hash_equals(hash_hmac('sha256', $ts . "\n" . self::body(), $secret), $sig)) {
            throw new HttpException(403);
        }
    }
}
