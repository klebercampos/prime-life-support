<?php

declare(strict_types=1);

namespace App\Modules\Rma\Repositories;

use App\Core\ValueSet;
use PDO;
use RuntimeException;

final class Rma
{
    public const ACTIONS = ['Credit', 'Replace', 'Repair'];

    public const STATUSES = [
        'draft',
        'issued',
        'awaiting_shipment',
        'in_transit',
        'received',
        'under_evaluation',
        'replacement_approved',
        'credit_approved',
        'returned_repaired',
        'closed',
        'cancelled',
    ];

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
     * Ignores revision suffixes (e.g. 1005-v2) when computing the next base number.
     */
    public function generateNumber(): string
    {
        $stmt = $this->db->query(
            "SELECT MAX(CAST(rma_number AS UNSIGNED)) FROM rma_records
             WHERE rma_number REGEXP '^[0-9]+$'"
        );
        $last = $stmt->fetchColumn();

        $next = 1001;
        if ($last !== false && $last !== null && (int) $last >= 1001) {
            $next = ((int) $last) + 1;
        }

        return (string) $next;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $reason = (int) $data['reason_code'];
        if (!isset(self::REASON_CODES[$reason])) {
            throw new RuntimeException('Invalid reason_code');
        }

        $action = (string) ($data['action_required'] ?? 'Repair');
        ValueSet::assert('rma_action', $action);

        $itemReturned = (string) ($data['item_returned'] ?? 'No');
        if (!ValueSet::allows('yes_no', $itemReturned)) {
            $itemReturned = 'No';
        }

        $creditIssued = (string) ($data['credit_issued'] ?? 'No');
        if (!ValueSet::allows('yes_no', $creditIssued)) {
            $creditIssued = 'No';
        }

        $status = (string) ($data['status'] ?? 'issued');
        if (!in_array($status, self::STATUSES, true)) {
            $status = 'issued';
        }

        $creditAmount = $data['credit_amount'] ?? null;
        if ($creditAmount === '' || $creditAmount === null) {
            $creditAmount = null;
        }

        $dateReceived = $data['date_received'] ?? null;
        if ($dateReceived === '') {
            $dateReceived = null;
        }

        $creditDate = $data['credit_date_issued'] ?? null;
        if ($creditDate === '') {
            $creditDate = null;
        }

        $special = $data['special_comments'] ?? ($data['comments'] ?? null);
        if ($special === '') {
            $special = null;
        }
        $financial = $data['financial_comments'] ?? null;
        if ($financial === '') {
            $financial = null;
        }

        $snapshot = $data['snapshot'] ?? ($data['snapshot_json'] ?? null);
        if (is_array($snapshot)) {
            $snapshot = json_encode($snapshot, JSON_UNESCAPED_UNICODE);
        }

        $linkEquipment = $this->hasEquipmentColumn();
        $equipmentColumn = $linkEquipment ? ', equipment_id' : '';
        $equipmentValue = $linkEquipment
            ? ', (SELECT equipment_id FROM tickets WHERE id = :ticket_id_for_equipment)'
            : '';
        $stmt = $this->db->prepare(
            'INSERT INTO rma_records
            (rma_number, ticket_id, company_organization_id, snapshot_json, date_issued, processed_by, attention_to,
             quantity, po_number, reason_code, action_required, comments, special_comments, financial_comments,
             item_returned, date_received, credit_issued, credit_amount, credit_date_issued, credit_issued_by,
             transaction_number, status, version, parent_rma_id, revision_reason,
             shipping_carrier, tracking_number, shipped_at, evaluated_at, evaluation_notes' . $equipmentColumn . ')
            VALUES
            (:rma_number, :ticket_id, :company_organization_id, :snapshot_json, :date_issued, :processed_by, :attention_to,
             :quantity, :po_number, :reason_code, :action_required, :comments, :special_comments, :financial_comments,
             :item_returned, :date_received, :credit_issued, :credit_amount, :credit_date_issued, :credit_issued_by,
             :transaction_number, :status, :version, :parent_rma_id, :revision_reason,
             :shipping_carrier, :tracking_number, :shipped_at, :evaluated_at, :evaluation_notes' . $equipmentValue . ')'
        );

        $params = [
            'rma_number' => $data['rma_number'],
            'ticket_id' => $data['ticket_id'],
            'company_organization_id' => $data['company_organization_id'] ?? null,
            'snapshot_json' => $snapshot,
            'date_issued' => $data['date_issued'],
            'processed_by' => $data['processed_by'] ?? 'Kleber Campos',
            'attention_to' => $data['attention_to'] ?? 'Decio Júnior',
            'quantity' => (int) ($data['quantity'] ?? 1),
            'po_number' => ($data['po_number'] ?? '') !== '' ? $data['po_number'] : null,
            'reason_code' => $reason,
            'action_required' => $action,
            'comments' => $special,
            'special_comments' => $special,
            'financial_comments' => $financial,
            'item_returned' => $itemReturned,
            'date_received' => $dateReceived,
            'credit_issued' => $creditIssued,
            'credit_amount' => $creditAmount,
            'credit_date_issued' => $creditDate,
            'credit_issued_by' => ($data['credit_issued_by'] ?? '') !== '' ? $data['credit_issued_by'] : null,
            'transaction_number' => ($data['transaction_number'] ?? '') !== '' ? $data['transaction_number'] : null,
            'status' => $status,
            'version' => (int) ($data['version'] ?? 1),
            'parent_rma_id' => $data['parent_rma_id'] ?? null,
            'revision_reason' => ($data['revision_reason'] ?? '') !== '' ? $data['revision_reason'] : null,
            'shipping_carrier' => ($data['shipping_carrier'] ?? '') !== '' ? $data['shipping_carrier'] : null,
            'tracking_number' => ($data['tracking_number'] ?? '') !== '' ? $data['tracking_number'] : null,
            'shipped_at' => ($data['shipped_at'] ?? '') !== '' ? $data['shipped_at'] : null,
            'evaluated_at' => ($data['evaluated_at'] ?? '') !== '' ? $data['evaluated_at'] : null,
            'evaluation_notes' => ($data['evaluation_notes'] ?? '') !== '' ? $data['evaluation_notes'] : null,
        ];
        if ($linkEquipment) {
            $params['ticket_id_for_equipment'] = $data['ticket_id'];
        }
        $stmt->execute($params);

        return (int) $this->db->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*,
                    t.protocol, t.status AS ticket_status, t.issue_description,
                    c.company_name AS ticket_company_name, c.account_number AS ticket_account_number,
                    c.contact_person, c.email AS ticket_email, c.phone AS ticket_phone,
                    c.address AS ticket_address, c.city AS ticket_city, c.state AS ticket_state,
                    c.zip_code AS ticket_zip_code, c.fax AS ticket_fax,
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
        if ($row === false) {
            return null;
        }

        return $this->hydrateDisplayFields($row);
    }

