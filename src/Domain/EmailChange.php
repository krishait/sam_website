<?php
declare(strict_types=1);

namespace Sam\Domain;

use RuntimeException;
use Sam\Core\Db;
use Sam\Core\View;
use Sam\Mail\Mailer;
use Sam\Repo\UserRepo;

/**
 * Changing the account's e-mail (Settings → Профіль): the new address gets a link, and only opening it changes the e-mail
 * (the account is then verified for it); the old address is told. One pending change per account, 24 hours.
 * Pending changes: storage/data/email_changes/<token>.json (no SQL).
 */
final class EmailChange
{
    private const TTL = 86400;

    /** Starts a change. Throws AccountException: email_invalid, email_same, email_taken, email_limit. */
    public static function request(array $user, string $email): void
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 100) {
            throw new AccountException('email_invalid');
        }
        if ($email === mb_strtolower((string) $user['email'])) {
            throw new AccountException('email_same');
        }
        if (UserRepo::emailTaken($email)) {
            throw new AccountException('email_taken');
        }
        $limiter = new \Sam\Security\RateLimiter(3, 60);
        $key = 'email_change:' . (int) $user['id'];
        if ($limiter->tooMany($key)) {
            throw new AccountException('email_limit');
        }
        $limiter->hit($key);
        self::forgetFor((int) $user['id']);
        $token = bin2hex(random_bytes(32));
        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents("$dir/$token.json", json_encode(['user' => (int) $user['id'], 'email' => $email, 'at' => time()]), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . $dir);
        }
        Mailer::send($email, t('emailchg.subject'), View::render('mail/email_change', [
            'username' => (string) $user['username'], 'link' => url('/settings/email/confirm?token=' . $token), 'email' => $email,
        ], 'mail/layout'));
    }

    /** Opens the link: the e-mail is changed (and verified). Throws AccountException: reset_invalid, email_taken. */
    public static function confirm(string $token): array
    {
        $file = preg_match('/^[a-f0-9]{64}$/', $token) ? self::dir() . "/$token.json" : '';
        $d = $file !== '' ? json_decode((string) @file_get_contents($file), true) : null;
        if (!is_array($d) || (int) ($d['at'] ?? 0) < time() - self::TTL) {
            if ($file !== '') {
                @unlink($file);
            }
            throw new AccountException('reset_invalid');
        }
        @unlink($file);
        $user = Db::get()->one('SELECT id, username, email FROM user WHERE id = ?', [(int) $d['user']]);
        if ($user === null) {
            throw new AccountException('reset_invalid');
        }
        if (UserRepo::emailTaken((string) $d['email'])) {
            throw new AccountException('email_taken');
        }
        Db::get()->exec('UPDATE user SET email = ?, verified = 1 WHERE id = ?', [(string) $d['email'], (int) $user['id']]);
        $old = (string) $user['email'];
        if ($old !== '' && filter_var($old, FILTER_VALIDATE_EMAIL)) { // the old address learns about it (a stolen session shows up)
            Mailer::send($old, t('emailchg.old_subject'), View::render('mail/email_changed', ['username' => (string) $user['username'], 'email' => (string) $d['email']], 'mail/layout'));
        }
        return ['user_id' => (int) $user['id'], 'old' => $old, 'new' => (string) $d['email']];
    }

    /** The address waiting for confirmation, if any (shown in Settings). */
    public static function pending(int $userId): ?string
    {
        foreach (glob(self::dir() . '/*.json') ?: [] as $f) {
            $d = json_decode((string) @file_get_contents($f), true);
            if (is_array($d) && (int) ($d['user'] ?? 0) === $userId && (int) ($d['at'] ?? 0) >= time() - self::TTL) {
                return (string) $d['email'];
            }
        }
        return null;
    }

    private static function forgetFor(int $userId): void
    {
        foreach (glob(self::dir() . '/*.json') ?: [] as $f) {
            $d = json_decode((string) @file_get_contents($f), true);
            if (!is_array($d) || (int) ($d['user'] ?? 0) === $userId || (int) ($d['at'] ?? 0) < time() - self::TTL) {
                @unlink($f);
            }
        }
    }

    private static function dir(): string
    {
        return BASE_PATH . '/storage/data/email_changes';
    }
}
