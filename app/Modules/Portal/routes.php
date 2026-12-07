<?php

declare(strict_types=1);

use App\Modules\Portal\Controllers\TicketController;
use App\Core\Container;
use App\Core\Router;

return static function (Router $router, Container $container): void {
    $ticket = static function () use ($container): TicketController {
        return new TicketController($container->get(PDO::class), $container->get('config'));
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

    $router->map('GET', 'ticket/create', static function () use ($ticket): void {
        $ticket()->create();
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
    $router->map('GET', 'ticket/track', static function () use ($ticket): void {
        $ticket()->track();
    });
    $router->map('POST', 'ticket/lookup', static function () use ($ticket): void {
        $ticket()->lookup();
    });
    $router->map('GET', 'ticket/lookup', static function (): void {
        redirect('/?route=ticket/track');
    });
    $router->map('POST', 'ticket/message', static function () use ($ticket): void {
        $ticket()->addMessage();
    });
    $router->map('GET', 'ticket/message', static function (): void {
        redirect('/?route=ticket/track');
    });
};
