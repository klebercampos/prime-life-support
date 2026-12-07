<?php

declare(strict_types=1);

/**
 * Route and menu sources after the front controller became a module loader.
 */
function app_route_blob(string $root): string
{
    $parts = [(string) file_get_contents($root . '/public/index.php')];
    foreach (glob($root . '/app/Modules/*/routes.php') ?: [] as $file) {
        $parts[] = (string) file_get_contents($file);
    }
    foreach (glob($root . '/app/Modules/*/module.php') ?: [] as $file) {
        $parts[] = (string) file_get_contents($file);
    }

    return implode("\n", $parts);
}

function app_ui_blob(string $root): string
{
    $parts = [(string) file_get_contents($root . '/views/layout/header.php')];
    foreach (glob($root . '/app/Modules/*/module.php') ?: [] as $file) {
        $parts[] = (string) file_get_contents($file);
    }

    return implode("\n", $parts);
}
