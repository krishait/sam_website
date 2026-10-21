<?php
declare(strict_types=1);

/*
 * Single entry point for every request and CLI script.
 * Everything outside public/ is never served by the web server.
 */

define('BASE_PATH', __DIR__);

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Sam\\')) {
        return;
    }
    $file = BASE_PATH . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require BASE_PATH . '/src/helpers.php';

use Sam\Core\Config;
use Sam\Core\ErrorHandler;

Config::load(BASE_PATH . '/config/config.php');
// Payment methods as set in the admin panel (non-secret settings only) win over config.php 'topup'.
Config::override(['topup' => \Sam\Repo\PaymentSettings::saved()]);

date_default_timezone_set(Config::get('app.timezone', 'Europe/Kyiv'));
mb_internal_encoding('UTF-8');

ErrorHandler::register((bool) Config::get('app.debug', false), BASE_PATH . '/storage/logs/app.log');
