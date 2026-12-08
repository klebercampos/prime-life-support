<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Services;

use PDO;

/**
 * Read-only ticket queries needed by Organizations (open-ticket guards).
 */
final class TicketOrganizationQuery
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Open (non-closed, non-unverified) tickets linked to the organization
     * via requester / end customer / distributor columns or participants.
     */
    public function countOpenForOrganization(int $organizationId): int
    {
        if ($organizationId < 1) {
            return 0;
        }

        $stmt = $this->db->prepare(
            'SELECT COUNT(DISTINCT t.id)
             FROM tickets t
             LEFT JOIN ticket_participants tp ON tp.ticket_id = t.id AND tp.organization_id = :org_p
             WHERE (
                    t.requester_organization_id = :org1
                 OR t.end_customer_organization_id = :org2
                 OR t.distributor_organization_id = :org3
                 OR tp.organization_id = :org4
             )
             AND (
                    (t.status_code IS NOT NULL AND t.status_code NOT IN (\'closed\', \'unverified\'))
                 OR (t.status_code IS NULL AND t.status NOT IN (\'Concluído\', \'Cancelado\'))
             )'
        );
        $stmt->execute([
            'org_p' => $organizationId,
            'org1' => $organizationId,
            'org2' => $organizationId,
            'org3' => $organizationId,
            'org4' => $organizationId,
        ]);

        return (int) $stmt->fetchColumn();
    }
}
