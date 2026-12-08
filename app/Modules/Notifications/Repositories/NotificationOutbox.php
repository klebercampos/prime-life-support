<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Repositories;

use App\Core\ValueSet;
use PDO;
use PDOException;

final class NotificationOutbox
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_SKIPPED = 'skipped';

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array{
     *   dedupe_key: string,
     *   ticket_id?: ?int,
     *   event_type: string,
     *   template_key: string,
     *   recipient_email: string,
     *   recipient_name?: ?string,
     *   original_recipient_email?: ?string,
     *   subject: string,
     *   body_html: string,
     *   body_text?: ?string,
     *   visibility?: ?string,
     *   max_attempts?: int,
     *   scheduled_at?: ?string,
     *   meta?: array<string, mixed>|null
     * } $data
     * @return array{id: int, duplicate: bool}
     */
    public function enqueue(array $data): array
    {
        $sql = 'INSERT INTO notification_outbox
            (dedupe_key, ticket_id, event_type, template_key, recipient_email, recipient_name,
             original_recipient_email, subject, body_html, body_text, visibility, status,
             attempts, max_attempts, scheduled_at, meta_json)
            VALUES
            (:dedupe_key, :ticket_id, :event_type, :template_key, :recipient_email, :recipient_name,
             :original_recipient_email, :subject, :body_html, :body_text, :visibility, :status,
             0, :max_attempts, :scheduled_at, :meta_json)';

        try {
            $stmt = $this->db->prepare($sql);
            ValueSet::assert('outbox_status', self::STATUS_PENDING);
            $stmt->execute([
                'dedupe_key' => $data['dedupe_key'],
                'ticket_id' => $data['ticket_id'] ?? null,
                'event_type' => $data['event_type'],
                'template_key' => $data['template_key'],
                'recipient_email' => strtolower(trim($data['recipient_email'])),
                'recipient_name' => $data['recipient_name'] ?? null,
                'original_recipient_email' => isset($data['original_recipient_email'])
                    ? strtolower(trim((string) $data['original_recipient_email']))
                    : null,
                'subject' => $data['subject'],
                'body_html' => $data['body_html'],
                'body_text' => $data['body_text'] ?? null,
                'visibility' => $data['visibility'] ?? null,
                'status' => self::STATUS_PENDING,
                'max_attempts' => (int) ($data['max_attempts'] ?? 5),
                'scheduled_at' => $data['scheduled_at'] ?? null,
                'meta_json' => isset($data['meta']) && is_array($data['meta'])
                    ? json_encode($data['meta'], JSON_UNESCAPED_UNICODE)
                    : null,
            ]);

            return ['id' => (int) $this->db->lastInsertId(), 'duplicate' => false];
        } catch (PDOException $e) {
            if ($this->isDuplicateKey($e)) {
                $existing = $this->findByDedupeKey($data['dedupe_key']);
                return [
                    'id' => $existing !== null ? (int) $existing['id'] : 0,
                    'duplicate' => true,
                ];
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array{id: int, duplicate: bool}
     */
    public function enqueueSkipped(array $data): array
    {
        $sql = 'INSERT INTO notification_outbox
            (dedupe_key, ticket_id, event_type, template_key, recipient_email, recipient_name,
             original_recipient_email, subject, body_html, body_text, visibility, status,
             attempts, max_attempts, last_error, scheduled_at, meta_json)
            VALUES
            (:dedupe_key, :ticket_id, :event_type, :template_key, :recipient_email, :recipient_name,
             :original_recipient_email, :subject, :body_html, :body_text, :visibility, :status,
             0, 0, :last_error, NULL, :meta_json)';

        try {
            ValueSet::assert('outbox_status', self::STATUS_SKIPPED);
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                'dedupe_key' => $data['dedupe_key'],
                'ticket_id' => $data['ticket_id'] ?? null,
                'event_type' => $data['event_type'],
                'template_key' => $data['template_key'],
                'recipient_email' => strtolower(trim((string) $data['recipient_email'])),
                'recipient_name' => $data['recipient_name'] ?? null,
                'original_recipient_email' => isset($data['original_recipient_email'])
                    ? strtolower(trim((string) $data['original_recipient_email']))
                    : null,
                'subject' => $data['subject'],
                'body_html' => $data['body_html'],
                'body_text' => $data['body_text'] ?? null,
                'visibility' => $data['visibility'] ?? null,
                'status' => self::STATUS_SKIPPED,
                'last_error' => mb_substr((string) ($data['last_error'] ?? 'ignored'), 0, 2000),
                'meta_json' => isset($data['meta']) && is_array($data['meta'])
                    ? json_encode($data['meta'], JSON_UNESCAPED_UNICODE)
                    : null,
            ]);

            return ['id' => (int) $this->db->lastInsertId(), 'duplicate' => false];
        } catch (PDOException $e) {
            if ($this->isDuplicateKey($e)) {
                $existing = $this->findByDedupeKey($data['dedupe_key']);
                return [
                    'id' => $existing !== null ? (int) $existing['id'] : 0,
                    'duplicate' => true,
                ];
            }
            throw $e;
        }
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM notification_outbox WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public function findByDedupeKey(string $key): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM notification_outbox WHERE dedupe_key = :k LIMIT 1');
        $stmt->execute(['k' => $key]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listByTicket(int $ticketId, int $limit = 100): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM notification_outbox
             WHERE ticket_id = :ticket_id
             ORDER BY created_at DESC, id DESC
             LIMIT ' . (int) $limit
        );
        $stmt->execute(['ticket_id' => $ticketId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function claimPending(int $limit = 25): array
    {
        $limit = max(1, min(100, $limit));
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->query(
                "SELECT id FROM notification_outbox
                 WHERE status = 'pending'
                   AND (scheduled_at IS NULL OR scheduled_at <= NOW())
                 ORDER BY id ASC
                 LIMIT {$limit}
                 FOR UPDATE"
            );
            $ids = array_map(static fn ($r) => (int) $r['id'], $stmt->fetchAll());
            if ($ids === []) {
                $this->db->commit();
                return [];
            }

            $in = implode(',', $ids);
            $this->db->exec(
                "UPDATE notification_outbox
                 SET status = 'processing', updated_at = CURRENT_TIMESTAMP
                 WHERE id IN ({$in}) AND status = 'pending'"
            );

            $rows = $this->db->query(
                "SELECT * FROM notification_outbox WHERE id IN ({$in}) ORDER BY id ASC"
            )->fetchAll();

            $this->db->commit();
            return $rows;
        } catch (PDOException $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function markSent(int $id, int $attemptNo, string $transportMode): void
    {
        $stmt = $this->db->prepare(
            "UPDATE notification_outbox
             SET status = 'sent',
                 attempts = :attempts,
                 last_error = NULL,
                 last_attempt_at = NOW(),
                 sent_at = NOW(),
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id"
        );
        $stmt->execute(['attempts' => $attemptNo, 'id' => $id]);
        $this->recordAttempt($id, $attemptNo, 'sent', $transportMode, null);
    }

    public function markFailed(int $id, int $attemptNo, int $maxAttempts, string $error, ?string $transportMode = null): void
    {
        $final = $attemptNo >= $maxAttempts ? self::STATUS_FAILED : self::STATUS_PENDING;
        ValueSet::assert('outbox_status', $final);
        $delayMinutes = match (true) {
            $attemptNo <= 1 => 1,
            $attemptNo === 2 => 2,
            $attemptNo === 3 => 5,
            $attemptNo === 4 => 10,
            default => 30,
        };

        $stmt = $this->db->prepare(
            "UPDATE notification_outbox
             SET status = :status,
                 attempts = :attempts,
                 last_error = :error,
                 last_attempt_at = NOW(),
                 scheduled_at = CASE
                     WHEN :status2 = 'pending' THEN DATE_ADD(NOW(), INTERVAL {$delayMinutes} MINUTE)
                     ELSE scheduled_at
                 END,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id"
        );
        $stmt->execute([
            'status' => $final,
            'status2' => $final,
            'attempts' => $attemptNo,
            'error' => mb_substr($error, 0, 2000),
            'id' => $id,
        ]);
        $this->recordAttempt($id, $attemptNo, 'failed', $transportMode, $error);
    }

    /**
     * Requeue failed/cancelled and reset attempts so the worker can retry.
     */
    public function requeue(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE notification_outbox
             SET status = 'pending',
                 attempts = 0,
                 scheduled_at = NULL,
                 last_error = NULL,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id AND status IN ('failed', 'cancelled')"
        );
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    public function resetAttempts(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE notification_outbox
             SET attempts = 0,
                 scheduled_at = NULL,
                 last_error = NULL,
                 status = 'pending',
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id AND status IN ('pending', 'failed', 'cancelled')"
        );
        $stmt->execute(['id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAttempts(int $outboxId): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM notification_attempts WHERE outbox_id = :id ORDER BY attempt_no ASC, id ASC'
        );
        $stmt->execute(['id' => $outboxId]);
        return $stmt->fetchAll();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRecent(int $limit = 50, ?string $status = null): array
    {
        $limit = max(1, min(200, $limit));
        if ($status !== null && $status !== '') {
            $stmt = $this->db->prepare(
                'SELECT * FROM notification_outbox WHERE status = :status
                 ORDER BY created_at DESC, id DESC LIMIT ' . $limit
            );
            $stmt->execute(['status' => $status]);
            return $stmt->fetchAll();
        }

        return $this->db->query(
            'SELECT * FROM notification_outbox ORDER BY created_at DESC, id DESC LIMIT ' . $limit
        )->fetchAll();
    }

    /**
     * @param array{status?: ?string, event?: ?string, date_from?: ?string, date_to?: ?string, page?: int, per_page?: int} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function search(array $filters = []): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 40)));
        $where = ['1=1'];
        $params = [];

        $status = trim((string) ($filters['status'] ?? ''));
        if ($status !== '') {
            $where[] = 'status = :status';
            $params['status'] = $status;
        }
        $event = trim((string) ($filters['event'] ?? ''));
        if ($event !== '') {
            $where[] = '(event_type = :event OR template_key = :event2)';
            $params['event'] = $event;
            $params['event2'] = $event;
        }
        $dateFrom = trim((string) ($filters['date_from'] ?? ''));
        if ($dateFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
            $where[] = 'created_at >= :date_from';
            $params['date_from'] = $dateFrom . ' 00:00:00';
        }
        $dateTo = trim((string) ($filters['date_to'] ?? ''));
        if ($dateTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
            $where[] = 'created_at <= :date_to';
            $params['date_to'] = $dateTo . ' 23:59:59';
        }

        $sqlWhere = implode(' AND ', $where);
        $countStmt = $this->db->prepare("SELECT COUNT(*) FROM notification_outbox WHERE {$sqlWhere}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $offset = ($page - 1) * $perPage;
        $stmt = $this->db->prepare(
            "SELECT * FROM notification_outbox WHERE {$sqlWhere}
             ORDER BY created_at DESC, id DESC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $stmt->execute($params);

        return [
            'rows' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * @return array{pending: int, failed: int, sent: int, skipped: int}
     */
    public function counts(): array
    {
        $out = ['pending' => 0, 'failed' => 0, 'sent' => 0, 'skipped' => 0];
        $rows = $this->db->query(
            "SELECT status, COUNT(*) AS c FROM notification_outbox
             WHERE status IN ('pending','failed','sent','skipped')
             GROUP BY status"
        )->fetchAll();
        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? '');
            if (isset($out[$status])) {
                $out[$status] = (int) $row['c'];
            }
        }
        return $out;
    }

    private function recordAttempt(
        int $outboxId,
        int $attemptNo,
        string $status,
        ?string $transportMode,
        ?string $error
    ): void {
        ValueSet::assert('attempt_status', $status);
        $stmt = $this->db->prepare(
            'INSERT INTO notification_attempts
            (outbox_id, attempt_no, status, transport_mode, error_message)
            VALUES
            (:outbox_id, :attempt_no, :status, :transport_mode, :error_message)'
        );
        $stmt->execute([
            'outbox_id' => $outboxId,
            'attempt_no' => $attemptNo,
            'status' => $status,
            'transport_mode' => $transportMode,
            'error_message' => $error !== null ? mb_substr($error, 0, 2000) : null,
        ]);
    }

    private function isDuplicateKey(PDOException $e): bool
    {
        $code = (string) $e->getCode();
        if ($code === '23000') {
            return true;
        }
        $msg = $e->getMessage();
        return str_contains($msg, '1062') || str_contains(strtolower($msg), 'duplicate');
    }
}
