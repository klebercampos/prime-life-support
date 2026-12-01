<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class User
{
    public const ROLES = ['admin', 'agent', 'distributor'];

    public function __construct(private readonly PDO $db)
    {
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
        return $this->db->query('SELECT id, name, email, role, is_active, last_login_at, created_at FROM users ORDER BY name ASC')->fetchAll();
    }

    /**
     * Internal staff eligible to receive/own tickets (admin + agent).
     *
     * @return list<array<string, mixed>>
     */
    public function listStaff(bool $activeOnly = true): array
    {
        $sql = "SELECT id, name, email, role, is_active, last_login_at, created_at
                FROM users
                WHERE role IN ('admin', 'agent')";
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY name ASC';
        return $this->db->query($sql)->fetchAll();
    }

    public function create(string $name, string $email, string $password, string $role = 'agent', bool $active = true): int
    {
        if (!in_array($role, self::ROLES, true)) {
            throw new RuntimeException('Invalid role');
        }

        $stmt = $this->db->prepare(
            'INSERT INTO users (name, email, password_hash, role, is_active)
             VALUES (:name, :email, :password_hash, :role, :is_active)'
        );
        $stmt->execute([
            'name' => trim($name),
            'email' => strtolower(trim($email)),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => $role,
            'is_active' => $active ? 1 : 0,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, string $name, string $email, string $role, bool $active, ?string $newPassword = null): bool
    {
        if (!in_array($role, self::ROLES, true)) {
            throw new RuntimeException('Invalid role');
        }

        if ($newPassword !== null && $newPassword !== '') {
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
                'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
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

    public function touchLastLogin(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    public function countAdmins(): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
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
}
