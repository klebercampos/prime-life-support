<?php

declare(strict_types=1);

return [
    'name' => 'Tickets',
    'version' => '1.0.0',
    'depends' => ['Organizations', 'Equipment', 'Attachments', 'Participants'],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'tickets.manage' => ['admin', 'agent'],
        'tickets.reply' => ['admin', 'agent', 'distributor'],
    ],
    'menu' => [],
    'events' => [],
    'flag' => 'module.tickets.enabled',
    'migrations' => __DIR__ . '/migrations',
];
