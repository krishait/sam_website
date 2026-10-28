<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Sam\Auth\Auth;
use Sam\Core\Lang;
use Sam\Core\Request;
use Sam\Core\Router;
use Sam\Core\Session;

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
csp_header();

$request = Request::capture();
if ($request->isSecure()) {
    header('Strict-Transport-Security: max-age=31536000');
}

Session::start($request);
Session::ageOldInput();
Lang::boot($request);
Auth::boot($request);
if (Auth::check()) {
    \Sam\Domain\LoginStreak::touch(Auth::user()); // the day's first visit counts the login streak
}

$router = new Router();
(require BASE_PATH . '/routes.php')($router);
$router->dispatch($request);
