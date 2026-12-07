<?php

declare(strict_types=1);

use App\Core\Container;
use App\Core\Router;
use App\Helpers\Auth;
use App\Modules\Equipment\Controllers\OpenController;
use App\Modules\Equipment\Controllers\StaffController;
use App\Modules\Tickets\Controllers\AdminController;

return static function (Router $router, Container $container): void {
    $staff = static function () use ($container): StaffController {
        return new StaffController(
            $container->get(PDO::class),
            $container->get('config'),
            $container->get(Auth::class)
        );
    };
    $open = static function () use ($container): OpenController {
        return new OpenController(
            $container->get(PDO::class),
            $container->get('config')
        );
    };
    $admin = static function () use ($container): AdminController {
        return new AdminController(
            $container->get(PDO::class),
            $container->get('config'),
            $container->get(Auth::class)
        );
    };

    $router->map('GET', 'abrir', static function () use ($open): void {
        $open()->show();
    });
    $router->map('GET', 'admin/equipment', static function () use ($staff): void {
        $staff()->index();
    });
    $router->map('GET', 'admin/equipment/suggest', static function () use ($staff): void {
        $staff()->suggest();
    });
    $router->map('GET', 'admin/export', static function () use ($admin): void {
        $admin()->export();
    });

    $post = [
        'admin/equipment/regenerate' => 'regenerate',
        'admin/equipment/revoke' => 'revoke',
        'admin/equipment/organization' => 'assignOrganization',
        'admin/equipment/labels' => 'labels',
        'admin/equipment/label-size' => 'saveLabelSize',
    ];
    foreach ($post as $route => $method) {
        $router->map('POST', $route, static function () use ($staff, $method): void {
            $staff()->{$method}();
        });
        $router->map('GET', $route, static function (): void {
            redirect('/?route=admin/equipment');
        });
    }
};
