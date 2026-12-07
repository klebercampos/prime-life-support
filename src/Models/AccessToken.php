<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\ValueSet;
use PDO;

final class AccessToken
{
    public const PURPOSE_TICKET_ACCESS = 'ticket_access';
    public const PURPOSE_FILE_DOWNLOAD = 'file_download';
    public const PURPOSE_INVITE = 'invite';
    public const PURPOSE_PASSWORD_RESET = 'password_reset';

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array{plain: string, id: int}
     */
    public function create(
        string $purpose,
        ?int $ticketId = null,
        ?int $attachmentId = null,
        ?string $email = null,
        ?int $createdBy = null,
        int $ttlSeconds = 86400,
        string $viewerRole = 'end_customer'
    ): array {
        $plain = bin2hex(random_bytes(32));
        $hash = hash('sha256', $plain);
        $expires = date('Y-m-d H:i:s', time() + $ttlSeconds);

        ValueSet::assert('access_purpose', $purpose);
        if (!ValueSet::allows('viewer_role', $viewerRole)) {
            $viewerRole = 'end_customer';
        }

        $stmt = $this->db->prepare(
            'INSERT INTO access_tokens
            (token_hash, purpose, ticket_id, attachment_id, email, viewer_role, created_by, expires_at)
            VALUES
            (:token_hash, :purpose, :ticket_id, :attachment_id, :email, :viewer_role, :created_by, :expires_at)'
        );
        $stmt->execute([
            'token_hash' => $hash,
            'purpose' => $purpose,
            'ticket_id' => $ticketId,
            'attachment_id' => $attachmentId,
            'email' => $email !== null ? strtolower(trim($email)) : null,
            'viewer_role' => $viewerRole,
            'created_by' => $createdBy,
            'expires_at' => $expires,
        ]);

        return ['plain' => $plain, 'id' => (int) $this->db->lastInsertId()];
    }

    /**
     * @param bool $requireUnused When true, used tokens are rejected (password_reset).
     *                            Invite/ticket_access keep working until expiry for compatibility
     *                            with already-sent links; callers should still markUsed and prefer session.
     */
    public function findValid(string $plainToken, ?string $purpose = null, bool $requireUnused = false): ?array
    {
        $hash = hash('sha256', $plainToken);
        $sql = 'SELECT * FROM access_tokens
                WHERE token_hash = :hash
                  AND revoked_at IS NULL
                  AND expires_at > NOW()';
        $params = ['hash' => $hash];
        if ($purpose !== null) {
            $sql .= ' AND purpose = :purpose';
            $params['purpose'] = $purpose;
        }
        if ($requireUnused) {
            $sql .= ' AND used_at IS NULL';
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByTicket(int $ticketId, ?string $purpose = null): array
    {
        $sql = 'SELECT id, purpose, ticket_id, email, viewer_role, created_by, expires_at, revoked_at, used_at, created_at
                FROM access_tokens
                WHERE ticket_id = :ticket_id';
        $params = ['ticket_id' => $ticketId];
        if ($purpose !== null) {
            $sql .= ' AND purpose = :purpose';
            $params['purpose'] = $purpose;
        }
        $sql .= ' ORDER BY created_at DESC, id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function revoke(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE access_tokens SET revoked_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    public function revokeActiveForEmailPurpose(string $email, string $purpose): void
    {
        $stmt = $this->db->prepare(
            'UPDATE access_tokens
             SET revoked_at = NOW()
             WHERE email = :email AND purpose = :purpose
               AND revoked_at IS NULL AND used_at IS NULL AND expires_at > NOW()'
        );
        $stmt->execute([
            'email' => strtolower(trim($email)),
            'purpose' => $purpose,
        ]);
    }

    public function markUsed(int $id): void
    {
        $stmt = $this->db->prepare(
            'UPDATE access_tokens SET used_at = NOW() WHERE id = :id AND used_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
    }
}
