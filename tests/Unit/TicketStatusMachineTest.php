<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Tickets\Services\TicketStatus;
use App\Modules\Tickets\Services\TicketStatusMachine;
use PHPUnit\Framework\TestCase;

final class TicketStatusMachineTest extends TestCase
{
    public function testUnverifiedOnlyGoesToOpen(): void
    {
        $machine = new TicketStatusMachine($this->createStub(\PDO::class));
        $this->assertTrue($machine->can(TicketStatus::UNVERIFIED, TicketStatus::OPEN));
        $this->assertFalse($machine->can(TicketStatus::UNVERIFIED, TicketStatus::IN_PROGRESS));
        $this->assertSame([TicketStatus::OPEN], $machine->allowedTargets(TicketStatus::UNVERIFIED));
    }

    public function testOpenCanReachUsualPath(): void
    {
        $machine = new TicketStatusMachine($this->createStub(\PDO::class));
        foreach ([
            TicketStatus::IN_REVIEW,
            TicketStatus::IN_PROGRESS,
            TicketStatus::WAITING_CUSTOMER,
            TicketStatus::RESOLVED,
            TicketStatus::CLOSED,
        ] as $to) {
            $this->assertTrue($machine->can(TicketStatus::OPEN, $to), $to);
        }
        $this->assertFalse($machine->can(TicketStatus::OPEN, TicketStatus::UNVERIFIED));
    }

    public function testClosedCanReopenButNotToUnverified(): void
    {
        $machine = new TicketStatusMachine($this->createStub(\PDO::class));
        $this->assertTrue($machine->can(TicketStatus::CLOSED, TicketStatus::OPEN));
        $this->assertFalse($machine->can(TicketStatus::CLOSED, TicketStatus::UNVERIFIED));
    }

    public function testSameStatusOnlyAllowedForClosed(): void
    {
        $machine = new TicketStatusMachine($this->createStub(\PDO::class));
        $this->assertTrue($machine->can(TicketStatus::CLOSED, TicketStatus::CLOSED));
        $this->assertFalse($machine->can(TicketStatus::OPEN, TicketStatus::OPEN));
    }
}
