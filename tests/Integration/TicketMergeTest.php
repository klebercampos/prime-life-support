<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Helpers\Visibility;
use App\Modules\Tickets\Repositories\Ticket;
use App\Modules\Tickets\Services\TicketMerge;
use App\Modules\Tickets\Services\TicketStatus;
use Tests\Support\IntegrationTestCase;

final class TicketMergeTest extends IntegrationTestCase
{
    public function testMergeMovesPreserveOriginClosesWithMergedAndUndo(): void
    {
        $staff = $this->fixtures->seedStaffAndOrg();
        $source = $this->fixtures->createTicket('merge.source@example.test', TicketStatus::OPEN);
        $target = $this->fixtures->createTicket('merge.target@example.test', TicketStatus::OPEN);
        $tickets = new Ticket($this->db);

        $messageId = $tickets->addMessage(
            $source['id'],
            'CLIENT',
            'QA Source',
            'Message from source ticket',
            false,
            Visibility::EVERYONE
        );

        $merge = new TicketMerge($this->db);
        $actor = [
            'id' => $staff['admin_id'],
            'name' => 'QA Admin',
            'email' => 'qa.admin@example.test',
            'ip' => '127.0.0.1',
        ];
        $result = $merge->merge($source['id'], $target['id'], $actor);
        $this->assertTrue($result['ok'], json_encode($result) ?: 'merge failed');

        $sourceRow = $tickets->findById($source['id']);
        $this->assertNotNull($sourceRow);
        $this->assertSame(TicketStatus::CLOSED, TicketStatus::codeOf($sourceRow));
        $this->assertSame(TicketStatus::MERGED, TicketStatus::reasonOf($sourceRow));
        $this->assertSame($target['id'], (int) ($sourceRow['merged_into_ticket_id'] ?? 0));

        $msg = $this->db->prepare('SELECT ticket_id, origin_ticket_id FROM ticket_messages WHERE id = :id');
        $msg->execute(['id' => $messageId]);
        $moved = $msg->fetch();
        $this->assertNotFalse($moved);
        $this->assertSame($target['id'], (int) $moved['ticket_id']);
        $this->assertSame($source['id'], (int) $moved['origin_ticket_id']);

        $undo = $merge->undo($source['id'], $actor);
        $this->assertTrue($undo['ok']);

        $restoredMsg = $this->db->prepare('SELECT ticket_id, origin_ticket_id FROM ticket_messages WHERE id = :id');
        $restoredMsg->execute(['id' => $messageId]);
        $back = $restoredMsg->fetch();
        $this->assertNotFalse($back);
        $this->assertSame($source['id'], (int) $back['ticket_id']);

        $sourceAfter = $tickets->findById($source['id']);
        $this->assertSame(TicketStatus::OPEN, TicketStatus::codeOf($sourceAfter ?? []));
        $this->assertSame(0, (int) ($sourceAfter['merged_into_ticket_id'] ?? 0));
    }
}
