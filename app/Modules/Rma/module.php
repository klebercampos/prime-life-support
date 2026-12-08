<?php

declare(strict_types=1);

return [
    'name' => 'Rma',
    'version' => '1.0.0',
    'depends' => ['Tickets', 'Equipment'],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'rma.issue' => ['admin', 'agent'],
        'rma.finance' => ['admin', 'finance'],
    ],
    'menu' => [],
    'events' => [],
    'flag' => 'module.rma.enabled',
    'migrations' => __DIR__ . '/migrations',
];
