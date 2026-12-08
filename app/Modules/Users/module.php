<?php

declare(strict_types=1);

return [
    'name' => 'Users',
    'version' => '1.0.0',
    'depends' => [],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'users.manage' => ['admin'],
    ],
    'menu' => [
        [
            'label_key' => 'nav.users',
            'label' => 'Usuários',
            'href' => '/?route=admin/users',
            'permission' => 'admin',
            'order' => 70,
            'active' => [['prefix' => 'admin/users']],
        ],
    ],
    'events' => [],
    'flag' => 'module.users.enabled',
    'migrations' => __DIR__ . '/migrations',
];
