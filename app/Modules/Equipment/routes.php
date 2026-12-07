<?php

declare(strict_types=1);

use App\Modules\Tickets\Controllers\AdminController;
use App\Core\Container;
use App\Core\Router;
use App\Helpers\Auth;

return static function (Router $router, Container $container): void {
    $admin = static function () use ($container): AdminController {
        return new AdminController(
            $container->get(PDO::class),
            $container->get('config'),
            $container->get(Auth::class)
        );
    };

    $router->map('GET', 'admin/equipment', static function () use ($admin): void {
        $admin()->equipment();
    });
    $router->map('GET', 'admin/export', static function () use ($admin): void {
        $admin()->export();
    });
};
