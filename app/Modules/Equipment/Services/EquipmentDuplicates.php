<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services;

use App\Modules\Tickets\Services\TicketEquipmentQuery;
use PDO;

/**
 * Existence of an open ticket for one equipment. No protocol, requester or message.
 */
final class EquipmentDuplicates
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array{exists: bool, count: int}
     */
    public function hasOpenTicket(int $equipmentId): array
    {
        if ($equipmentId <= 0) {
            return ['exists' => false, 'count' => 0];
        }
        $count = (new TicketEquipmentQuery($this->db))->openCount($equipmentId);

        return [
            'exists' => $count > 0,
            'count' => $count,
        ];
    }
}
