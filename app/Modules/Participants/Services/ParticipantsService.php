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
}
