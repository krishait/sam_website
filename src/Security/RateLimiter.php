<?php
declare(strict_types=1);

namespace Sam\Security;

use Sam\Core\Db;

/**
 * Counts attempts per key in the existing `login_attempts` table
 * (the old site uses the same table with the bare IP as key, so its
 * login limit and ours are shared for plain-IP keys).
 */
final class RateLimiter
{
    public function __construct(
        private readonly int $maxAttempts = 5,
        private readonly int $windowMinutes = 15,
    ) {
    }

    public function tooMany(string $key): bool
    {
        return $this->attempts($key) >= $this->maxAttempts;
    }

    public function attempts(string $key): int
    {
        return (int) Db::get()->value(
            'SELECT attempts FROM login_attempts WHERE ip_address = ? AND last_attempt > NOW() - INTERVAL ? MINUTE',
            [$this->key($key), $this->windowMinutes]
        );
    }

    public function hit(string $key): void
    {
        $db = Db::get();
        $key = $this->key($key);
        $updated = $db->exec(
            'UPDATE login_attempts
                SET attempts = IF(last_attempt > NOW() - INTERVAL ? MINUTE, attempts + 1, 1), last_attempt = NOW()
              WHERE ip_address = ?',
            [$this->windowMinutes, $key]
        );
        if ($updated === 0) {
            $db->exec('INSERT INTO login_attempts (ip_address, attempts, last_attempt) VALUES (?, 1, NOW())', [$key]);
        }
    }

    public function clear(string $key): void
    {
        Db::get()->exec('DELETE FROM login_attempts WHERE ip_address = ?', [$this->key($key)]);
    }

    /** Column is varchar(45): keep keys short. */
    private function key(string $key): string
    {
        return strlen($key) <= 45 ? $key : substr(hash('sha256', $key), 0, 45);
    }
}
