<?php

declare(strict_types=1);

/**
 * Front controller — Prime Life Science Support.
 * Routes are registered by module manifests.
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/config/database.php';

use App\Core\Kernel;

$route = trim((string) ($_GET['route'] ?? ''), '/');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($route === '') {
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $path = is_string($path) ? rawurldecode($path) : '/';
    $base = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '')));
    if ($base !== '/' && $base !== '.' && $base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base)) ?: '/';
    }
    $path = trim($path, '/');
    if ($path === 'abrir') {
        $route = 'abrir';
    }
}

// Health before module boot so ?route=health still returns JSON when a module fails to load.
// Prefer hitting /health (public/health.php) in production.
if ($route === 'health') {
    require dirname(__DIR__) . '/public/health.php';
}

Kernel::boot(dirname(__DIR__))->handle($route, $method);
