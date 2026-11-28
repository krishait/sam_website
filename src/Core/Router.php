<?php
declare(strict_types=1);

namespace Sam\Core;

use Sam\Auth\Auth;

final class Router
{
    /** @var list<array{string, string, callable|array, list<string>}> */
    private array $routes = [];

    public function get(string $path, callable|array $handler, array $guards = []): void
    {
        $this->routes[] = ['GET', $path, $handler, $guards];
    }

    public function post(string $path, callable|array $handler, array $guards = []): void
    {
        $this->routes[] = ['POST', $path, $handler, $guards];
    }

    public function dispatch(Request $request): void
    {
        // Community pages the admin hid (Admin → Головна сторінка): 404 for everyone but admins.
        if (\Sam\Repo\CommunityPages::blocked($request->path) && (int) (\Sam\Auth\Auth::user()['usertype'] ?? 0) !== 2) {
            throw new HttpException(404);
        }
        $allowed = [];
        foreach ($this->routes as [$method, $path, $handler, $guards]) {
            $params = $this->match($path, $request->path);
            if ($params === null) {
                continue;
            }
            if ($method !== $request->method && !($method === 'GET' && $request->method === 'HEAD')) {
                $allowed[] = $method;
                continue;
            }

            // Every state-changing request must carry a valid CSRF token. The only other way in is a 'signed'
            // route: a request from a script, authenticated by an HMAC signature instead (SignedRequest).
            if ($request->method === 'POST') {
                if (in_array('signed', $guards, true)) {
                    \Sam\Security\SignedRequest::verify();
                } elseif (in_array('hook', $guards, true)) {
                    // 'hook': a third-party notification (Monobank webhook). Its body is never trusted: the handler
                    // only wakes a rate-limited sync that reads the data from the provider's API itself.
                } else {
                    Csrf::verify($request);
                }
            }
            foreach ($guards as $guard) {
                $this->guard($guard);
            }

            if (is_array($handler)) {
                [$class, $action] = $handler;
                $handler = [new $class(), $action];
            }
            $handler($request, ...$params);
            return;
        }

        if ($allowed) {
            header('Allow: ' . implode(', ', array_unique($allowed)));
            throw new HttpException(405);
        }
        throw new HttpException(404);
    }

    /**
     * Where to go back after signing in: only a page the player opened (GET, asks for HTML). Background requests (the bell
     * poll, the service worker's /push/latest, other fetch()) answer JSON and must never become that page.
     */
    private static function rememberIntended(): void
    {
        $r = Request::current();
        $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
        if ($r === null || $r->method !== 'GET' || !str_contains($accept, 'text/html')
            || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== '' || ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? 'document') !== 'document') {
            return;
        }
        Session::put('intended', $r->path ?? '/');
    }

    /** The page to open after signing in (and forget it). A JSON endpoint saved by an older version is skipped. */
    public static function intended(string $default = '/cabinet'): string
    {
        $to = (string) Session::pull('intended', $default);
        return preg_match('#^/(notifications/poll|push/|api/|manifest)#', $to) ? $default : $to;
    }

    private function guard(string $guard): void
    {
        switch ($guard) {
            case 'auth':
                if (!Auth::check()) {
                    self::rememberIntended();
                    redirect('/login');
                }
                break;
            case 'staff': // admins and moderators
            case 'admin': // admins only
                if (!Auth::check()) {
                    self::rememberIntended();
                    redirect('/login');
                }
                $type = (int) Auth::user()['usertype'];
                if ($type !== 2 && !($guard === 'staff' && $type === 4)) {
                    throw new HttpException(403);
                }
                break;
            case 'guest':
                if (Auth::check()) {
                    redirect('/cabinet');
                }
                break;
            case 'hook': // see dispatch(): no CSRF, the handler trusts nothing from the request
                break;
            case 'signed': // checked before the guards (it replaces the CSRF check), see dispatch()
                if (Request::current()?->method !== 'POST') {
                    throw new HttpException(405);
                }
                break;
            default:
                // 'perm:<section>': admins, and moderators when Admin → Права модераторів turns the section on.
                if (str_starts_with($guard, 'perm:')) {
                    if (!Auth::check()) {
                        self::rememberIntended();
                        redirect('/login');
                    }
                    if (!\Sam\Admin\ModPerms::allowed(substr($guard, 5))) {
                        throw new HttpException(403);
                    }
                    break;
                }
                throw new \LogicException("Unknown guard: $guard");
        }
    }

    /** @return list<string>|null */
    private function match(string $pattern, string $path): ?array
    {
        $regex = '#^' . preg_replace('#\\\\\{(\w+)\\\\\}#', '([^/]+)', preg_quote($pattern, '#')) . '$#';
        if (!preg_match($regex, $path, $m)) {
            return null;
        }
        array_shift($m);
        return $m;
    }
}
