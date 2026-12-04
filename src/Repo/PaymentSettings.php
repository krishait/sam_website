<?php
declare(strict_types=1);

namespace Sam\Repo;

use RuntimeException;
use Sam\Core\Config;

/**
 * Payment methods as set in the admin panel: on/off, limits, rates, links and the text shown to players.
 * Saved in storage/data/payments.json and laid over config.php 'topup' at start-up (bootstrap.php).
 * Secrets (PayPal client id/secret, Monobank token and jar id) stay in config.php only.
 * Also the top-up page itself (page: finance block, history, a text on top), the weekly giveaway (giveaway: on/off and
 * its rules; read by Giveaway::rules()) and the x2 top-up event (x2: on, start, end in site time; TopUp::x2Active()).
 */
final class PaymentSettings
{
    /** method => field => type */
    public const FIELDS = [
        'funpay' => ['enabled' => 'bool', 'lot_url' => 'url', 'title_contains' => 'text', 'note' => 'note'],
        'paypal' => ['enabled' => 'bool', 'price_per_coin' => 'money', 'min' => 'int', 'max' => 'int', 'note' => 'note'],
        'monobank' => ['enabled' => 'bool', 'jar_url' => 'url', 'coins_per_uah' => 'money', 'min_uah' => 'int', 'note' => 'note'],
        'premium_bonus' => ['min_coins' => 'int', 'days' => 'int'],
        'page' => ['show_finance' => 'bool', 'show_history' => 'bool', 'intro' => 'note'],
        'giveaway' => ['enabled' => 'bool', 'days' => 'int', 'pool_percent' => 'int', 'min_pool' => 'int', 'coins_per_winner' => 'int', 'min_winners' => 'int', 'max_winners' => 'int'],
        'x2' => ['enabled' => 'bool', 'start' => 'datetime', 'end' => 'datetime'],
    ];

    /** Values before the first save (the behaviour the site had before these settings). Giveaway rules: config.php 'giveaway', then these. */
    public const DEFAULTS = [
        'page' => ['show_finance' => true, 'show_history' => true, 'intro' => ''],
        'giveaway' => ['enabled' => true, 'days' => 7, 'pool_percent' => 110, 'min_pool' => 500, 'coins_per_winner' => 500, 'min_winners' => 3, 'max_winners' => 100],
        'x2' => ['enabled' => false, 'start' => '', 'end' => ''],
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
                $default = $method === 'giveaway' && $field !== 'enabled'
                    ? Config::get("giveaway.$field", self::DEFAULTS['giveaway'][$field])
                    : (self::DEFAULTS[$method][$field] ?? ($type === 'bool' ? false : ''));
                $out[$method][$field] = Config::get("topup.$method.$field", $default);
            }
        }
        return $out;
    }

    /** @return list<string> "method.field" with a bad value (nothing saved then) */
    public static function save(array $in): array
    {
        $out = [];
        $bad = [];
        $keep = self::current(); // a section the form did not send (Admin → Події → Розіграш GC has its own form) stays as saved
        foreach (self::FIELDS as $method => $fields) {
            if (!isset($in[$method]) || !is_array($in[$method])) {
                $out[$method] = array_intersect_key($keep[$method] ?? [], $fields);
                continue;
            }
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
                    'datetime' => [$raw === '' || self::time($raw) !== null, $raw],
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
        $g = $out['giveaway'];
        if ($g['days'] < 1 || $g['days'] > 60 || $g['pool_percent'] > 1000 || $g['coins_per_winner'] < 1 || $g['min_winners'] < 1 || $g['min_winners'] > $g['max_winners'] || $g['max_winners'] > 500) {
            $bad[] = 'giveaway';
        }
        if ($out['x2']['enabled'] && ($out['x2']['start'] === '' || $out['x2']['end'] === '' || self::time($out['x2']['end']) <= self::time($out['x2']['start']))) {
            $bad[] = 'x2';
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

    /** "YYYY-MM-DDTHH:MM" (datetime-local, site time) → unix time, or null. */
    public static function time(string $v): ?int
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $v, app_tz());
        return $d !== false && $d->format('Y-m-d\TH:i') === $v ? $d->getTimestamp() : null;
    }

    /** Giveaway rules (what the admin saved, else config.php 'giveaway', else the defaults). */
    public static function giveaway(): array
    {
        return self::current()['giveaway'];
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/payments.json';
    }
}
