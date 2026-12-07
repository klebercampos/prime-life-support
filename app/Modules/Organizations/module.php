<?php

declare(strict_types=1);

return [
    'name' => 'Organizations',
    'version' => '1.0.0',
    'depends' => ['Users'],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'organizations.manage' => ['admin', 'agent'],
    ],
    'menu' => [
        [
            'label_key' => 'nav.organizations',
            'label' => 'Organizações',
            'href' => '/?route=admin/organizations',
            'permission' => 'staff',
            'order' => 50,
            'active' => [['prefix' => 'admin/organizations']],
        ],
    ],
    'events' => [],
    'flag' => 'module.organizations.enabled',
    'migrations' => __DIR__ . '/migrations',
];
