<?php

declare(strict_types=1);

return [
    'name' => 'Attachments',
    'version' => '1.0.0',
    'depends' => [],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'attachments.download' => ['admin', 'agent', 'distributor', 'participant'],
    ],
    'menu' => [],
    'events' => [],
    'flag' => 'module.attachments.enabled',
    'migrations' => __DIR__ . '/migrations',
];
