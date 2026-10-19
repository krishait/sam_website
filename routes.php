<?php
declare(strict_types=1);

use Sam\Controller\AuthController;
use Sam\Controller\CabinetController;
use Sam\Controller\CaseController;
use Sam\Controller\HomeController;
use Sam\Core\Router;

return static function (Router $r): void {
    $r->get('/', [HomeController::class, 'index']);
    $r->get('/lang/{code}', [HomeController::class, 'lang']);

    $r->get('/login', [AuthController::class, 'showLogin'], ['guest']);
    $r->post('/login', [AuthController::class, 'login'], ['guest']);
    $r->get('/login/2fa', [AuthController::class, 'showTwoFactor'], ['guest']);
    $r->post('/login/2fa', [AuthController::class, 'verifyTwoFactor'], ['guest']);
    $r->get('/register', [AuthController::class, 'showRegister'], ['guest']);
    $r->post('/register', [AuthController::class, 'register'], ['guest']);
    $r->get('/verify', [AuthController::class, 'verifyEmail']);
    $r->post('/logout', [AuthController::class, 'logout'], ['auth']);

    $r->get('/cabinet', [CabinetController::class, 'index'], ['auth']);
    $r->post('/cabinet/resend-verification', [AuthController::class, 'resendVerification'], ['auth']);
    $r->post('/cabinet/cases/{type}', [CaseController::class, 'open'], ['auth']);
    $r->post('/cabinet/bonus-server', [CaseController::class, 'selectServer'], ['auth']);
};
