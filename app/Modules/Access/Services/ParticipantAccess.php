<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Helpers\Visibility;
use App\Modules\Participants\Services\ParticipantsService;
use App\Modules\Rma\Repositories\Rma;
use App\Modules\Tickets\Repositories\Ticket;
use App\Modules\Tickets\Repositories\TicketEvent;
use App\Modules\Tickets\Services\TicketStatus;
use PDO;

/**
 * What an active participant is allowed to see. Internal notes and events never pass.
 */
final class ParticipantAccess
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return list<array{id: int, protocol: string, status_code: string, updated_at: string}>
     */
    public function listFor(string $email): array
    {
        $tickets = new Ticket($this->db);
        $out = [];
        foreach ((new ParticipantsService($this->db))->activeTicketIds($email) as $id) {
            $ticket = $tickets->findById($id);
            if ($ticket === null || TicketStatus::codeOf($ticket) === TicketStatus::UNVERIFIED) {
                continue;
            }
            $out[] = [
                'id' => (int) $ticket['id'],
                'protocol' => (string) ($ticket['protocol'] ?? ''),
                'status_code' => TicketStatus::codeOf($ticket),
                'updated_at' => (string) ($ticket['updated_at'] ?? ''),
            ];
        }

        return $out;
    }

    public function idForProtocol(string $email, string $protocol): ?int
    {
        $protocol = strtoupper(trim($protocol));
        if ($protocol === '') {
            return null;
        }
        foreach ($this->listFor($email) as $row) {
            if (strtoupper($row['protocol']) === $protocol) {
                return $row['id'];
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function present(int $ticketId, string $email): ?array
    {
        if ($ticketId <= 0 || !$this->canOpen($ticketId, $email)) {
            return null;
        }
        $tickets = new Ticket($this->db);
        $ticket = $tickets->findById($ticketId);
        if ($ticket === null || TicketStatus::codeOf($ticket) === TicketStatus::UNVERIFIED) {
            return null;
        }

        $allowed = Visibility::allowedForViewer('end_customer');
        $messages = $this->withoutInternal($tickets->getMessages($ticketId, false, $allowed));
        $attachments = $this->withoutInternal($tickets->getAttachments($ticketId, $allowed));
        $events = $this->withoutInternal((new TicketEvent($this->db))->listByTicket($ticketId, $allowed));

        return [
            'ticket' => $ticket,
            'messages' => $messages,
            'attachments' => $attachments,
            'events' => $events,
            'rmas' => $this->rmas($ticketId),
        ];
    }

    public function canOpen(int $ticketId, string $email): bool
    {
        return (new ParticipantsService($this->db))->isActive($ticketId, $email);
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function withoutInternal(array $rows): array
    {
        $kept = [];
        foreach ($rows as $row) {
            if (Visibility::isInternal((string) ($row['visibility'] ?? ''))) {
                continue;
            }
            $kept[] = $row;
        }

        return $kept;
    }

    /**
     * @return list<array{rma_number: string, status: string, date_issued: string, tracking_number: string, shipping_carrier: string, snapshot_json: mixed}>
     */
    private function rmas(int $ticketId): array
    {
        $out = [];
        foreach ((new Rma($this->db))->findByTicketId($ticketId) as $row) {
            $out[] = [
                'rma_number' => (string) ($row['rma_number'] ?? ''),
                'status' => (string) ($row['status'] ?? ''),
                'date_issued' => (string) ($row['date_issued'] ?? ''),
                'tracking_number' => (string) ($row['tracking_number'] ?? ''),
                'shipping_carrier' => (string) ($row['shipping_carrier'] ?? ''),
                'snapshot_json' => $row['snapshot_json'] ?? null,
            ];
        }

        return $out;
    }
}
