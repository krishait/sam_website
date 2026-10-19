<?php
// Only for the built-in dev server:  php -S localhost:8080 -t public public/router.php
// Real files (css, js, images) are served as-is, everything else goes to index.php.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($path !== '/' && is_file(__DIR__ . $path) && !str_ends_with($path, '.php')) {
    return false;
}
require __DIR__ . '/index.php';
