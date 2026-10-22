<?php
declare(strict_types=1);

namespace Sam\Mail;

use Sam\Core\Config;

/**
 * Sends a letter through the first transport of mail.transports that works, in order, e.g.
 * ['sendgrid', 'smtp', 'smtp2', 'mail']:
 *   sendgrid - SendGrid HTTP API (mail.sendgrid_key)
 *   smtp     - SMTP via PHPMailer (lib/phpmailer, mail.smtp: host, port, secure tls|ssl|'', user, pass)
 *   smtp2    - a second SMTP account (mail.smtp2, same keys), e.g. Gmail with an app password like the old site
 *   mail     - PHP mail() (the server's own sendmail)
 *   log      - writes the letter to storage/logs/mail.log (local development)
 * Without mail.transports the old single mail.driver is used. Every failed attempt is written to
 * storage/logs/mail_errors.log with the transport and the exact error.
 */
final class Mailer
{
    public static function send(string $to, string $subject, string $html): bool
    {
        return self::attempt($to, $subject, $html)['ok'];
    }

    /**
     * Same as send(), with what happened on every transport (admin test letter).
     * @return array{ok: bool, via: ?string, attempts: list<array{transport: string, ok: bool, error: string}>}
     */
    public static function attempt(string $to, string $subject, string $html): array
    {
        $attempts = [];
        foreach (self::transports() as $t) {
            try {
                $error = match ($t) {
                    'sendgrid' => self::sendgrid($to, $subject, $html),
                    'smtp', 'smtp2' => self::smtp(['_name' => $t] + (array) Config::get('mail.' . $t, []), $to, $subject, $html),
                    'mail' => self::phpMail($to, $subject, $html),
                    'log' => self::log($to, $subject, $html),
                    default => "unknown transport \"$t\"",
                };
            } catch (\Throwable $e) {
                $error = get_class($e) . ': ' . $e->getMessage();
            }
            $attempts[] = ['transport' => $t, 'ok' => $error === '', 'error' => $error];
            if ($error === '') {
                return ['ok' => true, 'via' => $t, 'attempts' => $attempts];
            }
            self::logError($t, $to, $subject, $error);
        }
        return ['ok' => false, 'via' => null, 'attempts' => $attempts];
    }

    /** @return list<string> */
    public static function transports(): array
    {
        $list = Config::get('mail.transports');
        if (!is_array($list) || $list === []) {
            // Older config.php with only mail.driver: that one first, then every fallback (an unfilled one
            // just reports "not set" in the test letter).
            $driver = (string) Config::get('mail.driver', 'log');
            $list = $driver === 'log' ? ['log'] : array_values(array_unique([$driver, 'smtp', 'smtp2', 'mail']));
        }
        return array_values(array_map('strval', $list));
    }

    /** Each transport returns '' when the letter was accepted, otherwise the error. */
    private static function log(string $to, string $subject, string $html): string
    {
        $entry = sprintf("[%s] To: %s\nSubject: %s\n%s\n\n", date('Y-m-d H:i:s'), $to, $subject, $html);
        return file_put_contents(BASE_PATH . '/storage/logs/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false ? '' : 'storage/logs not writable';
    }

    private static function sendgrid(string $to, string $subject, string $html): string
    {
        $key = (string) Config::get('mail.sendgrid_key', '');
        if ($key === '' || $key === 'CHANGE_ME') {
            return 'mail.sendgrid_key is not set';
        }
        if (!function_exists('curl_init')) {
            return 'PHP curl extension is missing';
        }
        $payload = json_encode([
            'personalizations' => [['to' => [['email' => $to]]]],
            // SendGrid sends only from a verified Sender Identity: mail.sendgrid_from if it differs from mail.from.
            'from' => ['email' => Config::get('mail.sendgrid_from') ?: Config::get('mail.from'), 'name' => Config::get('mail.from_name')],
            'subject' => $subject,
            'content' => [['type' => 'text/html', 'value' => $html]],
        ]);
        $ch = curl_init('https://api.sendgrid.com/v3/mail/send');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
        ]);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($code === 202) {
            return '';
        }
        return $code === 0 ? 'no connection: ' . $curlError : "HTTP $code " . mb_substr($body, 0, 300);
    }

    private static function smtp(array $c, string $to, string $subject, string $html): string
    {
        if (($c['host'] ?? '') === '' || ($c['user'] ?? '') === '' || ($c['pass'] ?? '') === '') {
            return 'not configured (mail.' . ($c['_name'] ?? 'smtp') . ': host, user or pass is empty)';
        }
        require_once BASE_PATH . '/lib/phpmailer/src/Exception.php';
        require_once BASE_PATH . '/lib/phpmailer/src/PHPMailer.php';
        require_once BASE_PATH . '/lib/phpmailer/src/SMTP.php';

        $m = new \PHPMailer\PHPMailer\PHPMailer(true);
        $m->isSMTP();
        $m->Host = (string) $c['host'];
        $m->Port = (int) ($c['port'] ?? 587);
        $m->SMTPAuth = true;
        $m->Username = (string) $c['user'];
        $m->Password = (string) $c['pass'];
        $secure = (string) ($c['secure'] ?? 'tls');
        $m->SMTPSecure = $secure === 'ssl' ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS : ($secure === 'tls' ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS : '');
        $m->SMTPAutoTLS = $secure !== '';
        $m->Timeout = 10;
        $m->CharSet = 'UTF-8';
        // Gmail and most providers only let an account send as itself: its own address unless mail.from is allowed.
        $from = (string) ($c['from'] ?? (filter_var($c['user'], FILTER_VALIDATE_EMAIL) ? $c['user'] : Config::get('mail.from', '')));
        $m->setFrom($from, (string) Config::get('mail.from_name', ''));
        $m->addAddress($to);
        $m->isHTML(true);
        $m->Subject = $subject;
        $m->Body = $html;
        $m->AltBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $html)), ENT_QUOTES, 'UTF-8'));
        try {
            $m->send();
            return '';
        } catch (\PHPMailer\PHPMailer\Exception) {
            return $m->ErrorInfo !== '' ? $m->ErrorInfo : 'SMTP error';
        }
    }

    private static function phpMail(string $to, string $subject, string $html): string
    {
        $from = (string) Config::get('mail.from', '');
        $name = (string) Config::get('mail.from_name', '');
        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . ($name !== '' ? '=?UTF-8?B?' . base64_encode($name) . '?= ' : '') . '<' . $from . '>',
        ];
        $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, implode("\r\n", $headers), $from !== '' ? '-f' . $from : '');
        return $ok ? '' : 'mail() returned false: ' . (error_get_last()['message'] ?? 'no sendmail on this server?');
    }

    private static function logError(string $transport, string $to, string $subject, string $error): void
    {
        $line = sprintf("[%s] %s -> %s \"%s\": %s\n", date('Y-m-d H:i:s'), $transport, $to, mb_substr($subject, 0, 80), $error);
        if (@file_put_contents(BASE_PATH . '/storage/logs/mail_errors.log', $line, FILE_APPEND | LOCK_EX) === false) {
            error_log('Mailer: ' . trim($line));
        }
    }
}
