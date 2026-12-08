<?php

declare(strict_types=1);

namespace App\Modules\Users\Repositories;

use App\Core\ValueSet;
use PDO;

final class User
{
    public const ROLES = ['admin', 'agent', 'finance', 'distributor'];
    public const STAFF_ROLES = ['admin', 'agent', 'finance'];
    public const DEFAULT_SEED_PASSWORD = 'Prime123';

    public function __construct(private readonly PDO $db)
    {
    }

    public static function passwordAlgo(): string|int
    {
        if (defined('PASSWORD_ARGON2ID')) {
            return PASSWORD_ARGON2ID;
        }
        return PASSWORD_BCRYPT;
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, self::passwordAlgo());
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => strtolower(trim($email))]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        $cols = 'id, name, email, role, is_active, last_login_at, created_at';
        if ($this->hasMustChangeColumn()) {
            $cols = 'id, name, email, role, is_active, must_change_password, last_login_at, created_at';
        }

        return $this->db->query(
            "SELECT {$cols} FROM users ORDER BY name ASC"
        )->fetchAll();
    }

    /**
     * Internal staff eligible to receive/own tickets (admin + agent).
     *
     * @return list<array<string, mixed>>
     */
    public function listStaff(bool $activeOnly = true): array
    {
        $roleRepo = new UserRole($this->db);
        if ($roleRepo->tableExists()) {
            $sql = "SELECT DISTINCT u.id, u.name, u.email, u.role, u.is_active, u.must_change_password, u.last_login_at, u.created_at
                    FROM users u
                    INNER JOIN user_roles ur ON ur.user_id = u.id
                    WHERE ur.role IN ('admin', 'agent', 'finance')";
            if ($activeOnly) {
                $sql .= ' AND u.is_active = 1';
            }
            $sql .= ' ORDER BY u.name ASC';

            return $this->db->query($sql)->fetchAll();
        }

        $sql = "SELECT id, name, email, role, is_active, must_change_password, last_login_at, created_at
                FROM users
                WHERE role IN ('admin', 'agent', 'finance')";
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY name ASC';

        return $this->db->query($sql)->fetchAll();
    }

    public function create(string $name, string $email, string $password, string $role = 'agent', bool $active = true): int
    {
        ValueSet::assert('user_role', $role);

        $mustChange = hash_equals($password, self::DEFAULT_SEED_PASSWORD) ? 1 : 0;

        $hasMustChange = $this->hasMustChangeColumn();
        if ($hasMustChange) {
            $stmt = $this->db->prepare(
                'INSERT INTO users (name, email, password_hash, role, is_active, must_change_password)
                 VALUES (:name, :email, :password_hash, :role, :is_active, :must_change_password)'
            );
            $stmt->execute([
                'name' => trim($name),
                'email' => strtolower(trim($email)),
                'password_hash' => self::hashPassword($password),
                'role' => $role,
                'is_active' => $active ? 1 : 0,
                'must_change_password' => $mustChange,
            ]);
        } else {
            $stmt = $this->db->prepare(
                'INSERT INTO users (name, email, password_hash, role, is_active)
                 VALUES (:name, :email, :password_hash, :role, :is_active)'
            );
            $stmt->execute([
                'name' => trim($name),
                'email' => strtolower(trim($email)),
                'password_hash' => self::hashPassword($password),
                'role' => $role,
                'is_active' => $active ? 1 : 0,
            ]);
        }

        $id = (int) $this->db->lastInsertId();
        (new UserRole($this->db))->add($id, $role);

        return $id;
    }

    public function update(int $id, string $name, string $email, string $role, bool $active, ?string $newPassword = null): bool
    {
        ValueSet::assert('user_role', $role);

        if ($newPassword !== null && $newPassword !== '') {
            $mustChange = hash_equals($newPassword, self::DEFAULT_SEED_PASSWORD) ? 1 : 0;
            if ($this->hasMustChangeColumn()) {
                $stmt = $this->db->prepare(
                    'UPDATE users SET name = :name, email = :email, role = :role, is_active = :is_active,
                     password_hash = :password_hash, must_change_password = :must_change,
                     updated_at = CURRENT_TIMESTAMP WHERE id = :id'
                );
                return $stmt->execute([
                    'id' => $id,
                    'name' => trim($name),
                    'email' => strtolower(trim($email)),
                    'role' => $role,
                    'is_active' => $active ? 1 : 0,
                    'password_hash' => self::hashPassword($newPassword),
                    'must_change' => $mustChange,
                ]);
            }

            $stmt = $this->db->prepare(
                'UPDATE users SET name = :name, email = :email, role = :role, is_active = :is_active,
                 password_hash = :password_hash, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
            );

            return $stmt->execute([
                'id' => $id,
                'name' => trim($name),
                'email' => strtolower(trim($email)),
                'role' => $role,
                'is_active' => $active ? 1 : 0,
                'password_hash' => self::hashPassword($newPassword),
            ]);
        }

        $stmt = $this->db->prepare(
            'UPDATE users SET name = :name, email = :email, role = :role, is_active = :is_active,
             updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );

        return $stmt->execute([
            'id' => $id,
            'name' => trim($name),
            'email' => strtolower(trim($email)),
            'role' => $role,
            'is_active' => $active ? 1 : 0,
        ]);
    }

    public function rehashPassword(int $id, string $plainPassword): void
    {
        $stmt = $this->db->prepare(
            'UPDATE users SET password_hash = :password_hash, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'password_hash' => self::hashPassword($plainPassword),
        ]);
    }

    public function changePassword(int $id, string $newPassword): void
    {
        // Keep must_change only if the new password is still the default seed.
        $mustChange = hash_equals($newPassword, self::DEFAULT_SEED_PASSWORD) ? 1 : 0;
        if ($this->hasMustChangeColumn()) {
            $stmt = $this->db->prepare(
                'UPDATE users SET password_hash = :password_hash,
                 must_change_password = :must_change,
                 updated_at = CURRENT_TIMESTAMP WHERE id = :id'
            );
            $stmt->execute([
                'id' => $id,
                'password_hash' => self::hashPassword($newPassword),
                'must_change' => $mustChange,
            ]);
            return;
        }

        $this->rehashPassword($id, $newPassword);
    }

    public function touchLastLogin(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    public function countAdmins(): int
    {
        return (new UserRole($this->db))->countActiveWithRole('admin');
    }

    public function setActive(int $id, bool $active): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE users SET is_active = :is_active, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );

        return $stmt->execute([
            'id' => $id,
            'is_active' => $active ? 1 : 0,
        ]);
    }

    public function forcePasswordChange(int $id, bool $force = true): bool
    {
        if (!$this->hasMustChangeColumn()) {
            return false;
        }
        $stmt = $this->db->prepare(
            'UPDATE users SET must_change_password = :flag, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );

        return $stmt->execute([
            'id' => $id,
            'flag' => $force ? 1 : 0,
        ]);
    }

    public function recordLoginAttempt(string $email, string $ip, bool $success): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO login_attempts (email, ip_address, success) VALUES (:email, :ip, :success)'
        );
        $stmt->execute([
            'email' => strtolower(trim($email)),
            'ip' => substr($ip, 0, 45),
            'success' => $success ? 1 : 0,
        ]);
    }

    public function countRecentFailedAttempts(string $email, int $windowSeconds): int
    {
        $window = max(60, $windowSeconds);
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE email = :email AND success = 0
             AND attempted_at >= (NOW() - INTERVAL {$window} SECOND)"
        );
        $stmt->execute(['email' => strtolower(trim($email))]);
        return (int) $stmt->fetchColumn();
    }

    public function countRecentFailedAttemptsByIp(string $ip, int $windowSeconds): int
    {
        $window = max(60, $windowSeconds);
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE ip_address = :ip AND success = 0
             AND attempted_at >= (NOW() - INTERVAL {$window} SECOND)"
        );
        $stmt->execute(['ip' => substr($ip, 0, 45)]);
        return (int) $stmt->fetchColumn();
    }

    public function lastFailedAttemptAt(string $email, string $ip): ?int
    {
        $stmt = $this->db->prepare(
            'SELECT UNIX_TIMESTAMP(attempted_at) FROM login_attempts
             WHERE success = 0 AND (email = :email OR ip_address = :ip)
             ORDER BY attempted_at DESC LIMIT 1'
        );
        $stmt->execute([
            'email' => strtolower(trim($email)),
            'ip' => substr($ip, 0, 45),
        ]);
        $value = $stmt->fetchColumn();
        return $value === false ? null : (int) $value;
    }

    private function hasMustChangeColumn(): bool
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = \'users\' AND column_name = \'must_change_password\''
        );
        $stmt->execute();
        $cached = (int) $stmt->fetchColumn() > 0;
        return $cached;
    }
}
