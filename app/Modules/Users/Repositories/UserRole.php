<?php

declare(strict_types=1);

namespace App\Modules\Users\Repositories;

use App\Core\ValueSet;
use PDO;

final class UserRole
{
    public const STAFF_ROLES = ['admin', 'agent', 'finance'];

    public function __construct(private readonly PDO $db)
    {
    }

    public function tableExists(): bool
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \'user_roles\''
        );
        $stmt->execute();
        $cached = (int) $stmt->fetchColumn() > 0;

        return $cached;
    }

    /**
     * @return list<string>
     */
    public function listForUser(int $userId): array
    {
        if ($userId < 1) {
            return [];
        }
        if (!$this->tableExists()) {
            $stmt = $this->db->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $userId]);
            $role = $stmt->fetchColumn();

            return is_string($role) && $role !== '' ? [$role] : [];
        }

        $stmt = $this->db->prepare(
            'SELECT role FROM user_roles WHERE user_id = :id ORDER BY FIELD(role, \'admin\', \'agent\', \'finance\', \'distributor\'), role ASC'
        );
        $stmt->execute(['id' => $userId]);
        $roles = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $role) {
            if (is_string($role) && $role !== '') {
                $roles[] = $role;
            }
        }

        return $roles;
    }

    public function has(int $userId, string $role): bool
    {
        return in_array($role, $this->listForUser($userId), true);
    }

    public function add(int $userId, string $role): void
    {
        ValueSet::assert('user_role', $role);
        if (!$this->tableExists()) {
            return;
        }
        $stmt = $this->db->prepare(
            'INSERT IGNORE INTO user_roles (user_id, role) VALUES (:user_id, :role)'
        );
        $stmt->execute(['user_id' => $userId, 'role' => $role]);
        $this->syncPrimaryRole($userId);
    }

    public function remove(int $userId, string $role): void
    {
        ValueSet::assert('user_role', $role);
        if (!$this->tableExists()) {
            return;
        }
        $stmt = $this->db->prepare(
            'DELETE FROM user_roles WHERE user_id = :user_id AND role = :role'
        );
        $stmt->execute(['user_id' => $userId, 'role' => $role]);
        $this->syncPrimaryRole($userId);
    }

    /**
     * Replace combinable staff roles while preserving distributor if present.
     *
     * @param list<string> $roles
     */
    public function replaceStaffRoles(int $userId, array $roles): void
    {
        $normalized = [];
        foreach ($roles as $role) {
            $role = trim((string) $role);
            if (in_array($role, self::STAFF_ROLES, true)) {
                ValueSet::assert('user_role', $role);
                $normalized[$role] = $role;
            }
        }
        if ($normalized === []) {
            $normalized['agent'] = 'agent';
        }

        if (!$this->tableExists()) {
            $primary = $this->pickPrimary(array_values($normalized));
            $stmt = $this->db->prepare('UPDATE users SET role = :role, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
            $stmt->execute(['id' => $userId, 'role' => $primary]);

            return;
        }

        $current = $this->listForUser($userId);
        $keepDistributor = in_array('distributor', $current, true);

        $this->db->beginTransaction();
        try {
            $del = $this->db->prepare(
                'DELETE FROM user_roles WHERE user_id = :user_id AND role IN (\'admin\', \'agent\', \'finance\')'
            );
            $del->execute(['user_id' => $userId]);

            $ins = $this->db->prepare(
                'INSERT INTO user_roles (user_id, role) VALUES (:user_id, :role)'
            );
            foreach ($normalized as $role) {
                $ins->execute(['user_id' => $userId, 'role' => $role]);
            }
            if ($keepDistributor) {
                $ins->execute(['user_id' => $userId, 'role' => 'distributor']);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $this->syncPrimaryRole($userId);
    }

    public function countActiveWithRole(string $role): int
    {
        ValueSet::assert('user_role', $role);
        if ($this->tableExists()) {
            $stmt = $this->db->prepare(
                'SELECT COUNT(DISTINCT u.id)
                 FROM users u
                 INNER JOIN user_roles ur ON ur.user_id = u.id AND ur.role = :role
                 WHERE u.is_active = 1'
            );
            $stmt->execute(['role' => $role]);

            return (int) $stmt->fetchColumn();
        }

        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM users WHERE role = :role AND is_active = 1'
        );
        $stmt->execute(['role' => $role]);

        return (int) $stmt->fetchColumn();
    }

    private function syncPrimaryRole(int $userId): void
    {
        $roles = $this->listForUser($userId);
        if ($roles === []) {
            return;
        }
        $primary = $this->pickPrimary($roles);
        $stmt = $this->db->prepare(
            'UPDATE users SET role = :role, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        $stmt->execute(['id' => $userId, 'role' => $primary]);
    }

    /**
     * @param list<string> $roles
     */
    private function pickPrimary(array $roles): string
    {
        foreach (['admin', 'agent', 'finance', 'distributor'] as $preferred) {
            if (in_array($preferred, $roles, true)) {
                return $preferred;
            }
        }

        return $roles[0] ?? 'agent';
    }
}
