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

            // Every state-changing request must carry a valid CSRF token - no exceptions.
            if ($request->method === 'POST') {
                Csrf::verify($request);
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

    private function guard(string $guard): void
    {
        switch ($guard) {
            case 'auth':
                if (!Auth::check()) {
                    Session::put('intended', Request::current()?->path ?? '/');
                    redirect('/login');
                }
                break;
            case 'staff': // admins and moderators
            case 'admin': // admins only
                if (!Auth::check()) {
                    Session::put('intended', Request::current()?->path ?? '/');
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
            default:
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
