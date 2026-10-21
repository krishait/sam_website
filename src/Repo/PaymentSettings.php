<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Config;

/**
 * Payment methods as set in the admin panel: on/off, limits, rates, links and the text shown to players.
 * Saved in storage/data/payments.json and laid over config.php 'topup' at start-up (bootstrap.php).
 * Secrets (PayPal client id/secret, Monobank token and jar id) stay in config.php only.
 */
final class PaymentSettings
{
    /** method => field => type */
    public const FIELDS = [
        'funpay' => ['enabled' => 'bool', 'lot_url' => 'url', 'title_contains' => 'text', 'note' => 'note'],
        'paypal' => ['enabled' => 'bool', 'price_per_coin' => 'money', 'min' => 'int', 'max' => 'int', 'note' => 'note'],
        'monobank' => ['enabled' => 'bool', 'jar_url' => 'url', 'coins_per_uah' => 'money', 'min_uah' => 'int', 'note' => 'note'],
        'premium_bonus' => ['min_coins' => 'int', 'days' => 'int'],
    ];

    /** @return array<string, array<string, mixed>> what the admin saved (empty before the first save) */
    public static function saved(): array
    {
        $data = json_decode((string) @file_get_contents(self::file()), true);
        if (!is_array($data)) {
            return [];
        }
        $out = [];
        foreach (self::FIELDS as $method => $fields) {
            foreach ($fields as $field => $type) {
                if (isset($data[$method]) && is_array($data[$method]) && array_key_exists($field, $data[$method])) {
                    $out[$method][$field] = $data[$method][$field];
                }
            }
        }
        return $out;
    }

    /** Current values (saved over config.php) for the admin form. */
    public static function current(): array
    {
        $out = [];
        foreach (self::FIELDS as $method => $fields) {
            foreach ($fields as $field => $type) {
                $out[$method][$field] = Config::get("topup.$method.$field", $type === 'bool' ? false : '');
            }
        }
        return $out;
    }

    /** @return list<string> "method.field" with a bad value (nothing saved then) */
    public static function save(array $in): array
    {
        $out = [];
        $bad = [];
        foreach (self::FIELDS as $method => $fields) {
            foreach ($fields as $field => $type) {
                $v = $in[$method][$field] ?? null;
                $raw = is_scalar($v) ? trim((string) $v) : '';
                [$ok, $value] = match ($type) {
                    'bool' => [true, $raw === '1'],
                    'int' => [preg_match('/^\d{1,9}$/', $raw) === 1, (int) $raw],
                    'money' => [is_numeric($raw) && (float) $raw > 0 && (float) $raw < 1_000_000, round((float) $raw, 4)],
                    'url' => [$raw === '' || preg_match('~^https://[^\s<>"\']{3,300}$~i', $raw) === 1, $raw],
                    'text' => [mb_strlen($raw) <= 100, $raw],
                    'note' => [mb_strlen($raw) <= 1000, str_replace("\r\n", "\n", $raw)],
                };
                if (!$ok) {
                    $bad[] = "$method.$field";
                }
                $out[$method][$field] = $value;
            }
        }
        if ($out['paypal']['min'] > $out['paypal']['max']) {
            $bad[] = 'paypal.min';
        }
        if ($bad) {
            return $bad;
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        Config::override(['topup' => $out]);
        return [];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/payments.json';
    }
}
