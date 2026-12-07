<?php

declare(strict_types=1);

use App\Core\Container;
use App\Core\Router;
use App\Helpers\Auth;
use App\Modules\Dashboard\Controllers\DashboardController;

return static function (Router $router, Container $container): void {
    $dashboard = static function () use ($container): DashboardController {
        return new DashboardController(
            $container->get(PDO::class),
            $container->get('config'),
            $container->get(Auth::class)
        );
    };

    $router->map('GET', 'admin', static function () use ($dashboard): void {
        $dashboard()->index();
    });
    $router->map('POST', 'admin/views', static function () use ($dashboard): void {
        $dashboard()->saveView();
    });
    $router->map('POST', 'admin/views/delete', static function () use ($dashboard): void {
        $dashboard()->deleteView();
    });
};
