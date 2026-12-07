<?php

declare(strict_types=1);

namespace App\Modules\Access\Repositories;

use App\Core\ValueSet;
use PDO;

/**
 * Rows in the existing access_tokens table. Hashes only.
 */
final class LoginTokenRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function insert(
        string $purpose,
        string $email,
        string $tokenHash,
        ?int $ticketId,
        int $ttlSeconds,
        ?string $ip
    ): int {
        ValueSet::assert('access_purpose', $purpose);
        $expires = date('Y-m-d H:i:s', time() + max(60, $ttlSeconds));
        $stmt = $this->db->prepare(
            'INSERT INTO access_tokens
            (token_hash, purpose, ticket_id, email, viewer_role, expires_at, ip)
            VALUES
            (:token_hash, :purpose, :ticket_id, :email, :viewer_role, :expires_at, :ip)'
        );
        $stmt->execute([
            'token_hash' => $tokenHash,
            'purpose' => $purpose,
            'ticket_id' => $ticketId,
            'email' => strtolower(trim($email)),
            'viewer_role' => 'end_customer',
            'expires_at' => $expires,
            'ip' => $ip !== null && $ip !== '' ? substr($ip, 0, 45) : null,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Single-use login token. A second call, or an expired row, returns null.
     *
     * @return array<string, mixed>|null
     */
    public function consumeLogin(string $plain): ?array
    {
        $hash = hash('sha256', $plain);
        $stmt = $this->db->prepare(
            "SELECT * FROM access_tokens
             WHERE token_hash = :hash AND purpose = 'login'
               AND used_at IS NULL AND revoked_at IS NULL AND expires_at > NOW()
             LIMIT 1"
        );
        $stmt->execute(['hash' => $hash]);
        $row = $stmt->fetch();
        if ($row === false) {
            return null;
        }

        $mark = $this->db->prepare(
            'UPDATE access_tokens SET used_at = NOW() WHERE id = :id AND used_at IS NULL'
        );
        $mark->execute(['id' => (int) $row['id']]);
        if ($mark->rowCount() === 0) {
            return null;
        }

        return $row;
    }

    /**
     * Legacy invite: valid until expiry even after the first visit.
     *
     * @return array<string, mixed>|null
     */
    public function findLiveInvite(string $plain): ?array
    {
        $hash = hash('sha256', $plain);
        $stmt = $this->db->prepare(
            "SELECT * FROM access_tokens
             WHERE token_hash = :hash AND purpose = 'invite'
               AND revoked_at IS NULL AND expires_at > NOW()
             LIMIT 1"
        );
        $stmt->execute(['hash' => $hash]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function markUsed(string $tokenHash): void
    {
        $stmt = $this->db->prepare(
            'UPDATE access_tokens SET used_at = NOW() WHERE token_hash = :hash AND used_at IS NULL'
        );
        $stmt->execute(['hash' => $tokenHash]);
    }

    public function invalidateVerify(string $email, int $ticketId): void
    {
        $stmt = $this->db->prepare(
            "UPDATE access_tokens
             SET used_at = NOW()
             WHERE purpose = 'verify' AND email = :email AND ticket_id = :ticket_id AND used_at IS NULL"
        );
        $stmt->execute([
            'email' => strtolower(trim($email)),
            'ticket_id' => $ticketId,
        ]);
    }
}
