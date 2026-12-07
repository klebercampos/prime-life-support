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

    $router->map('GET', 'admin/ticket', static function () use ($admin): void {
        $admin()->show();
    });

    $post = [
        'admin/status' => 'updateStatus',
        'admin/assign' => 'assign',
        'admin/claim' => 'claim',
        'admin/reply' => 'reply',
        'admin/note' => 'note',
        'admin/merge' => 'merge',
        'admin/merge/undo' => 'undoMerge',
    ];
    foreach ($post as $route => $method) {
        $router->map('POST', $route, static function () use ($admin, $method): void {
            $admin()->{$method}();
        });
        $router->map('GET', $route, static function (): void {
            redirect('/?route=admin');
        });
    }
};
