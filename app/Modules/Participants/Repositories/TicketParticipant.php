<?php

declare(strict_types=1);

namespace App\Modules\Participants\Repositories;

use App\Core\ValueSet;
use PDO;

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
               AND (tp.status IS NULL OR tp.status <> \'removed\')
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
        ValueSet::assert('participant_role', $role);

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

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM ticket_participants WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByTicketEmail(int $ticketId, string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM ticket_participants
             WHERE ticket_id = :ticket_id AND email = :email
             LIMIT 1'
        );
        $stmt->execute([
            'ticket_id' => $ticketId,
            'email' => strtolower(trim($email)),
        ]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function addEmail(
        int $ticketId,
        string $email,
        string $name,
        string $status,
        string $role,
        int $max
    ): int {
        $email = strtolower(trim($email));
        $name = trim($name);
        if ($name === '') {
            $name = $email;
        }
        if (!in_array($status, ['pending', 'active', 'removed'], true)) {
            $status = 'pending';
        }
        ValueSet::assert('participant_role', $role);

        $existing = $this->findByTicketEmail($ticketId, $email);
        if ($existing !== null) {
            if ((string) ($existing['status'] ?? '') === 'removed' && $status !== 'removed') {
                $stmt = $this->db->prepare(
                    'UPDATE ticket_participants
                     SET status = :status, name = :name, participant_role = :role,
                         can_view = 1, can_message = 1, verified_at = NULL
                     WHERE id = :id'
                );
                $stmt->execute([
                    'status' => $status,
                    'name' => $name,
                    'role' => $role,
                    'id' => (int) $existing['id'],
                ]);
            }

            return (int) $existing['id'];
        }

        $max = max(1, $max);
        $count = $this->db->prepare(
            "SELECT COUNT(*) FROM ticket_participants
             WHERE ticket_id = :ticket_id AND (status IS NULL OR status <> 'removed')"
        );
        $count->execute(['ticket_id' => $ticketId]);
        if ((int) $count->fetchColumn() >= $max) {
            return 0;
        }

        $verified = $status === 'active' ? gmdate('Y-m-d H:i:s') : null;
        $stmt = $this->db->prepare(
            'INSERT INTO ticket_participants
            (ticket_id, email, name, participant_role, status, verified_at, can_view, can_message)
            VALUES
            (:ticket_id, :email, :name, :participant_role, :status, :verified_at, 1, 1)'
        );
        $stmt->execute([
            'ticket_id' => $ticketId,
            'email' => $email,
            'name' => $name,
            'participant_role' => $role,
            'status' => $status,
            'verified_at' => $verified,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function activate(int $id): void
    {
        $stmt = $this->db->prepare(
            "UPDATE ticket_participants
             SET status = 'active', verified_at = UTC_TIMESTAMP(), can_view = 1, can_message = 1
             WHERE id = :id"
        );
        $stmt->execute(['id' => $id]);
    }

    public function retire(int $id): ?string
    {
        $row = $this->findById($id);
        if ($row === null) {
            return null;
        }
        $stmt = $this->db->prepare(
            "UPDATE ticket_participants
             SET status = 'removed', can_view = 0, can_message = 0
             WHERE id = :id"
        );
        $stmt->execute(['id' => $id]);
        $email = strtolower(trim((string) ($row['email'] ?? '')));

        return $email !== '' ? $email : null;
    }

    public function isActive(int $ticketId, string $email): bool
    {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM ticket_participants
             WHERE ticket_id = :ticket_id AND email = :email
               AND status = 'active' AND can_view = 1"
        );
        $stmt->execute([
            'ticket_id' => $ticketId,
            'email' => strtolower(trim($email)),
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * @return list<int>
     */
    public function activeTicketIds(string $email): array
    {
        $stmt = $this->db->prepare(
            "SELECT DISTINCT t.id
             FROM ticket_participants tp
             INNER JOIN tickets t ON t.id = tp.ticket_id
             WHERE tp.email = :email AND tp.status = 'active' AND tp.can_view = 1
               AND (t.status_code IS NULL OR t.status_code <> 'unverified')"
        );
        $stmt->execute(['email' => strtolower(trim($email))]);
        $ids = [];
        foreach ($stmt->fetchAll() as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }

    /**
     * @return list<string>
     */
    public function emailsForTicket(int $ticketId): array
    {
        $stmt = $this->db->prepare(
            'SELECT email FROM ticket_participants WHERE ticket_id = :ticket_id AND email IS NOT NULL AND email <> \'\''
        );
        $stmt->execute(['ticket_id' => $ticketId]);
        $emails = [];
        foreach ($stmt->fetchAll() as $row) {
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if ($email !== '') {
                $emails[$email] = $email;
            }
        }

        return array_values($emails);
    }

    public function participantIdsForEmail(string $email): array
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM ticket_participants WHERE email = :email ORDER BY id DESC'
        );
        $stmt->execute(['email' => strtolower(trim($email))]);
        $ids = [];
        foreach ($stmt->fetchAll() as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }

    /**
     * @return list<int>
     */
    public function idsOnTicket(int $ticketId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM ticket_participants WHERE ticket_id = :ticket_id ORDER BY id ASC'
        );
        $stmt->execute(['ticket_id' => $ticketId]);
        $ids = [];
        foreach ($stmt->fetchAll() as $row) {
            $ids[] = (int) $row['id'];
        }

        return $ids;
    }

    public function relocate(int $id, int $targetTicketId, int $originTicketId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE ticket_participants
             SET ticket_id = :target,
                 origin_ticket_id = IFNULL(origin_ticket_id, :origin)
             WHERE id = :id'
        );
        $stmt->execute([
            'target' => $targetTicketId,
            'origin' => $originTicketId,
            'id' => $id,
        ]);
    }

    public function restore(int $id, int $homeTicketId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE ticket_participants
             SET ticket_id = :home,
                 origin_ticket_id = CASE WHEN origin_ticket_id = :origin THEN NULL ELSE origin_ticket_id END
             WHERE id = :id'
        );
        $stmt->execute([
            'home' => $homeTicketId,
            'origin' => $homeTicketId,
            'id' => $id,
        ]);
    }

    /**
     * @return list<int>
     */
    public function idsFromOrigin(int $originId, int $currentTicketId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM ticket_participants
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
