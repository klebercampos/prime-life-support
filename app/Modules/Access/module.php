<?php

declare(strict_types=1);

return [
    'name' => 'Access',
    'version' => '1.0.0',
    'depends' => ['Tickets', 'Participants', 'Notifications'],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'access.link' => ['public'],
        'access.participant' => ['participant'],
    ],
    'menu' => [],
    'events' => [],
    'flag' => 'module.access.enabled',
    'migrations' => __DIR__ . '/migrations',
];
