<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Repositories;

use PDO;

final class Contact
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM contacts WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByOrganization(int $organizationId, bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM contacts WHERE organization_id = :organization_id';
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY is_primary DESC, name ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['organization_id' => $organizationId]);
        return $stmt->fetchAll();
    }

    public function findByOrgEmail(int $organizationId, string $email): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM contacts WHERE organization_id = :organization_id AND email = :email LIMIT 1'
        );
        $stmt->execute([
            'organization_id' => $organizationId,
            'email' => strtolower(trim($email)),
        ]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO contacts
            (organization_id, name, email, phone, job_title, is_primary, is_active)
            VALUES
            (:organization_id, :name, :email, :phone, :job_title, :is_primary, :is_active)'
        );
        $stmt->execute([
            'organization_id' => (int) $data['organization_id'],
            'name' => trim((string) $data['name']),
            'email' => ($data['email'] ?? '') !== '' ? strtolower(trim((string) $data['email'])) : null,
            'phone' => ($data['phone'] ?? '') !== '' ? trim((string) $data['phone']) : null,
            'job_title' => ($data['job_title'] ?? '') !== '' ? trim((string) $data['job_title']) : null,
            'is_primary' => !empty($data['is_primary']) ? 1 : 0,
            'is_active' => !isset($data['is_active']) || !empty($data['is_active']) ? 1 : 0,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE contacts SET
                name = :name, email = :email, phone = :phone, job_title = :job_title,
                is_primary = :is_primary, is_active = :is_active, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        return $stmt->execute([
            'id' => $id,
            'name' => trim((string) $data['name']),
            'email' => ($data['email'] ?? '') !== '' ? strtolower(trim((string) $data['email'])) : null,
            'phone' => ($data['phone'] ?? '') !== '' ? trim((string) $data['phone']) : null,
            'job_title' => ($data['job_title'] ?? '') !== '' ? trim((string) $data['job_title']) : null,
            'is_primary' => !empty($data['is_primary']) ? 1 : 0,
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ]);
    }
}
