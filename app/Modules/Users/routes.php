<?php

declare(strict_types=1);

use App\Modules\Users\Controllers\AuthController;
use App\Modules\Users\Controllers\UsersController;
use App\Core\Container;
use App\Core\Router;
use App\Helpers\Auth;

return static function (Router $router, Container $container): void {
    $auth = static function () use ($container): AuthController {
        return new AuthController(
            $container->get(PDO::class),
            $container->get('config'),
            $container->get(Auth::class)
        );
    };
    $users = static function () use ($container): UsersController {
        return new UsersController(
            $container->get(PDO::class),
            $container->get('config'),
            $container->get(Auth::class)
        );
    };

    $router->map('GET', 'auth/login', static function () use ($auth): void {
        $auth()->loginForm();
    });
    $router->map('POST', 'auth/login', static function () use ($auth): void {
        $auth()->login();
    });

    $logout = static function () use ($auth): void {
        $auth()->logout();
    };
    $router->map('GET', 'auth/logout', $logout);
    $router->map('POST', 'auth/logout', $logout);

    $router->map('GET', 'auth/forgot', static function () use ($auth): void {
        $auth()->forgotForm();
    });
    $router->map('POST', 'auth/forgot', static function () use ($auth): void {
        $auth()->forgot();
    });

    $router->map('GET', 'auth/reset', static function () use ($auth): void {
        $auth()->resetForm();
    });
    $router->map('POST', 'auth/reset', static function () use ($auth): void {
        $auth()->reset();
    });

    $router->map('GET', 'auth/password/change', static function () use ($auth): void {
        $auth()->changePasswordForm();
    });
    $router->map('POST', 'auth/password/change', static function () use ($auth): void {
        $auth()->changePassword();
    });

    $router->map('GET', 'admin/users', static function () use ($users): void {
        $users()->index();
    });

    $post = [
        'admin/users/store' => 'store',
        'admin/users/update' => 'update',
        'admin/users/finance' => 'toggleFinance',
        'admin/users/reset' => 'sendReset',
        'admin/users/force-password' => 'forcePassword',
    ];
    foreach ($post as $route => $method) {
        $router->map('POST', $route, static function () use ($users, $method): void {
            $users()->{$method}();
        });
        $router->map('GET', $route, static function (): void {
            redirect('/?route=admin/users');
        });
    }
};
