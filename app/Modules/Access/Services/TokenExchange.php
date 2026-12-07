<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Repositories\LoginTokenRepository;
use App\Modules\Participants\Services\ParticipantsService;
use PDO;

/**
 * Swaps a secret for a participant session.
 * Expired, reused and unknown tokens produce the same failure.
 * Legacy invites stay valid until they expire.
 */
final class TokenExchange
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array{ok: bool, message_key: string, ticket_id?: int}
     */
    public function redeem(string $plain): array
    {
        $plain = trim($plain);
        if ($plain === '' || strlen($plain) > 512) {
            return $this->failed();
        }

        try {
            $verified = (new VerificationService($this->db))->confirmToken($plain);
            if (!empty($verified['ok'])) {
                return [
                    'ok' => true,
                    'message_key' => 'access.verified',
                    'ticket_id' => (int) ($verified['ticket_id'] ?? 0),
                ];
            }

            $tokens = new LoginTokenRepository($this->db);
            $login = $tokens->consumeLogin($plain);
            if ($login !== null) {
                $email = strtolower(trim((string) ($login['email'] ?? '')));
                if ($email === '') {
                    return $this->failed();
                }
                (new ParticipantSession($this->db))->start($email);

                return [
                    'ok' => true,
                    'message_key' => 'access.entered',
                    'ticket_id' => (int) ($login['ticket_id'] ?? 0),
                ];
            }

            $invite = $tokens->findLiveInvite($plain);
            if ($invite !== null) {
                return $this->acceptInvite($invite);
            }
        } catch (\Throwable $e) {
            error_log('access exchange failed');
        }

        return $this->failed();
    }

    /**
     * @param array<string, mixed> $invite
     * @return array{ok: bool, message_key: string, ticket_id?: int}
     */
    private function acceptInvite(array $invite): array
    {
        $email = strtolower(trim((string) ($invite['email'] ?? '')));
        $ticketId = (int) ($invite['ticket_id'] ?? 0);
        if ($email === '' || $ticketId <= 0) {
            return $this->failed();
        }

        $participants = new ParticipantsService($this->db);
        $config = new AccessConfig();
        $role = (string) ($invite['viewer_role'] ?? '') === 'distributor' ? 'distributor' : 'end_customer';
        $existing = $participants->findByTicketEmail($ticketId, $email);
        if ($existing === null) {
            $participants->addEmail($ticketId, $email, $email, 'active', $role, $config->maxParticipants());
        } else {
            $participants->activate((int) $existing['id']);
        }

        if (empty($invite['used_at'])) {
            (new LoginTokenRepository($this->db))->markUsed((string) $invite['token_hash']);
        }

        (new ParticipantSession($this->db, $config))->start($email);

        return [
            'ok' => true,
            'message_key' => 'access.entered',
            'ticket_id' => $ticketId,
        ];
    }

    /**
     * @return array{ok: false, message_key: string}
     */
    private function failed(): array
    {
        return ['ok' => false, 'message_key' => 'access.error.link_invalid'];
    }
}
