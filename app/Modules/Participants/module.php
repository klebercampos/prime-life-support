<?php

declare(strict_types=1);

return [
    'name' => 'Participants',
    'version' => '1.0.0',
    'depends' => ['Organizations', 'Users'],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'participants.manage' => ['admin', 'agent'],
    ],
    'menu' => [],
    'events' => [],
    'flag' => 'module.participants.enabled',
    'migrations' => __DIR__ . '/migrations',
];
