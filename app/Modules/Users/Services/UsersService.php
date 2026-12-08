<?php

declare(strict_types=1);

namespace App\Modules\Users\Services;

use App\Core\AuditLog;
use App\Modules\Users\Repositories\User;
use App\Modules\Users\Repositories\UserRole;
use PDO;
use RuntimeException;

/**
 * Public API for staff users and combinable roles.
 */
final class UsersService
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $user = (new User($this->db))->findById($id);
        if ($user === null) {
            return null;
        }
        $user['roles'] = (new UserRole($this->db))->listForUser($id);

        return $user;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listStaff(bool $activeOnly = true): array
    {
        $rows = (new User($this->db))->listStaff($activeOnly);
        $roles = new UserRole($this->db);
        foreach ($rows as &$row) {
            $row['roles'] = $roles->listForUser((int) $row['id']);
        }
        unset($row);

        return $rows;
    }

    /**
     * @return list<string>
     */
    public function rolesOf(int $userId): array
    {
        return (new UserRole($this->db))->listForUser($userId);
    }

    public function hasRole(int $userId, string $role): bool
    {
        if ($role === 'finance' && (new UserRole($this->db))->has($userId, 'admin')) {
            return true;
        }

        return (new UserRole($this->db))->has($userId, $role);
    }

    /**
     * @param list<string> $roles
     * @param array{actor_id?: int|null, actor_email?: string|null, ip?: string|null} $audit
     */
    public function setStaffRoles(int $userId, array $roles, array $audit = []): void
    {
        $userModel = new User($this->db);
        $existing = $userModel->findById($userId);
        if ($existing === null) {
            throw new RuntimeException('user_missing');
        }

        $roleRepo = new UserRole($this->db);
        $before = $roleRepo->listForUser($userId);
        $hadAdmin = in_array('admin', $before, true) && !empty($existing['is_active']);
        $willHaveAdmin = in_array('admin', $roles, true);

        if ($hadAdmin && !$willHaveAdmin && $roleRepo->countActiveWithRole('admin') <= 1) {
            throw new RuntimeException('last_admin');
        }

        $roleRepo->replaceStaffRoles($userId, $roles);
        $after = $roleRepo->listForUser($userId);

        (new AuditLog($this->db))->record(
            'user_roles_changed',
            'user',
            (string) $userId,
            'roles=' . implode(',', $before),
            'roles=' . implode(',', $after),
            isset($audit['actor_id']) ? (int) $audit['actor_id'] : null,
            isset($audit['actor_email']) ? (string) $audit['actor_email'] : null,
            isset($audit['ip']) ? (string) $audit['ip'] : null
        );
    }

    /**
     * @param array{actor_id?: int|null, actor_email?: string|null, ip?: string|null} $audit
     */
    public function toggleFinance(int $userId, bool $enable, array $audit = []): void
    {
        $roleRepo = new UserRole($this->db);
        $before = $roleRepo->listForUser($userId);
        $has = in_array('finance', $before, true);
        if ($enable === $has) {
            return;
        }

        if ($enable) {
            $roleRepo->add($userId, 'finance');
        } else {
            $roleRepo->remove($userId, 'finance');
        }

        $after = $roleRepo->listForUser($userId);
        (new AuditLog($this->db))->record(
            $enable ? 'user_role_finance_added' : 'user_role_finance_removed',
            'user',
            (string) $userId,
            'roles=' . implode(',', $before),
            'roles=' . implode(',', $after),
            isset($audit['actor_id']) ? (int) $audit['actor_id'] : null,
            isset($audit['actor_email']) ? (string) $audit['actor_email'] : null,
            isset($audit['ip']) ? (string) $audit['ip'] : null
        );
    }

    public function countActiveAdmins(): int
    {
        return (new UserRole($this->db))->countActiveWithRole('admin');
    }
}
