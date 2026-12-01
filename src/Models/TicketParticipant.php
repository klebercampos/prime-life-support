<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class TicketParticipant
{
    public const ROLES = [
        'requester',
        'distributor',
        'end_customer',
        'prime_agent',
        'observer',
    ];

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByTicket(int $ticketId): array
    {
        $stmt = $this->db->prepare(
            'SELECT tp.*,
                    o.name AS organization_name, o.type AS organization_type,
                    c.name AS contact_name, c.email AS contact_email,
                    u.name AS user_name, u.email AS user_email
             FROM ticket_participants tp
             LEFT JOIN organizations o ON o.id = tp.organization_id
             LEFT JOIN contacts c ON c.id = tp.contact_id
             LEFT JOIN users u ON u.id = tp.user_id
             WHERE tp.ticket_id = :ticket_id
             ORDER BY tp.id ASC'
        );
        $stmt->execute(['ticket_id' => $ticketId]);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function add(array $data): int
    {
        $role = (string) ($data['participant_role'] ?? '');
        if (!in_array($role, self::ROLES, true)) {
            throw new RuntimeException('Invalid participant role');
        }

        // Avoid exact duplicates for same ticket+role+org/contact/user
        $existing = $this->findDuplicate(
            (int) $data['ticket_id'],
            $role,
            isset($data['organization_id']) ? (int) $data['organization_id'] : null,
            isset($data['contact_id']) ? (int) $data['contact_id'] : null,
            isset($data['user_id']) ? (int) $data['user_id'] : null
        );
        if ($existing !== null) {
            return (int) $existing['id'];
        }

        $stmt = $this->db->prepare(
            'INSERT INTO ticket_participants
            (ticket_id, organization_id, contact_id, user_id, participant_role, can_view, can_message)
            VALUES
            (:ticket_id, :organization_id, :contact_id, :user_id, :participant_role, :can_view, :can_message)'
        );
        $stmt->execute([
            'ticket_id' => (int) $data['ticket_id'],
            'organization_id' => !empty($data['organization_id']) ? (int) $data['organization_id'] : null,
            'contact_id' => !empty($data['contact_id']) ? (int) $data['contact_id'] : null,
            'user_id' => !empty($data['user_id']) ? (int) $data['user_id'] : null,
            'participant_role' => $role,
            'can_view' => !isset($data['can_view']) || !empty($data['can_view']) ? 1 : 0,
            'can_message' => !isset($data['can_message']) || !empty($data['can_message']) ? 1 : 0,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function remove(int $id): bool
    {
        $stmt = $this->db->prepare('DELETE FROM ticket_participants WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function userCanView(int $ticketId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM ticket_participants
             WHERE ticket_id = :ticket_id AND user_id = :user_id AND can_view = 1'
        );
        $stmt->execute(['ticket_id' => $ticketId, 'user_id' => $userId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function findDuplicate(
        int $ticketId,
        string $role,
        ?int $organizationId,
        ?int $contactId,
        ?int $userId
    ): ?array {
        $sql = 'SELECT * FROM ticket_participants
                WHERE ticket_id = :ticket_id AND participant_role = :role';
        $params = ['ticket_id' => $ticketId, 'role' => $role];

        if ($organizationId) {
            $sql .= ' AND organization_id = :organization_id';
            $params['organization_id'] = $organizationId;
        } else {
            $sql .= ' AND organization_id IS NULL';
        }
        if ($contactId) {
            $sql .= ' AND contact_id = :contact_id';
            $params['contact_id'] = $contactId;
        } else {
            $sql .= ' AND contact_id IS NULL';
        }
        if ($userId) {
            $sql .= ' AND user_id = :user_id';
            $params['user_id'] = $userId;
        } else {
            $sql .= ' AND user_id IS NULL';
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }
}
