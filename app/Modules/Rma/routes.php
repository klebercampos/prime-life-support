<?php

declare(strict_types=1);

use App\Modules\Rma\Controllers\RmaController;
use App\Core\Container;
use App\Core\Router;
use App\Helpers\Auth;

return static function (Router $router, Container $container): void {
    $rma = static function () use ($container): RmaController {
        return new RmaController(
            $container->get(PDO::class),
            $container->get('config'),
            $container->get(Auth::class)
        );
    };

    $router->map('GET', 'rma/create', static function () use ($rma): void {
        $rma()->create();
    });
    $router->map('GET', 'rma/print', static function () use ($rma): void {
        $rma()->print();
    });

    $post = [
        'rma/store' => 'store',
        'rma/preview' => 'preview',
        'rma/lifecycle' => 'updateLifecycle',
        'rma/revise' => 'revise',
    ];
    foreach ($post as $route => $method) {
        $router->map('POST', $route, static function () use ($rma, $method): void {
            $rma()->{$method}();
        });
        $router->map('GET', $route, static function (): void {
            redirect('/?route=admin');
        });
    }
};
