<?php

declare(strict_types=1);

namespace App\Modules\Access\Repositories;

use PDO;

final class EmailVerificationRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function insert(
        int $ticketId,
        int $participantId,
        string $tokenHash,
        string $codeHash,
        string $expiresAt
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO email_verifications
            (ticket_id, participant_id, token_hash, code_hash, attempts, expires_at)
            VALUES
            (:ticket_id, :participant_id, :token_hash, :code_hash, 0, :expires_at)'
        );
        $stmt->execute([
            'ticket_id' => $ticketId,
            'participant_id' => $participantId,
            'token_hash' => $tokenHash,
            'code_hash' => $codeHash,
            'expires_at' => $expiresAt,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByTokenHash(string $hash): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM email_verifications WHERE token_hash = :hash LIMIT 1'
        );
        $stmt->execute(['hash' => $hash]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @param list<int> $participantIds
     * @param list<int> $ticketIds
     * @return array<string, mixed>|null
     */
    public function latestOpen(array $participantIds, array $ticketIds, int $maxAttempts): ?array
    {
        $participantIds = array_values(array_filter($participantIds, static fn (int $id): bool => $id > 0));
        $ticketIds = array_values(array_filter($ticketIds, static fn (int $id): bool => $id > 0));
        if ($participantIds === [] && $ticketIds === []) {
            return null;
        }

        $clauses = [];
        $params = ['max_attempts' => $maxAttempts];
        if ($participantIds !== []) {
            $holders = [];
            foreach ($participantIds as $i => $id) {
                $key = 'p' . $i;
                $holders[] = ':' . $key;
                $params[$key] = $id;
            }
            $clauses[] = 'participant_id IN (' . implode(',', $holders) . ')';
        }
        if ($ticketIds !== []) {
            $holders = [];
            foreach ($ticketIds as $i => $id) {
                $key = 't' . $i;
                $holders[] = ':' . $key;
                $params[$key] = $id;
            }
            $clauses[] = 'ticket_id IN (' . implode(',', $holders) . ')';
        }

        $sql = 'SELECT * FROM email_verifications
                WHERE used_at IS NULL
                  AND expires_at > NOW()
                  AND attempts < :max_attempts
                  AND (' . implode(' OR ', $clauses) . ')
                ORDER BY id DESC
                LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function incrementAttempts(int $id): void
    {
        $stmt = $this->db->prepare(
            'UPDATE email_verifications SET attempts = attempts + 1 WHERE id = :id'
        );
        $stmt->execute(['id' => $id]);
    }

    public function markUsed(int $id): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE email_verifications SET used_at = NOW() WHERE id = :id AND used_at IS NULL'
        );
        $stmt->execute(['id' => $id]);

        return $stmt->rowCount() > 0;
    }

    public function invalidateOpen(int $participantId, int $ticketId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE email_verifications
             SET used_at = NOW()
             WHERE used_at IS NULL AND participant_id = :participant_id AND ticket_id = :ticket_id'
        );
        $stmt->execute([
            'participant_id' => $participantId,
            'ticket_id' => $ticketId,
        ]);
    }

    public function deleteForTicket(int $ticketId): void
    {
        $stmt = $this->db->prepare('DELETE FROM email_verifications WHERE ticket_id = :ticket_id');
        $stmt->execute(['ticket_id' => $ticketId]);
    }
}
