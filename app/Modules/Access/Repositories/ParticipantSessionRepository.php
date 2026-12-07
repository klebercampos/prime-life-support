<?php

declare(strict_types=1);

namespace App\Modules\Access\Repositories;

use PDO;

final class ParticipantSessionRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function insert(string $email, string $sessionHash, int $ttlSeconds): int
    {
        $expires = date('Y-m-d H:i:s', time() + max(300, $ttlSeconds));
        $stmt = $this->db->prepare(
            'INSERT INTO participant_sessions (email, session_hash, expires_at)
             VALUES (:email, :session_hash, :expires_at)'
        );
        $stmt->execute([
            'email' => strtolower(trim($email)),
            'session_hash' => $sessionHash,
            'expires_at' => $expires,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findOpen(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM participant_sessions
             WHERE id = :id AND revoked_at IS NULL AND expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function revokeEmail(string $email): void
    {
        $stmt = $this->db->prepare(
            'UPDATE participant_sessions
             SET revoked_at = NOW()
             WHERE email = :email AND revoked_at IS NULL'
        );
        $stmt->execute(['email' => strtolower(trim($email))]);
    }
}
