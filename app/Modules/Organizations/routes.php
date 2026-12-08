<?php

declare(strict_types=1);

use App\Modules\Organizations\Controllers\OrganizationController;
use App\Core\Container;
use App\Core\Router;
use App\Helpers\Auth;

return static function (Router $router, Container $container): void {
    $orgs = static function () use ($container): OrganizationController {
        return new OrganizationController(
            $container->get(PDO::class),
            $container->get('config'),
            $container->get(Auth::class)
        );
    };

    $router->map('GET', 'admin/organizations', static function () use ($orgs): void {
        $orgs()->index();
    });
    $router->map('GET', 'admin/organizations/create', static function () use ($orgs): void {
        $orgs()->createForm();
    });
    $router->map('GET', 'admin/organizations/view', static function () use ($orgs): void {
        $orgs()->show();
    });

    $post = [
        'admin/organizations/store' => 'store',
        'admin/organizations/update' => 'update',
        'admin/organizations/deactivate' => 'deactivate',
        'admin/organizations/activate' => 'activate',
        'admin/organizations/contact' => 'storeContact',
        'admin/organizations/attach-user' => 'attachUser',
        'admin/organizations/detach-user' => 'detachUser',
    ];
    foreach ($post as $route => $method) {
        $router->map('POST', $route, static function () use ($orgs, $method): void {
            $orgs()->{$method}();
        });
        $router->map('GET', $route, static function (): void {
            redirect('/?route=admin/organizations');
        });
    }
};
