<?php

declare(strict_types=1);

use App\Core\Container;
use App\Core\Router;
use App\Modules\Access\Controllers\AccessController;

return static function (Router $router, Container $container): void {
    $access = static function () use ($container): AccessController {
        return new AccessController($container->get(PDO::class), $container->get('config'));
    };

    $router->map('GET', 'access/link', static function () use ($access): void {
        $access()->linkForm();
    });
    $router->map('POST', 'access/link', static function () use ($access): void {
        $access()->linkSubmit();
    });
    $router->map('GET', 'access/verify', static function () use ($access): void {
        $access()->verifyForm();
    });
    $router->map('POST', 'access/verify', static function () use ($access): void {
        $access()->verifySubmit();
    });
    $router->map('POST', 'access/resend', static function () use ($access): void {
        $access()->resend();
    });
    $router->map('GET', 'access/enter', static function () use ($access): void {
        $access()->enter();
    });
    $router->map('GET', 'access/tickets', static function () use ($access): void {
        $access()->tickets();
    });
    $router->map('GET', 'access/ticket', static function () use ($access): void {
        $access()->ticket();
    });
    $router->map('POST', 'access/message', static function () use ($access): void {
        $access()->message();
    });
};
