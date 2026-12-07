<?php

declare(strict_types=1);

return [
    'name' => 'Notifications',
    'version' => '1.0.0',
    'depends' => [],
    'routes' => __DIR__ . '/routes.php',
    'permissions' => [
        'notifications.manage' => ['admin', 'agent'],
    ],
    'menu' => [
        [
            'label_key' => 'nav.notifications',
            'label' => 'Notificações',
            'href' => '/?route=admin/notifications',
            'permission' => 'staff',
            'order' => 60,
            'active' => [['exact' => 'admin/notifications']],
        ],
    ],
    'events' => [
        'ticket.created' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onTicketCreated'],
        'ticket.verification_requested' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onVerificationRequested'],
        'ticket.verified' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onTicketVerified'],
        'participant.verified' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onParticipantVerified'],
        'access.link_requested' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onAccessLinkRequested'],
        'ticket.status_changed' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onStatusChanged'],
        'ticket.assigned' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onAssigned'],
        'message.created' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onMessageCreated'],
        'ticket.merged' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onMerged'],
        'attachment.added' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onAttachmentAdded'],
        'participant.invited' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onParticipantInvited'],
        'rma.issued' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onRmaIssued'],
        'rma.status_changed' => [\App\Modules\Notifications\Listeners\DomainListener::class, 'onRmaStatusChanged'],
    ],
    'flag' => 'module.notifications.enabled',
    'migrations' => __DIR__ . '/migrations',
];
