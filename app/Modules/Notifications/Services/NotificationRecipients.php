<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Helpers\Visibility;
use App\Models\AccessToken;
use App\Models\OrganizationUser;
use App\Models\TicketParticipant;
use App\Models\User;
use PDO;

/**
 * Resolves notification recipients from ticket participants + visibility rules.
 */
final class NotificationRecipients
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array<string, mixed> $ticket
     * @return list<array{email: string, name: string, audience: string}>
     */
    public function forVisibility(
        array $ticket,
        string $visibility,
        ?string $excludeEmail = null
    ): array {
        $exclude = $excludeEmail !== null ? strtolower(trim($excludeEmail)) : '';
        $bucket = [];

        $add = static function (string $email, string $name, string $audience) use (&$bucket, $exclude): void {
            $email = strtolower(trim($email));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return;
            }
            if ($exclude !== '' && $email === $exclude) {
                return;
            }
            if (!isset($bucket[$email])) {
                $bucket[$email] = [
                    'email' => $email,
                    'name' => $name,
                    'audience' => $audience,
                ];
            }
        };

        $visibility = Visibility::normalize($visibility);
        if ($visibility === Visibility::INTERNAL) {
            foreach ((new User($this->db))->listStaff(true) as $staff) {
                $add((string) ($staff['email'] ?? ''), (string) ($staff['name'] ?? ''), 'internal');
            }
            return array_values($bucket);
        }

        // Operational copy to internals (assigned preferred; else all staff)
        $assignedId = !empty($ticket['assigned_to_user_id']) ? (int) $ticket['assigned_to_user_id'] : 0;
        if ($assignedId > 0) {
            $assignee = (new User($this->db))->findById($assignedId);
            if ($assignee !== null && !empty($assignee['is_active'])) {
                $add((string) ($assignee['email'] ?? ''), (string) ($assignee['name'] ?? ''), 'internal');
            }
        } else {
            foreach ((new User($this->db))->listStaff(true) as $staff) {
                $add((string) ($staff['email'] ?? ''), (string) ($staff['name'] ?? ''), 'internal');
            }
        }

        $includeCustomer = in_array($visibility, [Visibility::ALL_PARTICIPANTS, Visibility::END_CUSTOMER], true);
        $includeDistributor = in_array($visibility, [Visibility::ALL_PARTICIPANTS, Visibility::DISTRIBUTOR], true);

        if ($includeCustomer) {
            $add(
                (string) ($ticket['email'] ?? ''),
                (string) ($ticket['contact_person'] ?? ''),
                'end_customer'
            );
        }

        $invites = (new AccessToken($this->db))->listByTicket(
            (int) ($ticket['id'] ?? 0),
            AccessToken::PURPOSE_INVITE
        );
        foreach ($invites as $invite) {
            if (!empty($invite['revoked_at'])) {
                continue;
            }
            $role = (string) ($invite['viewer_role'] ?? '');
            if ($includeCustomer && $role === 'end_customer') {
                $add((string) ($invite['email'] ?? ''), (string) ($invite['email'] ?? ''), 'end_customer');
            }
            if ($includeDistributor && $role === 'distributor') {
                $add((string) ($invite['email'] ?? ''), (string) ($invite['email'] ?? ''), 'distributor');
            }
        }

        $participants = (new TicketParticipant($this->db))->listByTicket((int) ($ticket['id'] ?? 0));
        foreach ($participants as $p) {
            if (empty($p['can_view'])) {
                continue;
            }
            $status = (string) ($p['status'] ?? 'active');
            if ($status !== '' && $status !== 'active') {
                continue;
            }
            $role = (string) ($p['participant_role'] ?? '');
            $email = (string) (($p['email'] ?? '') ?: ($p['contact_email'] ?? '') ?: ($p['user_email'] ?? ''));
            $name = (string) (($p['name'] ?? '') ?: ($p['contact_name'] ?? '') ?: ($p['user_name'] ?? ''));

            if ($includeCustomer && in_array($role, ['end_customer', 'requester'], true)) {
                $add($email, $name, 'end_customer');
            }
            if ($includeDistributor && $role === 'distributor') {
                $add($email, $name, 'distributor');
            }
        }

        if ($includeDistributor && !empty($ticket['distributor_organization_id'])) {
            $links = (new OrganizationUser($this->db))->listByOrganization(
                (int) $ticket['distributor_organization_id']
            );
            foreach ($links as $link) {
                $add(
                    (string) ($link['user_email'] ?? ''),
                    (string) ($link['user_name'] ?? ''),
                    'distributor'
                );
            }
        }

        return array_values($bucket);
    }
}