    public function findByNumber(string $rmaNumber): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT r.*,
                    t.protocol, t.status AS ticket_status, t.issue_description,
                    c.company_name AS ticket_company_name, c.account_number AS ticket_account_number,
                    c.contact_person, c.email AS ticket_email, c.phone AS ticket_phone,
                    c.address AS ticket_address, c.city AS ticket_city, c.state AS ticket_state,
                    c.zip_code AS ticket_zip_code, c.fax AS ticket_fax,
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
        if ($row === false) {
            return null;
        }

        return $this->hydrateDisplayFields($row);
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

    /**
     * Version chain for an RMA (oldest → newest).
     *
     * @return list<array<string, mixed>>
     */
    public function listVersions(int $rmaId): array
    {
        $current = $this->findById($rmaId);
        if ($current === null) {
            return [];
        }

        $rootId = (int) ($current['parent_rma_id'] ?? 0);
        if ($rootId <= 0) {
            $rootId = (int) $current['id'];
        } else {
            // Walk up to root
            $guard = 0;
            while ($guard < 20) {
                $parent = $this->findById($rootId);
                if ($parent === null || empty($parent['parent_rma_id'])) {
                    break;
                }
                $rootId = (int) $parent['parent_rma_id'];
                $guard++;
            }
        }

        $stmt = $this->db->prepare(
            'SELECT id, rma_number, version, status, parent_rma_id, revision_reason, date_issued, processed_by, created_at
             FROM rma_records
             WHERE id = :root OR parent_rma_id = :root2
             ORDER BY version ASC, id ASC'
        );
        $stmt->execute(['root' => $rootId, 'root2' => $rootId]);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $fields
     */
    public function updateLifecycle(int $id, array $fields): bool
    {
        $allowed = [
            'status', 'item_returned', 'date_received', 'credit_issued', 'credit_amount',
            'credit_date_issued', 'credit_issued_by', 'transaction_number', 'financial_comments',
            'shipping_carrier', 'tracking_number', 'shipped_at', 'evaluated_at', 'evaluation_notes',
        ];
        $sets = [];
        $params = ['id' => $id];
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $fields)) {
                continue;
            }
            $sets[] = "{$key} = :{$key}";
            $value = $fields[$key];
            if ($value === '') {
                $value = null;
            }
            if ($key === 'status' && $value !== null && !in_array((string) $value, self::STATUSES, true)) {
                continue;
            }
            if (in_array($key, ['item_returned', 'credit_issued'], true) && $value !== null) {
                ValueSet::assert('yes_no', (string) $value);
            }
            $params[$key] = $value;
        }
        if ($sets === []) {
            return false;
        }
        $sql = 'UPDATE rma_records SET ' . implode(', ', $sets) . ' WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function hydrateDisplayFields(array $row): array
    {
        $snap = [];
        if (!empty($row['snapshot_json'])) {
            $decoded = json_decode((string) $row['snapshot_json'], true);
            if (is_array($decoded)) {
                $snap = $decoded;
            }
        }

        $row['company_name'] = (string) ($snap['company_name'] ?? $row['ticket_company_name'] ?? '');
        $row['account_number'] = $snap['account_number'] ?? ($row['ticket_account_number'] ?? null);
        $row['contact_person'] = (string) ($snap['requested_by'] ?? $row['contact_person'] ?? '');
        $row['email'] = (string) ($snap['email'] ?? $row['ticket_email'] ?? '');
        $row['phone'] = (string) ($snap['phone'] ?? $row['ticket_phone'] ?? '');
        $row['fax'] = $snap['fax'] ?? ($row['ticket_fax'] ?? null);
        $row['address'] = (string) ($snap['address'] ?? $row['ticket_address'] ?? '');
        $row['city'] = (string) ($snap['city'] ?? $row['ticket_city'] ?? '');
        $row['state'] = (string) ($snap['state'] ?? $row['ticket_state'] ?? '');
        $row['zip_code'] = (string) ($snap['zip_code'] ?? $row['ticket_zip_code'] ?? '');
        $row['snapshot'] = $snap;

        if (($row['special_comments'] ?? null) === null && ($row['comments'] ?? null) !== null) {
            $row['special_comments'] = $row['comments'];
        }

        return $row;
    }

    public static function reasonLabel(int $code): string
    {
        return self::REASON_CODES[$code] ?? 'Other';
    }

    /**
     * Build printable company snapshot from organization and/or ticket customer.
     *
     * @param array<string, mixed>|null $organization
     * @param array<string, mixed> $ticket
     * @param array<string, string> $overrides
     * @return array<string, mixed>
     */
    public static function buildSnapshot(?array $organization, array $ticket, array $overrides = []): array
    {
        $base = [
            'company_name' => $organization['name'] ?? ($ticket['company_name'] ?? ''),
            'account_number' => $organization['account_number'] ?? ($ticket['account_number'] ?? null),
            'requested_by' => $ticket['contact_person'] ?? '',
            'email' => $organization['email'] ?? ($ticket['email'] ?? ''),
            'phone' => $organization['phone'] ?? ($ticket['phone'] ?? ''),
            'fax' => $organization['fax'] ?? ($ticket['fax'] ?? null),
            'address' => $organization['address'] ?? ($ticket['address'] ?? ''),
            'city' => $organization['city'] ?? ($ticket['city'] ?? ''),
            'state' => $organization['state'] ?? ($ticket['state'] ?? ''),
            'zip_code' => $organization['zip_code'] ?? ($ticket['zip_code'] ?? ''),
            'organization_id' => isset($organization['id']) ? (int) $organization['id'] : null,
            'organization_type' => $organization['type'] ?? null,
        ];

        foreach ($overrides as $key => $value) {
            if ($value !== '') {
                $base[$key] = $value;
            }
        }

        return $base;
    }

    private function hasEquipmentColumn(): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'rma_records\' AND COLUMN_NAME = \'equipment_id\''
        );
        $stmt->execute();

        return (int) $stmt->fetchColumn() > 0;
    }
}
