<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class Ticket
{
    public const STATUSES = [
        'Aberto',
        'Em Análise',
        'Aguardando Envio RMA',
        'Concluído',
        'Cancelado',
    ];

    public const AGENTS = [
        'Kleber Campos',
        'Decio Júnior',
    ];

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Generates unique protocol: PLS-YYYY-XXXX (sequence starts at 1001 per year).
     */
    public function generateProtocol(?int $year = null): string
    {
        $year = $year ?? (int) date('Y');
        $prefix = sprintf('PLS-%d-', $year);

        $stmt = $this->db->prepare(
            "SELECT protocol FROM tickets
             WHERE protocol LIKE :prefix
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmt->execute(['prefix' => $prefix . '%']);
        $last = $stmt->fetchColumn();

        $next = 1001;
        if (is_string($last) && preg_match('/PLS-\d+-(\d+)$/', $last, $m)) {
            $next = ((int) $m[1]) + 1;
        }

        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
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
        $stmt = $this->db->prepare(
            'INSERT INTO tickets
            (protocol, customer_id, product_id, issue_description, status, assigned_to, is_notified)
            VALUES
            (:protocol, :customer_id, :product_id, :issue_description, :status, :assigned_to, :is_notified)'
        );

        $stmt->execute([
            'protocol' => $data['protocol'],
            'customer_id' => $data['customer_id'],
            'product_id' => $data['product_id'],
            'issue_description' => $data['issue_description'],
            'status' => $data['status'] ?? 'Aberto',
            'assigned_to' => $data['assigned_to'] ?? null,
            'is_notified' => !empty($data['is_notified']) ? 1 : 0,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function findByProtocol(string $protocol): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT t.*,
                    c.company_name, c.account_number, c.contact_person, c.email, c.phone,
                    c.address, c.city, c.state, c.zip_code, c.fax,
                    p.product_name, p.brand, p.model, p.item_number, p.serial_number,
                    p.purchase_date, p.purchase_origin
             FROM tickets t
             INNER JOIN customers c ON c.id = t.customer_id
             INNER JOIN products p ON p.id = t.product_id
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
                    p.purchase_date, p.purchase_origin
             FROM tickets t
             INNER JOIN customers c ON c.id = t.customer_id
             INNER JOIN products p ON p.id = t.product_id
             WHERE t.id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * List tickets with optional status filter and search
     * (protocol, company, contact, email, serial number).
     *
     * @return list<array<string, mixed>>
     */
    public function listFiltered(?string $status = null, ?string $search = null): array
    {
        $sql = 'SELECT t.*,
                       c.company_name, c.contact_person, c.email, c.phone,
                       p.product_name, p.brand, p.model, p.serial_number, p.purchase_origin
                FROM tickets t
                INNER JOIN customers c ON c.id = t.customer_id
                INNER JOIN products p ON p.id = t.product_id
                WHERE 1=1';
        $params = [];

        if ($status !== null && $status !== '' && $status !== 'all') {
            $sql .= ' AND t.status = :status';
            $params['status'] = $status;
        }

        if ($search !== null && trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            // PDO native prepares require unique placeholders per occurrence.
            $sql .= ' AND (
                t.protocol LIKE :q1
                OR c.company_name LIKE :q2
                OR c.contact_person LIKE :q3
                OR c.email LIKE :q4
                OR p.serial_number LIKE :q5
                OR p.product_name LIKE :q6
            )';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
            $params['q5'] = $like;
            $params['q6'] = $like;
        }

        $sql .= ' ORDER BY t.is_notified ASC, t.updated_at DESC, t.id DESC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public function countNew(): int
    {
        $stmt = $this->db->query('SELECT COUNT(*) FROM tickets WHERE is_notified = 0');
        return (int) $stmt->fetchColumn();
    }

    public function updateStatus(int $ticketId, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new RuntimeException('Invalid status');
        }

        $stmt = $this->db->prepare(
            'UPDATE tickets SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );

        return $stmt->execute(['status' => $status, 'id' => $ticketId]);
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
     * @return list<array<string, mixed>>
     */
    public function getMessages(int $ticketId, bool $includeInternal = false): array
    {
        $sql = 'SELECT * FROM ticket_messages WHERE ticket_id = :ticket_id';
        if (!$includeInternal) {
            $sql .= ' AND is_internal = 0';
        }
        $sql .= ' ORDER BY created_at ASC, id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute(['ticket_id' => $ticketId]);

        return $stmt->fetchAll();
    }

    public function addMessage(
        int $ticketId,
        string $senderType,
        string $senderName,
        string $message,
        bool $isInternal = false
    ): int {
        if (!in_array($senderType, ['CLIENT', 'AGENT'], true)) {
            throw new RuntimeException('Invalid sender_type');
        }

        $stmt = $this->db->prepare(
            'INSERT INTO ticket_messages (ticket_id, sender_type, sender_name, message, is_internal)
             VALUES (:ticket_id, :sender_type, :sender_name, :message, :is_internal)'
        );
        $stmt->execute([
            'ticket_id' => $ticketId,
            'sender_type' => $senderType,
            'sender_name' => $senderName,
            'message' => $message,
            'is_internal' => $isInternal ? 1 : 0,
        ]);

        $id = (int) $this->db->lastInsertId();
        $this->touch($ticketId);

        return $id;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAttachments(int $ticketId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM ticket_attachments WHERE ticket_id = :ticket_id ORDER BY uploaded_at ASC, id ASC'
        );
        $stmt->execute(['ticket_id' => $ticketId]);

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
}
