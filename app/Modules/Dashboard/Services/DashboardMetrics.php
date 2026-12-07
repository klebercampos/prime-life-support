<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Services;

use PDO;

/**
 * Operational indicators for the Prime admin panel (FASE 5).
 *
 * Calculation criteria (documented for acceptance):
 *
 * 1) Stale / without update
 *    Open tickets (status NOT IN Concluído, Cancelado) whose updated_at
 *    is older than N days (default 7). Count and sample list.
 *
 * 2) First response time (hours)
 *    For each ticket that has at least one AGENT message in ticket_messages,
 *    measure TIMESTAMPDIFF(HOUR, tickets.created_at, MIN(agent_message.created_at)).
 *    Indicator = average of those diffs. Tickets without agent reply are excluded.
 *
 * 3) Completion time (hours)
 *    For tickets with status = Concluído, prefer the earliest ticket_events row
 *    with event_type = status_changed and summary containing "→ Concluído".
 *    Fallback: tickets.updated_at. Indicator = average hours from created_at.
 *
 * 4) By distributor / end customer
 *    COUNT(*) of tickets grouped by distributor_organization_id or
 *    end_customer_organization_id (joined to organizations.name).
 *
 * 5) RMA queue size
 *    Tickets in status Aguardando Envio RMA OR with at least one rma_records row.
 */
final class DashboardMetrics
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(int $staleDays = 7): array
    {
        return [
            'criteria' => $this->criteriaText($staleDays),
            'stale_days' => $staleDays,
            'stale_count' => $this->countStale($staleDays),
            'new_count' => $this->scalar(
                "SELECT COUNT(*) FROM tickets
                 WHERE is_notified = 0
                   AND (status_code IS NULL OR status_code <> 'unverified')"
            ),
            'open_count' => $this->scalar(
                "SELECT COUNT(*) FROM tickets
                 WHERE (status_code IS NULL OR status_code NOT IN ('closed','unverified'))
                   AND (status_code IS NOT NULL OR status NOT IN ('Concluído','Cancelado'))"
            ),
            'rma_queue_count' => $this->countRmaQueue(),
            'avg_first_response_hours' => $this->avgFirstResponseHours(),
            'avg_completion_hours' => $this->avgCompletionHours(),
            'by_status' => $this->countByStatus(),
            'by_distributor' => $this->countByOrganization('distributor_organization_id'),
            'by_end_customer' => $this->countByOrganization('end_customer_organization_id'),
        ];
    }

    public function countStale(int $days = 7): int
    {
        $days = max(1, $days);
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM tickets
             WHERE (
                (status_code IS NOT NULL AND status_code NOT IN ('closed','unverified'))
                OR (status_code IS NULL AND status NOT IN ('Concluído','Cancelado'))
             )
               AND updated_at < (NOW() - INTERVAL {$days} DAY)"
        );
        return (int) $stmt->fetchColumn();
    }

    public function countRmaQueue(): int
    {
        return $this->scalar(
            "SELECT COUNT(DISTINCT t.id)
             FROM tickets t
             LEFT JOIN rma_records r ON r.ticket_id = t.id
             WHERE (t.status_code IS NULL OR t.status_code <> 'unverified')
               AND (t.status_code = 'in_progress' OR t.status = 'Aguardando Envio RMA' OR r.id IS NOT NULL)"
        );
    }

    public function avgFirstResponseHours(): ?float
    {
        $sql = "SELECT AVG(diff_hours) FROM (
                    SELECT TIMESTAMPDIFF(HOUR, t.created_at, MIN(m.created_at)) AS diff_hours
                    FROM tickets t
                    INNER JOIN ticket_messages m
                        ON m.ticket_id = t.id AND m.sender_type = 'AGENT'
                    WHERE t.status_code IS NULL OR t.status_code <> 'unverified'
                    GROUP BY t.id
                ) x";
        $value = $this->db->query($sql)->fetchColumn();
        if ($value === false || $value === null) {
            return null;
        }
        return round((float) $value, 1);
    }

    public function avgCompletionHours(): ?float
    {
        $sql = <<<'SQL'
            SELECT AVG(diff_hours) FROM (
                SELECT TIMESTAMPDIFF(
                    HOUR,
                    t.created_at,
                    COALESCE((
                        SELECT MIN(e.created_at)
                        FROM ticket_events e
                        WHERE e.ticket_id = t.id
                          AND e.event_type = 'status_changed'
                          AND (
                            e.summary LIKE '%→ Concluído%'
                            OR JSON_UNQUOTE(JSON_EXTRACT(e.meta_json, '$.to')) IN ('closed', 'Concluído')
                            OR JSON_UNQUOTE(JSON_EXTRACT(e.meta_json, '$.legacy_summary')) LIKE '%→ Concluído%'
                          )
                          AND (
                            JSON_EXTRACT(e.meta_json, '$.close_reason') IS NULL
                            OR JSON_UNQUOTE(JSON_EXTRACT(e.meta_json, '$.close_reason')) = 'completed'
                            OR e.summary LIKE '%→ Concluído%'
                          )
                    ), t.updated_at)
                ) AS diff_hours
                FROM tickets t
                WHERE t.status = 'Concluído'
                   OR (t.status_code = 'closed' AND (t.close_reason IS NULL OR t.close_reason = 'completed'))
            ) x
            SQL;
        $value = $this->db->query($sql)->fetchColumn();
        if ($value === false || $value === null) {
            return null;
        }
        return round((float) $value, 1);
    }

    /**
     * @return array<string, int>
     */
    public function countByStatus(): array
    {
        $rows = $this->db->query(
            "SELECT status, COUNT(*) AS total FROM tickets
             WHERE status_code IS NULL OR status_code <> 'unverified'
             GROUP BY status"
        )->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['status']] = (int) $row['total'];
        }
        return $out;
    }

    /**
     * @return list<array{organization_id: int, name: string, total: int}>
     */
    public function countByOrganization(string $column): array
    {
        if (!in_array($column, ['distributor_organization_id', 'end_customer_organization_id'], true)) {
            return [];
        }
        $stmt = $this->db->query(
            "SELECT o.id AS organization_id, o.name, COUNT(t.id) AS total
             FROM tickets t
             INNER JOIN organizations o ON o.id = t.{$column}
             WHERE t.status_code IS NULL OR t.status_code <> 'unverified'
             GROUP BY o.id, o.name
             ORDER BY total DESC, o.name ASC
             LIMIT 20"
        );
        $rows = $stmt->fetchAll();
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'organization_id' => (int) $row['organization_id'],
                'name' => (string) $row['name'],
                'total' => (int) $row['total'],
            ];
        }
        return $out;
    }

    /**
     * @return array<string, string>
     */
    public function criteriaText(int $staleDays = 7): array
    {
        return [
            'stale' => 'admin.metric_criteria.stale',
            'first_response' => 'admin.metric_criteria.first_response',
            'completion' => 'admin.metric_criteria.completion',
            'by_org' => 'admin.metric_criteria.by_org',
            'rma_queue' => 'admin.metric_criteria.rma_queue',
        ];
    }

    private function scalar(string $sql): int
    {
        return (int) $this->db->query($sql)->fetchColumn();
    }
}
