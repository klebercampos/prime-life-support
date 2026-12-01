<?php

declare(strict_types=1);

namespace App\Models;

use PDO;

final class AccessToken
{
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
        int $ttlSeconds = 86400
    ): array {
        $plain = bin2hex(random_bytes(32));
        $hash = hash('sha256', $plain);
        $expires = date('Y-m-d H:i:s', time() + $ttlSeconds);

        $stmt = $this->db->prepare(
            'INSERT INTO access_tokens
            (token_hash, purpose, ticket_id, attachment_id, email, created_by, expires_at)
            VALUES
            (:token_hash, :purpose, :ticket_id, :attachment_id, :email, :created_by, :expires_at)'
        );
        $stmt->execute([
            'token_hash' => $hash,
            'purpose' => $purpose,
            'ticket_id' => $ticketId,
            'attachment_id' => $attachmentId,
            'email' => $email !== null ? strtolower(trim($email)) : null,
            'created_by' => $createdBy,
            'expires_at' => $expires,
        ]);

        return ['plain' => $plain, 'id' => (int) $this->db->lastInsertId()];
    }

    public function findValid(string $plainToken, ?string $purpose = null): ?array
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
        $sql .= ' LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function revoke(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE access_tokens SET revoked_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    public function markUsed(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE access_tokens SET used_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }
}
