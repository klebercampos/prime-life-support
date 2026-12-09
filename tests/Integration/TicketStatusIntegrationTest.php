<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Tickets\Repositories\Ticket;
use App\Modules\Tickets\Services\TicketStatus;
use App\Modules\Tickets\Services\TicketStatusMachine;
use RuntimeException;
use Tests\Support\IntegrationTestCase;

final class TicketStatusIntegrationTest extends IntegrationTestCase
{
    public function testTransitionPersistsAndRejectsIllegalMove(): void
    {
        $ticket = $this->fixtures->createTicket('status.qa@example.test', TicketStatus::OPEN);
        $row = (new Ticket($this->db))->findById($ticket['id']);
        $this->assertNotNull($row);

        $machine = new TicketStatusMachine($this->db);
        $machine->transition($row, TicketStatus::IN_PROGRESS, null, 'agent', 'QA Agent');
        $fresh = (new Ticket($this->db))->findById($ticket['id']);
        $this->assertSame(TicketStatus::IN_PROGRESS, TicketStatus::codeOf($fresh ?? []));

        $this->expectException(RuntimeException::class);
        $machine->transition($fresh ?? $row, TicketStatus::UNVERIFIED, null, 'agent', 'QA Agent');
    }
}
