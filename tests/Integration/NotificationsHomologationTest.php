<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Settings;
use App\Modules\Notifications\Services\NotificationService;
use Tests\Support\IntegrationTestCase;

final class NotificationsHomologationTest extends IntegrationTestCase
{
    public function testHomologationEnqueuesOneRowPerRealRecipientWithoutFanout(): void
    {
        Settings::set('notifications.enabled', '1');
        Settings::set('notifications.homologation_mode', '1');
        Settings::set('notifications.homologation_recipients', 'qa.inbox.a@example.test,qa.inbox.b@example.test');

        $config = require $this->root . '/config/config.php';
        $config['notifications']['enabled'] = true;
        $config['notifications']['homologation_mode'] = true;
        $config['notifications']['homologation_recipients'] = 'qa.inbox.a@example.test,qa.inbox.b@example.test';
        $config['notifications']['process_after_enqueue'] = false;

        $service = new NotificationService($this->db, $config);
        $this->assertTrue($service->isHomologationMode());

        $first = $service->enqueue([
            'event_type' => 'ticket.created',
            'template_key' => 'ticket_created_staff',
            'recipient_email' => 'real.one@example.test',
            'recipient_name' => 'Real One',
            'subject' => 'Ticket created',
            'body_html' => '<p>Hello</p>',
            'body_text' => 'Hello',
        ]);
        $second = $service->enqueue([
            'event_type' => 'ticket.created',
            'template_key' => 'ticket_created_staff',
            'recipient_email' => 'real.two@example.test',
            'recipient_name' => 'Real Two',
            'subject' => 'Ticket created',
            'body_html' => '<p>Hello</p>',
            'body_text' => 'Hello',
        ]);

        $this->assertTrue($first['ok']);
        $this->assertTrue($second['ok']);
        $this->assertNotSame($first['id'], $second['id']);

        $count = (int) $this->db->query('SELECT COUNT(*) FROM notification_outbox')->fetchColumn();
        $this->assertSame(2, $count);

        $subjects = $this->db->query('SELECT subject FROM notification_outbox ORDER BY id ASC')->fetchAll();
        foreach ($subjects as $row) {
            $this->assertStringContainsString('[TESTE]', (string) ($row['subject'] ?? ''));
        }
    }
}
