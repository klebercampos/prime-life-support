<?php

declare(strict_types=1);

/**
 * PSR-4 autoload for App\ classes.
 * New code lives under app/; legacy classes remain under src/.
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    $root = dirname(__DIR__, 2);
    foreach ([$root . '/app/' . $relative, $root . '/src/' . $relative] as $path) {
        if (is_file($path)) {
            require_once $path;
            return;
        }
    }
});
