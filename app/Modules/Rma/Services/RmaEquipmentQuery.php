<?php

declare(strict_types=1);

namespace App\Modules\Rma\Services;

use PDO;

/**
 * RMA rows linked to an equipment, for the staff timeline only.
 */
final class RmaEquipmentQuery
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function staffTimeline(int $equipmentId): array
    {
        if ($equipmentId <= 0 || !$this->columnExists()) {
            return [];
        }
        $stmt = $this->db->prepare(
            'SELECT r.id, r.rma_number, r.status, r.action_required, r.date_issued, r.created_at, r.ticket_id, t.protocol
             FROM rma_records r
             INNER JOIN tickets t ON t.id = r.ticket_id
             WHERE r.equipment_id = :equipment
             ORDER BY r.created_at DESC, r.id DESC'
        );
        $stmt->execute(['equipment' => $equipmentId]);

        return $stmt->fetchAll() ?: [];
    }

    private function columnExists(): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'rma_records\' AND COLUMN_NAME = \'equipment_id\''
        );
        $stmt->execute();

        return (int) $stmt->fetchColumn() > 0;
    }
}
