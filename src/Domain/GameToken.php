<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;

/**
 * Signed game login token (the game server's ctrlext refuses any other token).
 *   token = exp(8 hex) . nonce(8 hex) . first 48 hex of HMAC-SHA256(secret, uid . '|' . exp . nonce)
 * Same format as game/samapi/game_token.php. Secret: config 'game' => ['token_secret' => ...].
 */
final class GameToken
{
    public static function make(string $uid, int $expires): string
    {
        $head = sprintf('%08x', $expires) . bin2hex(random_bytes(4));
        $secret = (string) Config::get('game.token_secret', '');
        if ($secret === '') {
            error_log('GameToken: config game.token_secret is empty - the game server will refuse this login');
            return $head . bin2hex(random_bytes(24));
        }
        return $head . substr(hash_hmac('sha256', $uid . '|' . $head, $secret), 0, 48);
    }
}
