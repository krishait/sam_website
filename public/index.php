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
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; script-src 'self'; form-action 'self' https://www.paypal.com https://www.sandbox.paypal.com; frame-ancestors 'none'; base-uri 'self'");

$request = Request::capture();
if ($request->isSecure()) {
    header('Strict-Transport-Security: max-age=31536000');
}

Session::start($request);
Session::ageOldInput();
Lang::boot($request);
Auth::boot($request);

$router = new Router();
(require BASE_PATH . '/routes.php')($router);
$router->dispatch($request);
