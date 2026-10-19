<?php
declare(strict_types=1);

namespace Sam\Core;

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . self::token() . '">';
    }

    /**
     * Accepts the token from the form field or the X-CSRF-Token header (AJAX),
     * and additionally rejects requests whose Origin is another site.
     */
    public static function verify(Request $request): void
    {
        $origin = $request->header('Origin');
        if ($origin !== '') {
            $host = parse_url($origin, PHP_URL_HOST);
            $expected = $request->header('Host');
            $expected = $expected !== '' ? explode(':', $expected)[0] : null;
            if ($host === null || $host !== $expected) {
                throw new HttpException(419, t('error.csrf'));
            }
        }

        $sent = $request->input('_csrf') ?: $request->header('X-CSRF-Token');
        $known = $_SESSION['_csrf'] ?? '';
        if ($known === '' || $sent === '' || !hash_equals($known, $sent)) {
            throw new HttpException(419, t('error.csrf'));
        }
    }
}
