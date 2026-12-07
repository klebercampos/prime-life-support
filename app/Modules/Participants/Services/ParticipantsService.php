<?php

declare(strict_types=1);

namespace App\Modules\Participants\Services;

use App\Modules\Participants\Repositories\TicketParticipant;
use PDO;

/**
 * Public API for adding and removing ticket participants.
 */
final class ParticipantsService
{
    public const ROLES = TicketParticipant::ROLES;

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function add(array $data): int
    {
        return (new TicketParticipant($this->db))->add($data);
    }

    public function remove(int $id): bool
    {
        return (new TicketParticipant($this->db))->remove($id);
    }

    public function addEmail(
        int $ticketId,
        string $email,
        string $name,
        string $status = 'pending',
        string $role = 'end_customer',
        int $max = 10
    ): int {
        return (new TicketParticipant($this->db))->addEmail($ticketId, $email, $name, $status, $role, $max);
    }

    public function activate(int $id): void
    {
        (new TicketParticipant($this->db))->activate($id);
    }

    public function retire(int $id): ?string
    {
        return (new TicketParticipant($this->db))->retire($id);
    }

    public function isActive(int $ticketId, string $email): bool
    {
        return (new TicketParticipant($this->db))->isActive($ticketId, $email);
    }

    /**
     * @return list<int>
     */
    public function activeTicketIds(string $email): array
    {
        return (new TicketParticipant($this->db))->activeTicketIds($email);
    }

    /**
     * @return list<int>
     */
    public function participantIdsForEmail(string $email): array
    {
        return (new TicketParticipant($this->db))->participantIdsForEmail($email);
    }

    /**
     * @return list<string>
     */
    public function emailsForTicket(int $ticketId): array
    {
        return (new TicketParticipant($this->db))->emailsForTicket($ticketId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByTicketEmail(int $ticketId, string $email): ?array
    {
        return (new TicketParticipant($this->db))->findByTicketEmail($ticketId, $email);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return (new TicketParticipant($this->db))->findById($id);
    }
}
