<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Repositories;

use PDO;

final class OrganizationUser
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByOrganization(int $organizationId): array
    {
        $stmt = $this->db->prepare(
            'SELECT ou.*, u.name AS user_name, u.email AS user_email, u.role AS user_role
             FROM organization_users ou
             INNER JOIN users u ON u.id = ou.user_id
             WHERE ou.organization_id = :organization_id
             ORDER BY u.name ASC'
        );
        $stmt->execute(['organization_id' => $organizationId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByUser(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT ou.*, o.name AS organization_name, o.type AS organization_type
             FROM organization_users ou
             INNER JOIN organizations o ON o.id = ou.organization_id
             WHERE ou.user_id = :user_id
             ORDER BY o.name ASC'
        );
        $stmt->execute(['user_id' => $userId]);
        return $stmt->fetchAll();
    }

    public function attach(int $organizationId, int $userId, string $memberRole = 'member'): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO organization_users (organization_id, user_id, member_role)
             VALUES (:organization_id, :user_id, :member_role)
             ON DUPLICATE KEY UPDATE member_role = VALUES(member_role)'
        );
        $stmt->execute([
            'organization_id' => $organizationId,
            'user_id' => $userId,
            'member_role' => $memberRole,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function detach(int $organizationId, int $userId): bool
    {
        $stmt = $this->db->prepare(
            'DELETE FROM organization_users WHERE organization_id = :organization_id AND user_id = :user_id'
        );
        return $stmt->execute([
            'organization_id' => $organizationId,
            'user_id' => $userId,
        ]);
    }

    public function userBelongsTo(int $userId, int $organizationId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM organization_users
             WHERE user_id = :user_id AND organization_id = :organization_id'
        );
        $stmt->execute(['user_id' => $userId, 'organization_id' => $organizationId]);
        return (int) $stmt->fetchColumn() > 0;
    }
}
