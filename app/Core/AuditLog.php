<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Append-only security/business audit trail.
 * Never pass passwords, tokens, or raw secrets into summaries.
 */
final class AuditLog
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function record(
        string $action,
        string $entityType,
        ?string $entityId = null,
        ?string $beforeSummary = null,
        ?string $afterSummary = null,
        ?int $actorUserId = null,
        ?string $actorEmail = null,
        ?string $ipAddress = null
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO audit_log
            (actor_user_id, actor_email, action, entity_type, entity_id, before_summary, after_summary, ip_address)
             VALUES
            (:actor_user_id, :actor_email, :action, :entity_type, :entity_id, :before_summary, :after_summary, :ip_address)'
        );
        $stmt->execute([
            'actor_user_id' => $actorUserId,
            'actor_email' => $actorEmail !== null ? strtolower(trim($actorEmail)) : null,
            'action' => substr($action, 0, 64),
            'entity_type' => substr($entityType, 0, 64),
            'entity_id' => $entityId !== null ? substr($entityId, 0, 64) : null,
            'before_summary' => $this->sanitizeSummary($beforeSummary),
            'after_summary' => $this->sanitizeSummary($afterSummary),
            'ip_address' => $ipAddress !== null ? substr($ipAddress, 0, 45) : null,
        ]);
    }

    private function sanitizeSummary(?string $summary): ?string
    {
        if ($summary === null) {
            return null;
        }
        $summary = preg_replace('/\b(password|token|secret|authorization)=[^\s&]+/i', '$1=[redacted]', $summary) ?? $summary;
        $summary = preg_replace('/([?&]token=)[^&\s]+/i', '$1[redacted]', $summary) ?? $summary;
        return mb_substr($summary, 0, 4000);
    }
}
