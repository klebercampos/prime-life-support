<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Repositories;

use App\Core\ValueSet;
use App\Helpers\Visibility;
use App\Modules\Tickets\Services\TicketStatus;
use App\Modules\Tickets\Services\TicketStatusMachine;
use PDO;
use RuntimeException;

final class Ticket
{
    public const STATUSES = [
        'Aberto',
        'Em Análise',
        'Aguardando Informações',
        'Aguardando Envio RMA',
        'Concluído',
        'Cancelado',
    ];

    public const CLOSED_STATUSES = [
        'Concluído',
        'Cancelado',
    ];

    public const STATUS_CODES = TicketStatus::TEAM_CODES;

    public const AGENTS = [
        'Kleber Campos',
        'Decio Júnior',
    ];

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Generates a unique non-sequential public protocol (PLS- + 10 chars).
     * Retries on collision. Legacy sequential protocols remain valid.
     */
    public function generateProtocol(?int $year = null): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $check = $this->db->prepare('SELECT COUNT(*) FROM tickets WHERE protocol = :protocol');

        for ($attempt = 0; $attempt < 12; $attempt++) {
            $suffix = '';
            for ($i = 0; $i < 10; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $protocol = 'PLS-' . $suffix;
            $check->execute(['protocol' => $protocol]);
            if ((int) $check->fetchColumn() === 0) {
                return $protocol;
            }
        }

        // Extremely unlikely fallback
        return 'PLS-' . strtoupper(bin2hex(random_bytes(5)));
    }

    /**
     * @param array{
     *   protocol: string,
     *   customer_id: int,
     *   product_id: int,
     *   issue_description: string,
     *   status?: string,
     *   assigned_to?: ?string,
     *   is_notified?: bool
     * } $data
     */
    public function create(array $data): int
    {
        $channel = (string) ($data['opened_by_channel'] ?? 'end_customer');
        if (!ValueSet::allows('opened_by_channel', $channel)) {
            $channel = 'end_customer';
        }
        $incoming = (string) ($data['status'] ?? 'Aberto');
        if (!TicketStatus::isKnown($incoming) && !ValueSet::allows('ticket_status', $incoming)) {
            ValueSet::assert('ticket_status', $incoming);
        }
        $parsed = TicketStatus::interpret($incoming);
        $status = TicketStatus::legacyFromCode($parsed['code'], $parsed['close_reason']);

        $columns = 'protocol, customer_id, product_id, issue_description, status, status_code, close_reason, assigned_to, is_notified, opened_by_channel';
        $values = ':protocol, :customer_id, :product_id, :issue_description, :status, :status_code, :close_reason, :assigned_to, :is_notified, :opened_by_channel';
        $params = [
            'protocol' => $data['protocol'],
            'customer_id' => $data['customer_id'],
            'product_id' => $data['product_id'],
            'issue_description' => $data['issue_description'],
            'status' => $status,
            'status_code' => $parsed['code'],
            'close_reason' => $parsed['close_reason'],
            'assigned_to' => $data['assigned_to'] ?? null,
            'is_notified' => !empty($data['is_notified']) ? 1 : 0,
            'opened_by_channel' => $channel,
        ];
        if (!empty($data['equipment_id'])) {
            $columns .= ', equipment_id';
            $values .= ', :equipment_id';
            $params['equipment_id'] = (int) $data['equipment_id'];
        }

        $stmt = $this->db->prepare(
            'INSERT INTO tickets (' . $columns . ') VALUES (' . $values . ')'
        );
        $stmt->execute($params);

        return (int) $this->db->lastInsertId();
    }

