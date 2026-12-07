<?php

declare(strict_types=1);

use App\Modules\Portal\Controllers\FollowController;
use App\Modules\Portal\Controllers\TicketController;
use App\Core\Container;
use App\Core\Router;

return static function (Router $router, Container $container): void {
    $ticket = static function () use ($container): TicketController {
        return new TicketController($container->get(PDO::class), $container->get('config'));
    };
    $follow = static function () use ($container): FollowController {
        return new FollowController($container->get(PDO::class), $container->get('config'));
    };

    $home = static function (): void {
        $config = app_config();
        $pageTitle = $config['app']['name'];
        $currentPath = 'home';
        require dirname(__DIR__, 3) . '/views/layout/header.php';
        require __DIR__ . '/Views/home.php';
        require dirname(__DIR__, 3) . '/views/layout/footer.php';
    };

    $router->map('GET', '', $home);
    $router->map('GET', 'home', $home);

    $router->map('GET', 'abrir', static function () use ($ticket): void {
        $ticket()->create();
    });
    $router->map('GET', 'ticket/create', static function () use ($ticket): void {
        $ticket()->create();
    });
    $router->map('POST', 'ticket/duplicate', static function () use ($ticket): void {
        $ticket()->duplicate();
    });
    $router->map('POST', 'ticket/store', static function () use ($ticket): void {
        $ticket()->store();
    });
    $router->map('GET', 'ticket/store', static function (): void {
        redirect('/?route=ticket/create');
    });
    $router->map('GET', 'ticket/receipt', static function () use ($ticket): void {
        $ticket()->receipt();
    });
    $router->map('GET', 'ticket/track', static function () use ($follow): void {
        $follow()->track();
    });
    $router->map('POST', 'ticket/lookup', static function () use ($follow): void {
        $follow()->lookup();
    });
    $router->map('GET', 'ticket/lookup', static function (): void {
        redirect('/?route=ticket/track');
    });
    $router->map('GET', 'ticket/privacy', static function () use ($follow): void {
        $follow()->privacy();
    });
    $router->map('GET', 'ticket/ready', static function () use ($follow): void {
        $follow()->ready();
    });
    $router->map('GET', 'ticket/rma-pdf', static function () use ($follow): void {
        $follow()->pdf();
    });
    $router->map('POST', 'ticket/tracking', static function () use ($follow): void {
        $follow()->tracking();
    });
    $router->map('POST', 'ticket/invite', static function () use ($follow): void {
        $follow()->invite();
    });

    $router->map('GET', 'access/link', static function () use ($follow): void {
        $follow()->track();
    });
    $router->map('POST', 'access/link', static function () use ($follow): void {
        $follow()->lookup();
    });
    $router->map('GET', 'access/verify', static function () use ($follow): void {
        $follow()->verifyForm();
    });
    $router->map('POST', 'access/verify', static function () use ($follow): void {
        $follow()->verifySubmit();
    });
    $router->map('POST', 'access/resend', static function () use ($follow): void {
        $follow()->resend();
    });
    $router->map('GET', 'access/enter', static function () use ($follow): void {
        $follow()->enter();
    });
    $router->map('GET', 'access/tickets', static function () use ($follow): void {
        $follow()->tickets();
    });
    $router->map('GET', 'access/ticket', static function () use ($follow): void {
        $follow()->ticket();
    });
    $router->map('POST', 'access/message', static function () use ($follow): void {
        $follow()->message();
    });
};
