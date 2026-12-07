<?php

declare(strict_types=1);

namespace App\Core {

use App\Helpers\Auth;
use PDO;

/**
 * Boots the container, loads modules and dispatches the request.
 */
final class Kernel
{
    private static ?self $instance = null;

    public function __construct(
        public readonly Container $container,
        public readonly Router $router,
        public readonly EventDispatcher $events,
        public readonly FeatureFlags $flags,
        public readonly Lang $lang,
        public readonly ModuleLoader $modules,
        public readonly string $root
    ) {
    }

    public static function boot(string $root): self
    {
        $container = new Container();
        $container->set(PDO::class, static fn (): PDO => db());
        $container->set('config', static fn (): array => app_config());
        $container->set(Auth::class, static fn (Container $c): Auth => new Auth(
            $c->get(PDO::class),
            $c->get('config')
        ));

        $kernel = new self(
            $container,
            new Router(),
            new EventDispatcher(),
            new FeatureFlags(),
            new Lang(),
            new ModuleLoader(),
            $root
        );
        self::$instance = $kernel;
        $kernel->lang->loadDir($root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Core' . DIRECTORY_SEPARATOR . 'lang');
        $kernel->modules->load($root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Modules', $kernel);

        return $kernel;
    }

    public static function instance(): ?self
    {
        return self::$instance;
    }

    public static function reset(): void
    {
        self::$instance = null;
    }

    public function handle(string $route, string $method): void
    {
        if ($this->router->dispatch($method, $route)) {
            return;
        }

        $this->notFound();
    }

    private function notFound(): void
    {
        http_response_code(404);
        $config = app_config();
        $pageTitle = '404 | ' . $config['app']['name'];
        $currentPath = '404';
        require $this->root . '/views/layout/header.php';
        echo '<section class="hero"><p class="kicker">404</p><h1>404</h1><p class="hero__lead" data-i18n="common.not_found">Página não encontrada.</p></section>';
        require $this->root . '/views/layout/footer.php';
    }
}
}

namespace {
    if (!function_exists('app')) {
        function app(): ?\App\Core\Kernel
        {
            return \App\Core\Kernel::instance();
        }
    }

    /**
     * @param array<string, mixed> $payload
     * @return list<mixed>
     */
    function domain_event(string $name, array $payload = []): array
    {
        $kernel = app();
        if (!$kernel instanceof \App\Core\Kernel) {
            return [];
        }

        return $kernel->events->dispatch($name, $payload);
    }
}
