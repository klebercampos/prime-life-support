<?php

declare(strict_types=1);

return [
    'name' => 'Equipment',
    'version' => '1.0.0',
    'depends' => [],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'equipment.view' => ['admin', 'agent'],
    ],
    'menu' => [
        [
            'label_key' => 'admin.equipment',
            'label' => 'Histórico de equipamento',
            'href' => '/?route=admin/equipment',
            'permission' => 'staff',
            'order' => 40,
            'active' => [['exact' => 'admin/equipment']],
        ],
    ],
    'events' => [],
    'flag' => 'module.equipment.enabled',
    'migrations' => __DIR__ . '/migrations',
];
