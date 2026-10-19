<?php
declare(strict_types=1);

namespace Sam\Core;

final class Request
{
    private static ?self $current = null;

    private function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly array $query,
        private readonly array $body,
        private readonly array $server,
    ) {
    }

    public static function capture(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = '/' . trim(rawurldecode($path), '/');

        $body = $_POST;
        $type = $_SERVER['CONTENT_TYPE'] ?? '';
        if (str_starts_with($type, 'application/json')) {
            $json = json_decode((string) file_get_contents('php://input'), true);
            $body = is_array($json) ? $json : [];
        }

        return self::$current = new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            $path,
            $_GET,
            $body,
            $_SERVER,
        );
    }

    public static function current(): ?self
    {
        return self::$current;
    }

    /** POST/JSON body value as a trimmed string. */
    public function input(string $key, string $default = ''): string
    {
        $v = $this->body[$key] ?? $default;
        return is_scalar($v) ? trim((string) $v) : $default;
    }

    /** Raw body value (passwords must not be trimmed). */
    public function raw(string $key): string
    {
        $v = $this->body[$key] ?? '';
        return is_scalar($v) ? (string) $v : '';
    }

    public function query(string $key, string $default = ''): string
    {
        $v = $this->query[$key] ?? $default;
        return is_scalar($v) ? trim((string) $v) : $default;
    }

    public function has(string $key): bool
    {
        return isset($this->body[$key]);
    }

    public function header(string $name): string
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        return (string) ($this->server[$key] ?? '');
    }

    public function ip(): string
    {
        // Behind a reverse proxy, set app.trusted_proxy and the real IP is taken from X-Forwarded-For.
        $remote = (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
        $proxy = Config::get('app.trusted_proxy');
        if ($proxy && $remote === $proxy) {
            $fwd = trim(explode(',', $this->header('X-Forwarded-For'))[0] ?? '');
            if (filter_var($fwd, FILTER_VALIDATE_IP)) {
                return $fwd;
            }
        }
        return $remote;
    }

    public function userAgent(): string
    {
        return mb_substr((string) ($this->server['HTTP_USER_AGENT'] ?? 'unknown'), 0, 255);
    }

    public function isSecure(): bool
    {
        return ($this->server['HTTPS'] ?? '') === 'on'
            || (Config::get('app.trusted_proxy') && $this->header('X-Forwarded-Proto') === 'https');
    }

    public function wantsJson(): bool
    {
        return str_contains($this->header('Accept'), 'application/json')
            || $this->header('X-Requested-With') === 'XMLHttpRequest';
    }
}
