<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Session;

/**
 * PayPal Checkout (Orders v2) with a server-side redirect flow, so no PayPal script
 * runs on our pages:  create order -> player approves on paypal.com -> back to /topup/paypal/return
 * -> we capture and credit.
 *
 * topup.paypal.mode: 'live' | 'sandbox' | 'mock' (mock = local fake approval page, no network).
 *
 * The amount is never taken from the browser: the price is computed when the order is
 * created, remembered in the session, and the captured amount must match it exactly.
 */
final class PayPal
{
    public static function enabled(): bool
    {
        return (bool) Config::get('topup.paypal.enabled', false);
    }

    public static function mode(): string
    {
        $mode = (string) Config::get('topup.paypal.mode', 'sandbox');
        // The fake gateway exists only for local development.
        if ($mode === 'mock' && !Config::get('app.debug')) {
            throw new PaymentException('paypal_off');
        }
        return $mode;
    }

    public static function price(int $coins): string
    {
        return number_format($coins * (float) Config::get('topup.paypal.price_per_coin', 0.05), 2, '.', '');
    }

    /** @return string URL to send the player to */
    public static function create(array $user, int $coins): string
    {
        if (!self::enabled()) {
            throw new PaymentException('paypal_off'); // switched off in the admin panel
        }
        $min = (int) Config::get('topup.paypal.min', 100);
        $max = (int) Config::get('topup.paypal.max', 50000);
        if ($coins < $min || $coins > $max) {
            throw new PaymentException('bad_amount', ['min' => $min, 'max' => $max]);
        }
        $amount = self::price($coins);
        $mode = self::mode();

        if ($mode === 'mock') {
            $orderId = 'MOCK' . strtoupper(bin2hex(random_bytes(6)));
            $approve = '/topup/paypal/mock?token=' . $orderId;
        } else {
            $res = self::api('POST', '/v2/checkout/orders', [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'amount' => ['currency_code' => 'USD', 'value' => $amount],
                    'description' => "$coins G-Coins - Sword and Magic",
                    'custom_id' => $user['id'] . '|' . $coins,
                ]],
                'application_context' => [
                    'brand_name' => 'Sword and Magic',
                    'user_action' => 'PAY_NOW',
                    'shipping_preference' => 'NO_SHIPPING',
                    'return_url' => url('/topup/paypal/return'),
                    'cancel_url' => url('/topup?cancelled=1'),
                ],
            ]);
            $orderId = (string) ($res['id'] ?? '');
            $approve = '';
            foreach ($res['links'] ?? [] as $link) {
                if (($link['rel'] ?? '') === 'approve') {
                    $approve = (string) $link['href'];
                }
            }
            if ($orderId === '' || $approve === '') {
                throw new PaymentException('paypal_error');
            }
        }

        $pending = Session::get('paypal', []);
        $pending[$orderId] = ['coins' => $coins, 'amount' => $amount, 'uid' => (int) $user['id'], 'at' => time()];
        Session::put('paypal', array_slice($pending, -5, null, true));
        return $approve;
    }

    /** Called when the player comes back from PayPal. @return array{coins: int, premium: bool} */
    public static function capture(array $user, string $orderId): array
    {
        if (!preg_match('/^[A-Z0-9\-]{6,40}$/', $orderId)) {
            throw new PaymentException('bad_order');
        }
        $pending = Session::get('paypal', [])[$orderId] ?? null;
        if ($pending === null || $pending['uid'] !== (int) $user['id'] || time() - $pending['at'] > 3 * 3600) {
            throw new PaymentException('paypal_unknown');
        }

        return TopUp::withLock('paypal:' . $orderId, static function () use ($user, $orderId, $pending): array {
            if (self::mode() === 'mock') {
                if (!Session::get('paypal_mock_approved:' . $orderId)) {
                    throw new PaymentException('paypal_not_approved');
                }
                $captured = ['status' => 'COMPLETED', 'value' => $pending['amount'], 'currency' => 'USD', 'custom' => $user['id'] . '|' . $pending['coins']];
            } else {
                $res = self::api('POST', "/v2/checkout/orders/$orderId/capture", null);
                $cap = $res['purchase_units'][0]['payments']['captures'][0] ?? [];
                $captured = [
                    'status' => (string) ($res['status'] ?? ''),
                    'value' => (string) ($cap['amount']['value'] ?? ''),
                    'currency' => (string) ($cap['amount']['currency_code'] ?? ''),
                    'custom' => (string) ($cap['custom_id'] ?? ''),
                ];
            }

            $expectedCustom = $user['id'] . '|' . $pending['coins'];
            if ($captured['status'] !== 'COMPLETED'
                || $captured['currency'] !== 'USD'
                || !self::sameMoney($captured['value'], $pending['amount'])
                || $captured['custom'] !== $expectedCustom) {
                error_log("PAYPAL MISMATCH order=$orderId " . json_encode($captured) . ' expected ' . json_encode($pending));
                throw new PaymentException('paypal_mismatch');
            }

            $r = TopUp::credit($user, (int) $pending['coins'], 'paypal_topup', $orderId);
            $all = Session::get('paypal', []);
            unset($all[$orderId]);
            Session::put('paypal', $all);
            Session::forget('paypal_mock_approved:' . $orderId);
            return $r;
        });
    }

    private static function api(string $method, string $path, ?array $body): array
    {
        $base = self::mode() === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
        $token = self::token($base);
        $ch = curl_init($base . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
            CURLOPT_POSTFIELDS => $body === null ? '' : json_encode($body),
        ]);
        $raw = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode($raw, true);
        if ($code < 200 || $code >= 300 || !is_array($json)) {
            error_log("PayPal $method $path -> HTTP $code: " . substr($raw, 0, 500));
            throw new PaymentException('paypal_error');
        }
        return $json;
    }

    private static function token(string $base): string
    {
        $ch = curl_init($base . '/v1/oauth2/token');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_USERPWD => Config::get('topup.paypal.client_id') . ':' . Config::get('topup.paypal.secret'),
            CURLOPT_POSTFIELDS => 'grant_type=client_credentials',
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);
        $res = json_decode((string) curl_exec($ch), true);
        curl_close($ch);
        if (!is_array($res) || empty($res['access_token'])) {
            error_log('PayPal: could not get an access token');
            throw new PaymentException('paypal_error');
        }
        return (string) $res['access_token'];
    }

    /** Compares two money strings ("12.50" vs "12.5") without float rounding surprises. */
    private static function sameMoney(string $a, string $b): bool
    {
        $toCents = static fn (string $v): ?int => preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $v, $m)
            ? (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0')
            : null;
        $ca = $toCents($a);
        return $ca !== null && $ca === $toCents($b);
    }
}