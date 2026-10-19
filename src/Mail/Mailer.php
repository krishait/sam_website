<?php
declare(strict_types=1);

namespace Sam\Mail;

use Sam\Core\Config;

/**
 * mail.driver = 'log'      -> writes the letter to storage/logs/mail.log (local development)
 * mail.driver = 'sendgrid' -> SendGrid HTTP API
 */
final class Mailer
{
    public static function send(string $to, string $subject, string $html): bool
    {
        return match (Config::get('mail.driver', 'log')) {
            'sendgrid' => self::sendgrid($to, $subject, $html),
            default => self::log($to, $subject, $html),
        };
    }

    private static function log(string $to, string $subject, string $html): bool
    {
        $entry = sprintf("[%s] To: %s\nSubject: %s\n%s\n\n", date('Y-m-d H:i:s'), $to, $subject, $html);
        return file_put_contents(BASE_PATH . '/storage/logs/mail.log', $entry, FILE_APPEND | LOCK_EX) !== false;
    }

    private static function sendgrid(string $to, string $subject, string $html): bool
    {
        $key = (string) Config::get('mail.sendgrid_key', '');
        if ($key === '' || !function_exists('curl_init')) {
            error_log('Mailer: SendGrid is not configured');
            return false;
        }

        $payload = json_encode([
            'personalizations' => [['to' => [['email' => $to]]]],
            'from' => ['email' => Config::get('mail.from'), 'name' => Config::get('mail.from_name')],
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
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 202) {
            error_log("Mailer: SendGrid returned HTTP $code for $to");
        }
        return $code === 202;
    }
}
