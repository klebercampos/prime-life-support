<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Models\AccessToken;
use App\Modules\Participants\Services\ParticipantsService;
use App\Modules\Tickets\Repositories\Ticket;
use PDO;

/**
 * A ticket opened by staff on behalf of a customer skips e-mail verification.
 * Participants stay pending until they open the invite.
 */
final class StaffOpening
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array<string, mixed> $ticket
     * @param list<string> $colleagues
     */
    public function complete(array $ticket, string $email, string $name, array $colleagues, string $locale): void
    {
        $ticketId = (int) ($ticket['id'] ?? 0);
        if ($ticketId <= 0) {
            return;
        }
        (new Ticket($this->db))->markVerified($ticketId);

        $email = strtolower(trim($email));
        $this->invite($ticketId, $ticket, $email, $name, 'requester', 'end_customer', $locale);
        foreach ($colleagues as $colleague) {
            $colleague = strtolower(trim($colleague));
            if ($colleague === '' || $colleague === $email || !filter_var($colleague, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $this->invite($ticketId, $ticket, $colleague, $colleague, 'observer', 'end_customer', $locale);
        }

    }

    /**
     * @param array<string, mixed> $ticket
     */
    private function invite(
        int $ticketId,
        array $ticket,
        string $email,
        string $name,
        string $role,
        string $viewerRole,
        string $locale
    ): void {
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }
        $config = new AccessConfig();
        $id = (new ParticipantsService($this->db))->addEmail(
            $ticketId,
            $email,
            $name,
            'pending',
            $role,
            $config->maxParticipants()
        );
        if ($id <= 0) {
            return;
        }

        $created = (new AccessToken($this->db))->create(
            AccessToken::PURPOSE_INVITE,
            $ticketId,
            null,
            $email,
            null,
            $config->inviteTtl(),
            $viewerRole
        );
        domain_event('participant.invited', [
            'ticket' => $ticket,
            'email' => $email,
            'name' => $name,
            'access_url' => AppLinks::enter($created['plain']),
            'viewer_role' => $viewerRole,
            'locale' => $locale,
        ]);
    }
}