    public function findByProtocol(string $protocol): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT t.*,
                    c.company_name, c.account_number, c.contact_person, c.email, c.phone,
                    c.address, c.city, c.state, c.zip_code, c.fax,
                    p.product_name, p.brand, p.model, p.item_number, p.serial_number,
                    p.purchase_date, p.purchase_origin,
                    eq_item.item_number AS equipment_item_number
             FROM tickets t
             INNER JOIN customers c ON c.id = t.customer_id
             INNER JOIN products p ON p.id = t.product_id
             LEFT JOIN equipment eq_item ON eq_item.id = t.equipment_id
             WHERE t.protocol = :protocol
             LIMIT 1'
        );
        $stmt->execute(['protocol' => $protocol]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findByProtocolAndEmail(string $protocol, string $email): ?array
    {
        $ticket = $this->findByProtocol($protocol);
        if ($ticket === null) {
            return null;
        }

        if (strcasecmp((string) $ticket['email'], trim($email)) !== 0) {
            return null;
        }

        return $ticket;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT t.*,
                    c.company_name, c.account_number, c.contact_person, c.email, c.phone,
                    c.address, c.city, c.state, c.zip_code, c.fax,
                    p.product_name, p.brand, p.model, p.item_number, p.serial_number,
                    p.purchase_date, p.purchase_origin,
                    eq_item.item_number AS equipment_item_number
             FROM tickets t
             INNER JOIN customers c ON c.id = t.customer_id
             INNER JOIN products p ON p.id = t.product_id
             LEFT JOIN equipment eq_item ON eq_item.id = t.equipment_id
             WHERE t.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * List tickets with optional status filter, search and advanced filters.
     *
     * Search matches: protocol, company, contact, email, serial, product, RMA number.
     *
     * @param array{
     *   distributor_organization_id?: int|null,
     *   end_customer_organization_id?: int|null,
     *   assigned_to?: string|null,
     *   stale_days?: int|null,
     *   queue?: string|null,
     *   rma_number?: string|null
     * } $filters
     * @return list<array<string, mixed>>
     */
    public function listFiltered(?string $status = null, ?string $search = null, array $filters = []): array
    {
        $sql = 'SELECT DISTINCT t.*,
                       c.company_name, c.contact_person, c.email, c.phone,
                       p.product_name, p.brand, p.model, p.serial_number, p.purchase_origin,
                       od.name AS distributor_name,
                       oc.name AS end_customer_org_name
                FROM tickets t
                INNER JOIN customers c ON c.id = t.customer_id
                INNER JOIN products p ON p.id = t.product_id
                LEFT JOIN organizations od ON od.id = t.distributor_organization_id
                LEFT JOIN organizations oc ON oc.id = t.end_customer_organization_id
                LEFT JOIN rma_records r ON r.ticket_id = t.id
                WHERE 1=1
                  AND (t.status_code IS NULL OR t.status_code <> \'unverified\')';
        $params = [];

        if ($status !== null && $status !== '' && $status !== 'all') {
            $parsed = TicketStatus::interpret($status);
            $sql .= ' AND (t.status_code = :status_code OR t.status = :status_legacy OR t.status = :status_raw)';
            $params['status_code'] = $parsed['code'];
            $params['status_legacy'] = TicketStatus::legacyFromCode($parsed['code'], $parsed['close_reason']);
            $params['status_raw'] = $status;
        }

        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $sql .= ' AND (
                t.protocol LIKE :q1
                OR c.company_name LIKE :q2
                OR c.contact_person LIKE :q3
                OR c.email LIKE :q4
                OR p.serial_number LIKE :q5
                OR p.product_name LIKE :q6
                OR r.rma_number LIKE :q7
            )';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
            $params['q5'] = $like;
            $params['q6'] = $like;
            $params['q7'] = $like;
        }

        $distId = (int) ($filters['distributor_organization_id'] ?? 0);
        if ($distId > 0) {
            $sql .= ' AND t.distributor_organization_id = :dist_id';
            $params['dist_id'] = $distId;
        }

        $custId = (int) ($filters['end_customer_organization_id'] ?? 0);
        if ($custId > 0) {
            $sql .= ' AND t.end_customer_organization_id = :cust_id';
            $params['cust_id'] = $custId;
        }

        $assigned = trim((string) ($filters['assigned_to'] ?? ''));
        if ($assigned !== '' && $assigned !== 'all') {
            if ($assigned === '__unassigned__') {
                $sql .= ' AND (t.assigned_to IS NULL OR t.assigned_to = \'\')';
            } else {
                $sql .= ' AND t.assigned_to = :assigned_to';
                $params['assigned_to'] = $assigned;
            }
        }

        $rmaNumber = trim((string) ($filters['rma_number'] ?? ''));
        if ($rmaNumber !== '') {
            $sql .= ' AND r.rma_number LIKE :rma_number';
            $params['rma_number'] = '%' . $rmaNumber . '%';
        }

        $queue = (string) ($filters['queue'] ?? '');
        $openSql = "(
            (t.status_code IS NOT NULL AND t.status_code NOT IN ('closed', 'unverified'))
            OR (t.status_code IS NULL AND t.status NOT IN ('Concluído', 'Cancelado'))
        )";
        if ($queue === 'rma') {
            $sql .= ' AND (t.status_code = \'in_progress\' OR t.status = \'Aguardando Envio RMA\' OR r.id IS NOT NULL)';
        } elseif ($queue === 'new') {
            $sql .= ' AND t.is_notified = 0 AND (t.status_code IS NULL OR t.status_code <> \'unverified\')';
        } elseif ($queue === 'stale') {
            $days = max(1, (int) ($filters['stale_days'] ?? 7));
            $sql .= ' AND ' . $openSql . '
                      AND t.updated_at < (NOW() - INTERVAL ' . $days . ' DAY)';
        }

        $staleDays = (int) ($filters['stale_days'] ?? 0);
        if ($staleDays > 0 && $queue !== 'stale') {
            $sql .= ' AND ' . $openSql . '
                      AND t.updated_at < (NOW() - INTERVAL ' . $staleDays . ' DAY)';
        }

        $sql .= ' ORDER BY t.is_notified ASC, t.updated_at DESC, t.id DESC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, int> status => count
     */
    public function countByStatus(): array
    {
        $rows = $this->db->query(
            'SELECT status, status_code, COUNT(*) AS total FROM tickets GROUP BY status, status_code'
        )->fetchAll();
        $out = [];
        foreach (self::STATUS_CODES as $st) {
            $out[$st] = 0;
        }
        foreach ($rows as $row) {
            $code = TicketStatus::codeOf([
                'status' => (string) ($row['status'] ?? ''),
                'status_code' => (string) ($row['status_code'] ?? ''),
            ]);
            if ($code === TicketStatus::UNVERIFIED) {
                continue;
            }
            if (!isset($out[$code])) {
                $out[$code] = 0;
            }
            $out[$code] += (int) $row['total'];
        }
        return $out;
    }

    public function countNew(): int
    {
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM tickets
             WHERE is_notified = 0
               AND (status_code IS NULL OR status_code <> 'unverified')"
        );
        return (int) $stmt->fetchColumn();
    }

    /**
     * Tickets + RMAs for a given equipment serial number.
     *
     * @return array{serial: string, tickets: list<array<string, mixed>>, rmas: list<array<string, mixed>>}
     */
    public function historyBySerial(string $serial): array
    {
        $serial = trim($serial);
        $stmt = $this->db->prepare(
            'SELECT t.*, c.company_name, c.contact_person, c.email,
                    p.product_name, p.brand, p.model, p.serial_number, p.item_number
             FROM tickets t
             INNER JOIN customers c ON c.id = t.customer_id
             INNER JOIN products p ON p.id = t.product_id
             WHERE p.serial_number = :serial
               AND (t.status_code IS NULL OR t.status_code <> \'unverified\')
             ORDER BY t.created_at DESC, t.id DESC'
        );
        $stmt->execute(['serial' => $serial]);
        $tickets = $stmt->fetchAll();

        $rmaStmt = $this->db->prepare(
            'SELECT r.*, t.protocol, p.serial_number
             FROM rma_records r
             INNER JOIN tickets t ON t.id = r.ticket_id
             INNER JOIN products p ON p.id = t.product_id
             WHERE p.serial_number = :serial
                OR EXISTS (
                    SELECT 1 FROM rma_items ri
                    WHERE ri.rma_id = r.id AND ri.serial_number = :serial2
                )
             ORDER BY r.date_issued DESC, r.id DESC'
        );
        $rmaStmt->execute(['serial' => $serial, 'serial2' => $serial]);

        return [
            'serial' => $serial,
            'tickets' => $tickets,
            'rmas' => $rmaStmt->fetchAll(),
        ];
    }

    /**
     * @param array{type?: ?string, name?: ?string, close_reason?: ?string}|null $actor
     */
    public function updateStatus(int $ticketId, string $status, ?array $actor = null): bool
    {
        if (!TicketStatus::isKnown($status)) {
            ValueSet::assert('ticket_status', $status);
        }
        $ticket = $this->findById($ticketId);
        if ($ticket === null) {
            return false;
        }
        $parsed = TicketStatus::interpret($status);
        $reason = $actor['close_reason'] ?? $parsed['close_reason'];
        (new TicketStatusMachine($this->db))->transition(
            $ticket,
            $parsed['code'],
            is_string($reason) ? $reason : null,
            isset($actor['type']) ? (string) $actor['type'] : null,
            isset($actor['name']) ? (string) $actor['name'] : null,
            isset($actor['comment']) ? (string) $actor['comment'] : null
        );

        return true;
    }

    public function assignTo(int $ticketId, ?string $agent): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE tickets SET assigned_to = :assigned_to, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );

        return $stmt->execute([
            'assigned_to' => ($agent !== null && $agent !== '') ? $agent : null,
            'id' => $ticketId,
        ]);
    }

    /**
     * Admin/agent assignment by user id. Clears assignee when $userId is null.
     * Keeps legacy assigned_to name in sync for filters/UI.
     */
    public function assignToUser(int $ticketId, ?int $userId, ?string $userName = null): bool
    {
        if ($userId === null || $userId <= 0) {
            $stmt = $this->db->prepare(
                'UPDATE tickets SET
                    assigned_to_user_id = NULL,
                    assigned_to = NULL,
                    assigned_at = NULL,
                    updated_at = CURRENT_TIMESTAMP
                 WHERE id = :id'
            );
            return $stmt->execute(['id' => $ticketId]);
        }

        $stmt = $this->db->prepare(
            'UPDATE tickets SET
                assigned_to_user_id = :uid,
                assigned_to = :name,
                assigned_at = NOW(),
                updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );

        return $stmt->execute([
            'uid' => $userId,
            'name' => ($userName !== null && $userName !== '') ? $userName : null,
            'id' => $ticketId,
        ]);
    }

    /**
     * Atomic claim: succeeds only if ticket has no assignee user.
     */
    public function claimForUser(int $ticketId, int $userId, string $userName): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE tickets SET
                assigned_to_user_id = :uid,
                assigned_to = :name,
                assigned_at = NOW(),
                updated_at = CURRENT_TIMESTAMP
             WHERE id = :id
               AND assigned_to_user_id IS NULL'
        );
        $stmt->execute([
            'uid' => $userId,
            'name' => $userName,
            'id' => $ticketId,
        ]);

        return $stmt->rowCount() > 0;
    }

    public function markClosed(int $ticketId, ?int $userId, ?string $userName): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE tickets SET
                closed_at = NOW(),
                closed_by_user_id = :uid,
                closed_by_name = :name,
                updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        return $stmt->execute([
            'uid' => ($userId !== null && $userId > 0) ? $userId : null,
            'name' => ($userName !== null && $userName !== '') ? $userName : null,
            'id' => $ticketId,
        ]);
    }

    public function clearClosed(int $ticketId): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE tickets SET
                closed_at = NULL,
                closed_by_user_id = NULL,
                closed_by_name = NULL,
                updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        return $stmt->execute(['id' => $ticketId]);
    }

    /**
     * Link Phase 2 organization/contact fields without removing legacy customer_id.
     *
     * @param array{
     *   requester_contact_id?: ?int,
     *   requester_organization_id?: ?int,
     *   end_customer_organization_id?: ?int,
     *   distributor_organization_id?: ?int,
     *   sales_channel?: string
     * } $data
     */
    public function updateOrganizationLinks(int $ticketId, array $data): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE tickets SET
                requester_contact_id = :requester_contact_id,
                requester_organization_id = :requester_organization_id,
                end_customer_organization_id = :end_customer_organization_id,
                distributor_organization_id = :distributor_organization_id,
                sales_channel = :sales_channel,
                updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );

        $channel = (string) ($data['sales_channel'] ?? 'unknown');
        if (!ValueSet::allows('sales_channel', $channel)) {
            $channel = 'unknown';
        }

        return $stmt->execute([
            'id' => $ticketId,
            'requester_contact_id' => $data['requester_contact_id'] ?? null,
            'requester_organization_id' => $data['requester_organization_id'] ?? null,
            'end_customer_organization_id' => $data['end_customer_organization_id'] ?? null,
            'distributor_organization_id' => $data['distributor_organization_id'] ?? null,
            'sales_channel' => $channel,
        ]);
    }

    /**
     * Mark ticket as seen by agents (clears "Novo" badge).
     */
    public function markNotified(int $ticketId): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE tickets SET is_notified = 1, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );

        return $stmt->execute(['id' => $ticketId]);
    }

    public function markUnnotified(int $ticketId): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE tickets SET is_notified = 0, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );

        return $stmt->execute(['id' => $ticketId]);
    }

    /**
     * @param list<string>|null $allowedVisibilities null = all (prime)
     * @return list<array<string, mixed>>
     */
    public function getMessages(int $ticketId, bool $includeInternal = false, ?array $allowedVisibilities = null): array
    {
        $sql = 'SELECT * FROM ticket_messages WHERE ticket_id = :ticket_id';
        $params = ['ticket_id' => $ticketId];

        if ($allowedVisibilities !== null) {
            $allowedVisibilities = Visibility::expandStored($allowedVisibilities);
            if ($allowedVisibilities === []) {
                return [];
            }
            $placeholders = [];
            foreach (array_values($allowedVisibilities) as $i => $vis) {
                $key = 'mv' . $i;
                $placeholders[] = ':' . $key;
                $params[$key] = $vis;
            }
            $sql .= ' AND visibility IN (' . implode(',', $placeholders) . ')';
        } elseif (!$includeInternal) {
            $sql .= ' AND is_internal = 0 AND visibility NOT IN (\'PRIVATE_INTERNAL\', \'internal\')';
        }

        $sql .= ' ORDER BY created_at ASC, id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function addMessage(
        int $ticketId,
        string $senderType,
        string $senderName,
        string $message,
        bool $isInternal = false,
        string $visibility = 'ALL_PARTICIPANTS'
    ): int {
        ValueSet::assert('sender_type', $senderType);

        if ($isInternal) {
            $visibility = Visibility::INTERNAL;
        }
        $visibility = Visibility::normalize($visibility);
        ValueSet::assert('visibility', $visibility);

        $stmt = $this->db->prepare(
            'INSERT INTO ticket_messages
            (ticket_id, sender_type, sender_name, message, is_internal, visibility)
            VALUES
            (:ticket_id, :sender_type, :sender_name, :message, :is_internal, :visibility)'
        );
        $stmt->execute([
            'ticket_id' => $ticketId,
            'sender_type' => $senderType,
            'sender_name' => $senderName,
            'message' => $message,
            'is_internal' => (Visibility::isInternal($visibility) || $isInternal) ? 1 : 0,
            'visibility' => $visibility,
        ]);

        $id = (int) $this->db->lastInsertId();
        $this->touch($ticketId);

        return $id;
    }

    /**
     * Tickets visible to a distributor organization.
     *
     * @return list<array<string, mixed>>
     */
    public function listForDistributorOrganization(int $organizationId): array
    {
        $stmt = $this->db->prepare(
            'SELECT DISTINCT t.*, c.company_name, c.contact_person, c.email, p.serial_number, p.product_name
             FROM tickets t
             INNER JOIN customers c ON c.id = t.customer_id
             INNER JOIN products p ON p.id = t.product_id
             LEFT JOIN ticket_participants tp ON tp.ticket_id = t.id
             WHERE (t.status_code IS NULL OR t.status_code <> \'unverified\')
               AND (
                    t.distributor_organization_id = :org_id
                    OR (tp.organization_id = :org_id2 AND tp.participant_role = \'distributor\' AND tp.can_view = 1)
               )
             ORDER BY t.updated_at DESC, t.id DESC'
        );
        $stmt->execute(['org_id' => $organizationId, 'org_id2' => $organizationId]);
        return $stmt->fetchAll();
    }

    /**
     * @param list<string>|null $allowedVisibilities null = all
     * @return list<array<string, mixed>>
     */
    public function getAttachments(int $ticketId, ?array $allowedVisibilities = null): array
    {
        $sql = 'SELECT * FROM ticket_attachments WHERE ticket_id = :ticket_id';
        $params = ['ticket_id' => $ticketId];

        if ($allowedVisibilities !== null) {
            $allowedVisibilities = Visibility::expandStored($allowedVisibilities);
            if ($allowedVisibilities === []) {
                return [];
            }
            $placeholders = [];
            foreach (array_values($allowedVisibilities) as $i => $vis) {
                $key = 'av' . $i;
                $placeholders[] = ':' . $key;
                $params[$key] = $vis;
            }
            $sql .= ' AND visibility IN (' . implode(',', $placeholders) . ')';
        }

        $sql .= ' ORDER BY uploaded_at ASC, id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function addAttachment(
        int $ticketId,
        string $fileName,
        string $filePath,
        ?string $fileType = null,
        ?string $storageKey = null,
        ?int $uploadedByUserId = null,
        string $visibility = 'ALL_PARTICIPANTS'
    ): int {
        $visibility = Visibility::normalize($visibility);
        ValueSet::assert('visibility', $visibility);
        $stmt = $this->db->prepare(
            'INSERT INTO ticket_attachments
            (ticket_id, file_name, file_path, storage_key, uploaded_by_user_id, visibility, file_type)
            VALUES
            (:ticket_id, :file_name, :file_path, :storage_key, :uploaded_by_user_id, :visibility, :file_type)'
        );
        $stmt->execute([
            'ticket_id' => $ticketId,
            'file_name' => $fileName,
            'file_path' => $filePath,
            'storage_key' => $storageKey,
            'uploaded_by_user_id' => $uploadedByUserId,
            'visibility' => $visibility,
            'file_type' => $fileType,
        ]);

        $id = (int) $this->db->lastInsertId();
        $this->touch($ticketId);

        return $id;
    }

    public function findAttachmentById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM ticket_attachments WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function touch(int $ticketId): void
    {
        $stmt = $this->db->prepare('UPDATE tickets SET updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute(['id' => $ticketId]);
    }

    public function markVerified(int $ticketId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE tickets SET verified_at = UTC_TIMESTAMP(), updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        $stmt->execute(['id' => $ticketId]);
    }

    /**
     * @return list<int>
     */
    public function idsByCustomerEmail(string $email): array
    {
        $stmt = $this->db->prepare(
            'SELECT t.id
             FROM tickets t
             INNER JOIN customers c ON c.id = t.customer_id
             WHERE LOWER(c.email) = :email'
        );
        $stmt->execute(['email' => strtolower(trim($email))]);
        $ids = [];
        foreach ($stmt->fetchAll() as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }

    /**
     * @return list<array{id: int, customer_id: int, product_id: int}>
     */
    public function unverifiedOlderThan(int $hours): array
    {
        $hours = max(1, $hours);
        $stmt = $this->db->query(
            "SELECT id, customer_id, product_id
             FROM tickets
             WHERE status_code = 'unverified'
               AND created_at < (NOW() - INTERVAL {$hours} HOUR)"
        );
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'customer_id' => (int) $row['customer_id'],
                'product_id' => (int) $row['product_id'],
            ];
        }

        return $rows;
    }

    public function deleteById(int $ticketId): void
    {
        $stmt = $this->db->prepare('DELETE FROM tickets WHERE id = :id');
        $stmt->execute(['id' => $ticketId]);
    }

    public function deleteProductIfOrphan(int $productId): void
    {
        $stmt = $this->db->prepare(
            'DELETE FROM products
             WHERE id = :id
               AND NOT EXISTS (SELECT 1 FROM tickets WHERE product_id = :id2)'
        );
        $stmt->execute(['id' => $productId, 'id2' => $productId]);
    }

    /**
     * Product item number, then the equipment record when the product copy is empty.
     * Quantity and line number are never used.
     *
     * @param array<string, mixed> $ticket
     */
    public static function itemNumber(array $ticket): string
    {
        $product = $ticket['item_number'] ?? null;
        $product = is_string($product) ? trim($product) : '';
        if ($product !== '') {
            return $product;
        }
        $equipment = $ticket['equipment_item_number'] ?? null;

        return is_string($equipment) ? trim($equipment) : '';
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    public function protocolsByIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach ($ids as $index => $id) {
            $key = 'p' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }
        $stmt = $this->db->prepare(
            'SELECT id, protocol FROM tickets WHERE id IN (' . implode(',', $placeholders) . ')'
        );
        $stmt->execute($params);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[(int) $row['id']] = (string) $row['protocol'];
        }

        return $out;
    }

    /**
     * @return list<array{id: int, protocol: string}>
     */
    public function listMergedSources(int $targetId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, protocol FROM tickets WHERE merged_into_ticket_id = :id ORDER BY id ASC'
        );
        $stmt->execute(['id' => $targetId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[] = ['id' => (int) $row['id'], 'protocol' => (string) $row['protocol']];
        }

        return $out;
    }

    /**
     * @return list<int>
     */
    public function messageIds(int $ticketId): array
    {
        return $this->idsOn('ticket_messages', $ticketId);
    }

    /**
     * @return list<int>
     */
    public function attachmentIds(int $ticketId): array
    {
        return $this->idsOn('ticket_attachments', $ticketId);
    }

    public function relocateMessages(int $sourceId, int $targetId): void
    {
        $this->relocate('ticket_messages', $sourceId, $targetId);
    }

    public function relocateAttachments(int $sourceId, int $targetId): void
    {
        $this->relocate('ticket_attachments', $sourceId, $targetId);
    }

    public function restoreMessage(int $id, int $homeId): void
    {
        $this->restoreRow('ticket_messages', $id, $homeId);
    }

    public function restoreAttachment(int $id, int $homeId): void
    {
        $this->restoreRow('ticket_attachments', $id, $homeId);
    }

    /**
     * @return list<int>
     */
    public function idsFromOrigin(string $table, int $originId, int $currentTicketId): array
    {
        if (!in_array($table, ['ticket_messages', 'ticket_attachments'], true)) {
            return [];
        }
        $stmt = $this->db->prepare(
            'SELECT id FROM ' . $table . '
             WHERE ticket_id = :current AND origin_ticket_id = :origin
             ORDER BY id ASC'
        );
        $stmt->execute(['current' => $currentTicketId, 'origin' => $originId]);
        $ids = [];
        foreach ($stmt->fetchAll() as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }

    public function markMergedInto(int $sourceId, int $targetId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE tickets SET merged_into_ticket_id = :target, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        $stmt->execute(['target' => $targetId, 'id' => $sourceId]);
    }

    public function restoreClosure(int $ticketId, string $code, ?string $reason): void
    {
        $legacy = TicketStatus::legacyFromCode($code, $reason);
        $closed = $code === TicketStatus::CLOSED;
        $stmt = $this->db->prepare(
            'UPDATE tickets SET
                status = :status,
                status_code = :status_code,
                close_reason = :close_reason,
                merged_into_ticket_id = NULL,
                closed_at = CASE WHEN :closed = 1 THEN closed_at ELSE NULL END,
                closed_by_user_id = CASE WHEN :closed_by = 1 THEN closed_by_user_id ELSE NULL END,
                closed_by_name = CASE WHEN :closed_name = 1 THEN closed_by_name ELSE NULL END,
                updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        $flag = $closed ? 1 : 0;
        $stmt->execute([
            'status' => $legacy,
            'status_code' => $code,
            'close_reason' => $closed ? $reason : null,
            'closed' => $flag,
            'closed_by' => $flag,
            'closed_name' => $flag,
            'id' => $ticketId,
        ]);
    }

    /**
     * @return list<int>
     */
    private function idsOn(string $table, int $ticketId): array
    {
        if (!in_array($table, ['ticket_messages', 'ticket_attachments'], true)) {
            return [];
        }
        $stmt = $this->db->prepare('SELECT id FROM ' . $table . ' WHERE ticket_id = :ticket_id ORDER BY id ASC');
        $stmt->execute(['ticket_id' => $ticketId]);
        $ids = [];
        foreach ($stmt->fetchAll() as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }

    private function relocate(string $table, int $sourceId, int $targetId): void
    {
        if (!in_array($table, ['ticket_messages', 'ticket_attachments'], true)) {
            return;
        }
        $stmt = $this->db->prepare(
            'UPDATE ' . $table . '
             SET ticket_id = :target,
                 origin_ticket_id = IFNULL(origin_ticket_id, :origin)
             WHERE ticket_id = :source'
        );
        $stmt->execute([
            'target' => $targetId,
            'origin' => $sourceId,
            'source' => $sourceId,
        ]);
    }

    private function restoreRow(string $table, int $id, int $homeId): void
    {
        if (!in_array($table, ['ticket_messages', 'ticket_attachments'], true)) {
            return;
        }
        $stmt = $this->db->prepare(
            'UPDATE ' . $table . '
             SET ticket_id = :home,
                 origin_ticket_id = CASE WHEN origin_ticket_id = :origin THEN NULL ELSE origin_ticket_id END
             WHERE id = :id'
        );
        $stmt->execute([
            'home' => $homeId,
            'origin' => $homeId,
            'id' => $id,
        ]);
    }

    public function deleteCustomerIfOrphan(int $customerId): void
    {
        $stmt = $this->db->prepare(
            'DELETE FROM customers
             WHERE id = :id
               AND NOT EXISTS (SELECT 1 FROM tickets WHERE customer_id = :id2)
               AND NOT EXISTS (SELECT 1 FROM products WHERE customer_id = :id3)'
        );
        $stmt->execute([
            'id' => $customerId,
            'id2' => $customerId,
            'id3' => $customerId,
        ]);
    }
}
