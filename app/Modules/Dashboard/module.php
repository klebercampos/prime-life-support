<?php

declare(strict_types=1);

return [
    'name' => 'Dashboard',
    'version' => '1.0.0',
    'depends' => ['Tickets', 'Rma', 'Organizations'],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'dashboard.view' => ['admin', 'agent', 'distributor'],
    ],
    'menu' => [
        [
            'label_key' => 'nav.distributor_portal',
            'label' => 'Portal Distribuidor',
            'href' => '/?route=admin',
            'permission' => 'distributor',
            'order' => 30,
            'active' => [['exact' => 'admin'], ['prefix' => 'admin/ticket']],
        ],
        [
            'label_key' => 'nav.admin',
            'label' => 'Painel Prime Life',
            'href' => '/?route=admin',
            'permission' => 'staff',
            'order' => 30,
            'active' => [['exact' => 'admin'], ['prefix' => 'admin/ticket']],
        ],
    ],
    'events' => [],
    'flag' => 'module.dashboard.enabled',
    'migrations' => __DIR__ . '/migrations',
];
