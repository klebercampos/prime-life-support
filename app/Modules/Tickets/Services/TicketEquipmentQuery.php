<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Services;

use PDO;

/**
 * Ticket facts other modules may ask for. Counts never include protocol or requester.
 */
final class TicketEquipmentQuery
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function openCount(int $equipmentId): int
    {
        if ($equipmentId <= 0 || !$this->columnExists('tickets', 'equipment_id')) {
            return 0;
        }
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM tickets
             WHERE equipment_id = :equipment
               AND ' . self::openSql()
        );
        $stmt->execute(['equipment' => $equipmentId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Points the new ticket at the earliest other open ticket for the same equipment.
     */
    public function markDuplicate(int $ticketId, int $equipmentId): void
    {
        if (
            $ticketId <= 0
            || $equipmentId <= 0
            || !$this->columnExists('tickets', 'equipment_id')
            || !$this->columnExists('tickets', 'possible_duplicate_of')
        ) {
            return;
        }
        $stmt = $this->db->prepare(
            'SELECT id FROM tickets
             WHERE equipment_id = :equipment
               AND id <> :id
               AND ' . self::openSql() . '
             ORDER BY id ASC
             LIMIT 1'
        );
        $stmt->execute(['equipment' => $equipmentId, 'id' => $ticketId]);
        $other = $stmt->fetchColumn();
        if ($other === false) {
            return;
        }
        $update = $this->db->prepare(
            'UPDATE tickets
             SET possible_duplicate_of = :other
             WHERE id = :id AND possible_duplicate_of IS NULL'
        );
        $update->execute(['other' => (int) $other, 'id' => $ticketId]);
    }

    /**
     * Staff timeline. No message body and no requester e-mail.
     *
     * @return list<array<string, mixed>>
     */
    public function staffTimeline(int $equipmentId): array
    {
        if ($equipmentId <= 0 || !$this->columnExists('tickets', 'equipment_id')) {
            return [];
        }
        $stmt = $this->db->prepare(
            'SELECT t.id, t.protocol, t.status_code, t.status, t.created_at, c.company_name
             FROM tickets t
             INNER JOIN customers c ON c.id = t.customer_id
             WHERE t.equipment_id = :equipment
               AND (t.status_code IS NULL OR t.status_code <> \'unverified\')
             ORDER BY t.created_at DESC, t.id DESC'
        );
        $stmt->execute(['equipment' => $equipmentId]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Open means not closed and not still unverified.
     */
    public static function openSql(): string
    {
        return "(
            (status_code IS NOT NULL AND status_code NOT IN ('closed', 'unverified'))
            OR (status_code IS NULL AND status NOT IN ('Concluído', 'Cancelado'))
        )";
    }

    private function columnExists(string $table, string $column): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
        );
        $stmt->execute(['t' => $table, 'c' => $column]);

        return (int) $stmt->fetchColumn() > 0;
    }
}
