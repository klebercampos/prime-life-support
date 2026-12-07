<?php

declare(strict_types=1);

use App\Modules\Attachments\Controllers\FileController;
use App\Core\Container;
use App\Core\Router;
use App\Helpers\Auth;

return static function (Router $router, Container $container): void {
    $files = static function () use ($container): FileController {
        return new FileController(
            $container->get(PDO::class),
            $container->get('config'),
            $container->get(Auth::class)
        );
    };

    $download = static function () use ($files): void {
        $files()->download();
    };
    $view = static function () use ($files): void {
        $files()->view();
    };
    $router->map('GET', 'file/download', $download);
    $router->map('POST', 'file/download', $download);
    $router->map('GET', 'file/view', $view);
};
