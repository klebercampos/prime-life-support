<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Repositories\EmailVerificationRepository;
use App\Modules\Access\Repositories\LoginTokenRepository;
use App\Modules\Participants\Services\ParticipantsService;
use App\Modules\Tickets\Repositories\Ticket;
use App\Modules\Tickets\Services\TicketStatus;
use App\Modules\Tickets\Services\TicketStatusMachine;
use PDO;

/**
 * E-mail confirmation for a new ticket and for extra participants.
 * Failures share one result shape. The plain token and code leave only inside the domain event.
 */
final class VerificationService
{
    private EmailVerificationRepository $verifications;
    private LoginTokenRepository $tokens;
    private ParticipantsService $participants;
    private AccessConfig $config;
    private AccessLimits $limits;
    private ParticipantSession $session;

    public function __construct(private readonly PDO $db)
    {
        $this->verifications = new EmailVerificationRepository($db);
        $this->tokens = new LoginTokenRepository($db);
        $this->participants = new ParticipantsService($db);
        $this->config = new AccessConfig();
        $this->limits = new AccessLimits($db, $this->config);
        $this->session = new ParticipantSession($db, $this->config);
    }

    /**
     * @param list<string> $colleagues
     */
    public function begin(int $ticketId, string $email, string $name, array $colleagues, string $locale): void
    {
        $email = $this->normalize($email);
        if ($email === '') {
            return;
        }
        $participantId = $this->participants->addEmail(
            $ticketId,
            $email,
            $name,
            'pending',
            'requester',
            $this->config->maxParticipants()
        );
        if ($participantId > 0) {
            $this->issue($ticketId, $participantId, $email, $name, $locale, 'ticket.verification_requested');
            $this->limits->allowResend($email);
        }

        foreach ($colleagues as $colleague) {
            $colleague = $this->normalize($colleague);
            if ($colleague === '' || $colleague === $email || !filter_var($colleague, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $id = $this->participants->addEmail(
                $ticketId,
                $colleague,
                $colleague,
                'pending',
                'observer',
                $this->config->maxParticipants()
            );
            if ($id <= 0) {
                continue;
            }
            $this->issue($ticketId, $id, $colleague, $colleague, $locale, 'participant.invited');
            $this->limits->allowResend($colleague);
        }
    }

    /**
     * @return array{message_key: string}
     */
    public function resend(string $email, string $locale): array
    {
        $ack = ['message_key' => 'access.resend.ack'];
        $email = $this->normalize($email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $ack;
        }

        $participantId = $this->latestParticipantId($email);
        if ($participantId === null) {
            return $ack;
        }
        $participant = $this->participants->findById($participantId);
        if ($participant === null || (string) ($participant['status'] ?? '') === 'removed') {
            return $ack;
        }
        if (!$this->limits->allowResend($email)) {
            return $ack;
        }

        $ticketId = (int) $participant['ticket_id'];
        $this->verifications->invalidateOpen($participantId, $ticketId);
        $this->tokens->invalidateVerify($email, $ticketId);
        $event = (string) ($participant['participant_role'] ?? '') === 'requester'
            ? 'ticket.verification_requested'
            : 'participant.invited';
        $this->issue(
            $ticketId,
            $participantId,
            $email,
            (string) ($participant['name'] ?? $email),
            $locale,
            $event
        );

        return $ack;
    }

    /**
     * @return array{ok: bool, message_key: string, protocol?: string, ticket_id?: int}
     */
    public function confirmToken(string $plain): array
    {
        $plain = trim($plain);
        if ($plain === '') {
            return $this->failed();
        }
        $row = $this->verifications->findByTokenHash(TokenFactory::hash($plain));
        if (!$this->rowIsOpen($row)) {
            return $this->failed();
        }

        return $this->accept($row);
    }

    /**
     * @return array{ok: bool, message_key: string, protocol?: string, ticket_id?: int}
     */
    public function confirmCode(string $email, string $code): array
    {
        $email = $this->normalize($email);
        $code = trim($code);
        if ($email === '' || !preg_match('/^\d{6}$/', $code)) {
            return $this->failed();
        }

        $row = $this->verifications->latestOpen(
            $this->participants->participantIdsForEmail($email),
            (new Ticket($this->db))->idsByCustomerEmail($email),
            $this->config->verifyMaxAttempts()
        );
        if ($row === null) {
            return $this->failed();
        }
        $known = (string) ($row['code_hash'] ?? '');
        if ($known === '' || !hash_equals($known, hash('sha256', $code))) {
            $this->verifications->incrementAttempts((int) $row['id']);

            return $this->failed();
        }

        return $this->accept($row);
    }

    /**
     * @param array<string, mixed>|null $row
     */
    private function rowIsOpen(?array $row): bool
    {
        if ($row === null) {
            return false;
        }
        if (!empty($row['used_at'])) {
            return false;
        }
        $expires = strtotime((string) ($row['expires_at'] ?? ''));
        if ($expires === false || $expires <= time()) {
            return false;
        }
        if ((int) ($row['attempts'] ?? 0) >= $this->config->verifyMaxAttempts()) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{ok: bool, message_key: string, protocol?: string, ticket_id?: int}
     */
    private function accept(array $row): array
    {
        if (!$this->verifications->markUsed((int) $row['id'])) {
            return $this->failed();
        }
        $this->tokens->markUsed((string) $row['token_hash']);

        $participantId = (int) ($row['participant_id'] ?? 0);
        $ticketId = (int) ($row['ticket_id'] ?? 0);
        if ($participantId > 0) {
            $this->participants->activate($participantId);
        }
        $participant = $participantId > 0 ? $this->participants->findById($participantId) : null;
        $email = strtolower(trim((string) ($participant['email'] ?? '')));
        $role = (string) ($participant['participant_role'] ?? '');

        $tickets = new Ticket($this->db);
        $ticket = $ticketId > 0 ? $tickets->findById($ticketId) : null;
        $opened = false;
        if (is_array($ticket) && TicketStatus::codeOf($ticket) === TicketStatus::UNVERIFIED && $role === 'requester') {
            (new TicketStatusMachine($this->db))->transition(
                $ticket,
                TicketStatus::OPEN,
                null,
                'system',
                'system'
            );
            $tickets->markVerified($ticketId);
            $ticket = $tickets->findById($ticketId) ?? $ticket;
            $opened = true;
        }

        if ($email !== '') {
            $this->session->start($email);
        }

        $locale = $this->locale();
        if ($opened && is_array($ticket)) {
            domain_event('ticket.verified', [
                'ticket' => $ticket,
                'email' => $email,
                'locale' => $locale,
            ]);
            domain_event('ticket.created', [
                'ticket' => $ticket,
                'locale' => $locale,
                'staff_only' => true,
            ]);
        } elseif ($participantId > 0 && is_array($ticket)) {
            domain_event('participant.verified', [
                'ticket' => $ticket,
                'email' => $email,
                'locale' => $locale,
            ]);
        }

        $visible = is_array($ticket) && TicketStatus::codeOf($ticket) !== TicketStatus::UNVERIFIED;

        return [
            'ok' => true,
            'message_key' => 'access.verified',
            'protocol' => $visible ? (string) ($ticket['protocol'] ?? '') : '',
            'ticket_id' => $visible ? $ticketId : 0,
        ];
    }

    private function issue(
        int $ticketId,
        int $participantId,
        string $email,
        string $name,
        string $locale,
        string $event
    ): void {
        $token = TokenFactory::make();
        $code = TokenFactory::code();
        $expires = date('Y-m-d H:i:s', time() + $this->config->verifyTtl());
        $this->verifications->insert(
            $ticketId,
            $participantId,
            $token['hash'],
            hash('sha256', $code),
            $expires
        );
        $ip = function_exists('client_ip') ? client_ip() : null;
        $this->tokens->insert('verify', $email, $token['hash'], $ticketId, $this->config->verifyTtl(), $ip);

        $ticket = (new Ticket($this->db))->findById($ticketId) ?? ['id' => $ticketId];
        domain_event($event, [
            'ticket' => $ticket,
            'ticket_id' => $ticketId,
            'email' => $email,
            'name' => $name,
            'code' => $code,
            'access_url' => AppLinks::enter($token['plain']),
            'locale' => $locale,
        ]);
    }

    /**
     * @return array{ok: false, message_key: string}
     */
    private function failed(): array
    {
        return ['ok' => false, 'message_key' => 'access.error.confirm_failed'];
    }

    private function latestParticipantId(string $email): ?int
    {
        $ids = $this->participants->participantIdsForEmail($email);
        if ($ids === []) {
            return null;
        }

        return (int) $ids[0];
    }

    private function normalize(string $email): string
    {
        return strtolower(trim($email));
    }

    private function locale(): string
    {
        $cookie = (string) ($_COOKIE['pls_lang'] ?? '');

        return $cookie === 'en-US' ? 'en-US' : 'pt-BR';
    }
}
