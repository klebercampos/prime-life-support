<?php

declare(strict_types=1);

/**
 * Core do carregador de módulos: container, eventos, idioma, flags e o módulo Hello.
 *
 * Usage: php tests/test_core_modules.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Core\Container;
use App\Core\EventDispatcher;
use App\Core\FeatureFlags;
use App\Core\Kernel;
use App\Core\Lang;

$passed = 0;
$failed = 0;
$errors = [];

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed, $errors;
    if ($condition) {
        echo "[PASS] {$label}\n";
        $passed++;
        return;
    }
    echo "[FAIL] {$label}\n";
    $failed++;
    $errors[] = $label;
}

function section(string $title): void
{
    echo "\n=== {$title} ===\n";
}

echo "Prime Life Support — Core e contrato de módulos\n";
echo str_repeat('-', 52) . "\n";

section('Container e eventos');

$container = new Container();
$container->set('n', static fn (): int => 7);
assertTrue($container->get('n') === 7, 'Container devolve o serviço');
assertTrue($container->get('n') === 7, 'Container reutiliza a instância');

$events = new EventDispatcher();
$events->listen('sample', static fn (array $payload): int => (int) $payload['n'] + 1);
$events->listen('sample', static fn (array $payload): int => (int) $payload['n'] + 2);
assertTrue($events->dispatch('sample', ['n' => 10]) === [11, 12], 'Dispatcher síncrono preserva a ordem');
assertTrue($events->dispatch('absent', []) === [], 'Evento sem listener não falha');

section('Idioma e feature flag');

$lang = new Lang();
$lang->loadDir($root . '/app/Modules/Portal/lang');
assertTrue($lang->get('nav.new_ticket', 'pt-BR') === 'Abrir Chamado', 'Lang pt-BR do Portal');
assertTrue($lang->get('nav.new_ticket', 'en-US') === 'Open Ticket', 'Lang en-US do Portal');
assertTrue($lang->get('missing.key', 'pt-BR') === 'missing.key', 'Chave ausente devolve a própria chave');

$flags = new FeatureFlags();
assertTrue($flags->enabled('module.does_not_exist.enabled', true), 'Flag ausente permanece ligada');

$required = ['name', 'version', 'depends', 'routes', 'permissions', 'menu', 'events', 'flag', 'migrations'];
$expected = [
    'Access', 'Attachments', 'Dashboard', 'Equipment', 'Notifications', 'Organizations',
    'Participants', 'Portal', 'Rma', 'Tickets', 'Users',
];
$loadedNames = [];
foreach (glob($root . '/app/Modules/*/module.php') ?: [] as $file) {
    $manifest = require $file;
    $name = (string) ($manifest['name'] ?? '');
    $loadedNames[] = $name;
    foreach ($required as $key) {
        assertTrue(array_key_exists($key, $manifest), $name . ' declara ' . $key);
    }
    assertTrue(is_file((string) $manifest['routes']), $name . ' tem routes.php');
}
sort($loadedNames);
$expectSorted = $expected;
sort($expectSorted);
assertTrue($loadedNames === $expectSorted, 'Módulos desta etapa estão instalados');

section('Hello');

$helloDir = $root . '/app/Modules/Hello';
$removeHello = static function () use ($helloDir): void {
    foreach ([$helloDir . '/module.php', $helloDir . '/routes.php'] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    if (is_dir($helloDir)) {
        rmdir($helloDir);
    }
};
$removeHello();

try {
    mkdir($helloDir, 0777, true);
    file_put_contents($helloDir . '/module.php', <<<'PHP'
<?php
declare(strict_types=1);
return [
    'name' => 'Hello',
    'version' => '1.0.0',
    'depends' => [],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [],
    'menu' => [[
        'label_key' => 'hello.title',
        'label' => 'Hello',
        'href' => '/?route=hello',
        'permission' => 'public',
        'order' => 90,
        'active' => [['exact' => 'hello']],
    ]],
    'events' => [],
    'flag' => 'module.hello.enabled',
    'migrations' => __DIR__ . '/migrations',
];
PHP);
    file_put_contents($helloDir . '/routes.php', <<<'PHP'
<?php
declare(strict_types=1);
use App\Core\Container;
use App\Core\Router;
return static function (Router $router, Container $container): void {
    $router->map('GET', 'hello', static function (): void {
        $config = app_config();
        $pageTitle = 'Hello';
        $currentPath = 'hello';
        require dirname(__DIR__, 3) . '/views/layout/header.php';
        echo '<section class="hero"><h1 data-i18n="hello.title">Hello</h1></section>';
        require dirname(__DIR__, 3) . '/views/layout/footer.php';
    });
};
PHP);

    $pdo = db();
    $pdo->prepare('DELETE FROM settings WHERE `key` = :k')->execute(['k' => 'module.hello.enabled']);

    Kernel::reset();
    $on = Kernel::boot($root);
    $labels = array_map(static fn (array $item): string => (string) ($item['label_key'] ?? ''), $on->modules->menuFor(null));
    assertTrue(in_array('hello.title', $labels, true), 'Hello aparece no menu sem alterar o Core');
    assertTrue($on->router->has('GET', 'hello'), 'Hello registra a rota');
    assertTrue($on->modules->enabled('Portal'), 'Portal continua ligado');

    \App\Core\Settings::set('module.hello.enabled', '0');
    Kernel::reset();
    $off = Kernel::boot($root);
    $labelsOff = array_map(static fn (array $item): string => (string) ($item['label_key'] ?? ''), $off->modules->menuFor(null));
    assertTrue(!in_array('hello.title', $labelsOff, true), 'Hello desligado some do menu');
    assertTrue(!$off->router->has('GET', 'hello'), 'Hello desligado não registra rota');
    assertTrue($off->router->has('GET', 'ticket/create'), 'Desligar Hello não remove o Portal');
} finally {
    try {
        db()->prepare('DELETE FROM settings WHERE `key` = :k')->execute(['k' => 'module.hello.enabled']);
    } catch (Throwable) {
    }
    $removeHello();
    Kernel::reset();
}

assertTrue(!is_dir($helloDir), 'Hello foi removido depois da prova');

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
if ($failed > 0) {
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nCORE: FALHOU\n";
    exit(1);
}
echo "\nCORE: OK\n";
exit(0);
