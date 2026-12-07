<?php

declare(strict_types=1);

return [
    'name' => 'Portal',
    'version' => '1.0.0',
    'depends' => ['Tickets', 'Attachments', 'Equipment', 'Access'],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'portal.open' => ['public'],
        'portal.track' => ['public'],
    ],
    'menu' => [
        [
            'label_key' => 'nav.new_ticket',
            'label' => 'Abrir Chamado',
            'href' => '/?route=ticket/create',
            'permission' => 'public',
            'order' => 10,
            'active' => [['exact' => 'ticket/create']],
        ],
        [
            'label_key' => 'nav.track_ticket',
            'label' => 'Acompanhar Chamado',
            'href' => '/?route=ticket/track',
            'permission' => 'public',
            'order' => 20,
            'active' => [['exact' => 'ticket/track']],
        ],
    ],
    'events' => [],
    'flag' => 'module.portal.enabled',
    'migrations' => __DIR__ . '/migrations',
];
