<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class RmaItem
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array{
     *   rma_id: int,
     *   line_number?: int,
     *   quantity?: int,
     *   item_number?: ?string,
     *   description: string,
     *   po_number?: ?string,
     *   serial_number?: ?string,
     *   reason_code: int,
     *   action_required?: string,
     *   replacement_serial_number?: ?string
     * } $data
     */
    public function create(array $data): int
    {
        $reason = (int) $data['reason_code'];
        if (!isset(Rma::REASON_CODES[$reason])) {
            throw new RuntimeException('Invalid reason_code');
        }
        $action = (string) ($data['action_required'] ?? 'Repair');
        if (!in_array($action, Rma::ACTIONS, true)) {
            throw new RuntimeException('Invalid action_required');
        }

        $stmt = $this->db->prepare(
            'INSERT INTO rma_items
            (rma_id, line_number, quantity, item_number, description, po_number, serial_number,
             reason_code, action_required, replacement_serial_number)
            VALUES
            (:rma_id, :line_number, :quantity, :item_number, :description, :po_number, :serial_number,
             :reason_code, :action_required, :replacement_serial_number)'
        );
        $stmt->execute([
            'rma_id' => (int) $data['rma_id'],
            'line_number' => (int) ($data['line_number'] ?? 1),
            'quantity' => max(1, (int) ($data['quantity'] ?? 1)),
            'item_number' => $this->nullIfEmpty($data['item_number'] ?? null),
            'description' => trim((string) $data['description']),
            'po_number' => $this->nullIfEmpty($data['po_number'] ?? null),
            'serial_number' => $this->nullIfEmpty($data['serial_number'] ?? null),
            'reason_code' => $reason,
            'action_required' => $action,
            'replacement_serial_number' => $this->nullIfEmpty($data['replacement_serial_number'] ?? null),
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByRma(int $rmaId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM rma_items WHERE rma_id = :rma_id ORDER BY line_number ASC, id ASC'
        );
        $stmt->execute(['rma_id' => $rmaId]);
        return $stmt->fetchAll();
    }

    public function updateReplacementSerial(int $itemId, ?string $serial): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE rma_items SET replacement_serial_number = :serial WHERE id = :id'
        );
        return $stmt->execute([
            'id' => $itemId,
            'serial' => $this->nullIfEmpty($serial),
        ]);
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }
}
