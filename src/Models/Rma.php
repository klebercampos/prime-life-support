<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class Rma
{
    public const ACTIONS = ['Credit', 'Replace', 'Repair'];

    public const REASON_CODES = [
        1 => 'Wrong quantity received',
        2 => 'Wrong merchandise received',
        3 => 'Damaged in shipping',
        4 => 'Duplicate order',
        5 => 'Product defective',
        6 => 'Customer not satisfied',
        7 => 'Incorrect item ordered',
        8 => 'Incorrect quantity ordered',
        9 => 'Other',
    ];

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Sequential RMA number starting at 1001.
     */
    public function generateNumber(): string
    {
        $stmt = $this->db->query(
            'SELECT rma_number FROM rma_records ORDER BY id DESC LIMIT 1'
        );
        $last = $stmt->fetchColumn();

        $next = 1001;
        if (is_string($last) && preg_match('/(\d+)/', $last, $m)) {
            $next = max(1001, ((int) $m[1]) + 1);
        }

        return (string) $next;
    }

    /**
     * @param array{
     *   rma_number: string,
     *   ticket_id: int,
     *   date_issued: string,
     *   processed_by?: string,
     *   attention_to?: string,
     *   quantity?: int,
     *   po_number?: ?string,
     *   reason_code: int,
     *   action_required?: string,
     *   comments?: ?string,
     *   item_returned?: string,
     *   date_received?: ?string,
     *   credit_issued?: string,
     *   credit_amount?: ?float|?string,
     *   transaction_number?: ?string
     * } $data
     */
    public function create(array $data): int
    {
        $reason = (int) $data['reason_code'];
        if (!isset(self::REASON_CODES[$reason])) {
            throw new RuntimeException('Invalid reason_code');
        }

        $action = $data['action_required'] ?? 'Repair';
        if (!in_array($action, self::ACTIONS, true)) {
            throw new RuntimeException('Invalid action_required');
        }

        $itemReturned = $data['item_returned'] ?? 'No';
        if (!in_array($itemReturned, ['Yes', 'No'], true)) {
            $itemReturned = 'No';
        }

        $creditIssued = $data['credit_issued'] ?? 'No';
        if (!in_array($creditIssued, ['Yes', 'No'], true)) {
            $creditIssued = 'No';
        }

        $creditAmount = $data['credit_amount'] ?? null;
        if ($creditAmount === '' || $creditAmount === null) {
            $creditAmount = null;
        }

        $dateReceived = $data['date_received'] ?? null;
        if ($dateReceived === '') {
            $dateReceived = null;
        }

        $stmt = $this->db->prepare(
            'INSERT INTO rma_records
            (rma_number, ticket_id, date_issued, processed_by, attention_to, quantity, po_number,
             reason_code, action_required, comments, item_returned, date_received,
             credit_issued, credit_amount, transaction_number)
            VALUES
            (:rma_number, :ticket_id, :date_issued, :processed_by, :attention_to, :quantity, :po_number,
             :reason_code, :action_required, :comments, :item_returned, :date_received,
             :credit_issued, :credit_amount, :transaction_number)'
        );

        $stmt->execute([
            'rma_number' => $data['rma_number'],
            'ticket_id' => $data['ticket_id'],
            'date_issued' => $data['date_issued'],
            'processed_by' => $data['processed_by'] ?? 'Kleber Campos',
            'attention_to' => $data['attention_to'] ?? 'Decio Júnior',
            'quantity' => (int) ($data['quantity'] ?? 1),
            'po_number' => ($data['po_number'] ?? '') !== '' ? $data['po_number'] : null,
            'reason_code' => $reason,
            'action_required' => $action,
            'comments' => ($data['comments'] ?? '') !== '' ? $data['comments'] : null,
            'item_returned' => $itemReturned,
            'date_received' => $dateReceived,
            'credit_issued' => $creditIssued,
            'credit_amount' => $creditAmount,
            'transaction_number' => ($data['transaction_number'] ?? '') !== '' ? $data['transaction_number'] : null,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*,
                    t.protocol, t.status AS ticket_status, t.issue_description,
                    c.company_name, c.account_number, c.contact_person, c.email, c.phone,
                    c.address, c.city, c.state, c.zip_code, c.fax,
                    p.product_name, p.brand, p.model, p.item_number, p.serial_number,
                    p.purchase_origin
             FROM rma_records r
             INNER JOIN tickets t ON t.id = r.ticket_id
             INNER JOIN customers c ON c.id = t.customer_id
             INNER JOIN products p ON p.id = t.product_id
             WHERE r.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findByNumber(string $rmaNumber): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*,
                    t.protocol, t.status AS ticket_status, t.issue_description,
                    c.company_name, c.account_number, c.contact_person, c.email, c.phone,
                    c.address, c.city, c.state, c.zip_code, c.fax,
                    p.product_name, p.brand, p.model, p.item_number, p.serial_number,
                    p.purchase_origin
             FROM rma_records r
             INNER JOIN tickets t ON t.id = r.ticket_id
             INNER JOIN customers c ON c.id = t.customer_id
             INNER JOIN products p ON p.id = t.product_id
             WHERE r.rma_number = :rma_number
             LIMIT 1'
        );
        $stmt->execute(['rma_number' => $rmaNumber]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findByTicketId(int $ticketId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM rma_records WHERE ticket_id = :ticket_id ORDER BY id DESC'
        );
        $stmt->execute(['ticket_id' => $ticketId]);

        return $stmt->fetchAll();
    }

    public static function reasonLabel(int $code): string
    {
        return self::REASON_CODES[$code] ?? 'Other';
    }
}
