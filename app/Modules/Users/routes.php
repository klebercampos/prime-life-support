<?php

declare(strict_types=1);

use App\Modules\Users\Controllers\AuthController;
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

    $router->map('GET', 'admin/users', static function () use ($auth): void {
        $auth()->users();
    });
    $router->map('POST', 'admin/users/store', static function () use ($auth): void {
        $auth()->storeUser();
    });
    $router->map('GET', 'admin/users/store', static function (): void {
        redirect('/?route=admin/users');
    });
    $router->map('POST', 'admin/users/update', static function () use ($auth): void {
        $auth()->updateUser();
    });
    $router->map('GET', 'admin/users/update', static function (): void {
        redirect('/?route=admin/users');
    });
};
