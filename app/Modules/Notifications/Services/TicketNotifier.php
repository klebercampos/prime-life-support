<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Helpers\Mailer;
use App\Helpers\Visibility;
use App\Models\User;
use PDO;

/**
 * Ticket-domain notification helpers (ETAPA 3+).
 * Never throws to callers — failures are queued/logged.
 */
final class TicketNotifier
{
    private NotificationService $notifications;
    private NotificationTemplates $templates;
    private NotificationRecipients $recipients;
    private User $users;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(
        private readonly PDO $db,
        private readonly array $config
    ) {
        $this->notifications = new NotificationService($db, $config);
        $mailer = new Mailer(
            $config['mail'] ?? [],
            (string) ($config['app']['root_path'] ?? dirname(__DIR__, 4)),
            $config['company'] ?? []
        );
        $this->templates = new NotificationTemplates(
            $mailer,
            $config['company'] ?? [],
            (string) ($config['app']['url'] ?? '')
        );
        $this->recipients = new NotificationRecipients($db);
        $this->users = new User($db);
    }

    public function service(): NotificationService
    {
        return $this->notifications;
    }

    /**
     * After ticket is committed: confirmation + invite + internal staff notice.
     *
     * @param array<string, mixed> $ticket
     * @return array{confirmation?: array<string,mixed>, invite?: array<string,mixed>, internal_count: int}
     */
    public function onTicketOpened(
        array $ticket,
        ?string $invitePlainToken,
        string $locale = 'pt-BR'
    ): array {
        $out = ['internal_count' => 0];
        $ticketId = (int) ($ticket['id'] ?? 0);
        $email = strtolower(trim((string) ($ticket['email'] ?? '')));

        try {
            $tpl = $this->templates->ticketOpenedConfirmation($ticket, $locale);
            $out['confirmation'] = $this->notifications->enqueue([
                'ticket_id' => $ticketId,
                'event_type' => 'ticket_opened',
                'template_key' => 'ticket_opened_confirmation',
                'recipient_email' => $email,
                'recipient_name' => (string) ($ticket['contact_person'] ?? ''),
                'subject' => $tpl['subject'],
                'body_html' => $tpl['body_html'],
                'body_text' => $tpl['body_text'],
                'visibility' => Visibility::ALL_PARTICIPANTS,
                'dedupe_key' => $this->notifications->buildDedupeKey(
                    'ticket_opened',
                    'ticket_opened_confirmation',
                    $ticketId,
                    $email
                ),
                'meta' => ['protocol' => $ticket['protocol'] ?? null],
            ]);
        } catch (\Throwable $e) {
            $out['confirmation'] = ['ok' => false, 'error' => $e->getMessage()];
        }

        if (is_string($invitePlainToken) && $invitePlainToken !== '' && $email !== '') {
            try {
                $baseUrl = rtrim((string) ($this->config['app']['url'] ?? ''), '/');
                $accessUrl = $baseUrl . '/?route=ticket/track&token=' . urlencode($invitePlainToken);
                $tpl = $this->templates->ticketInvite($ticket, $accessUrl, 'end_customer', $locale);
                $out['invite'] = $this->notifications->enqueue([
                    'ticket_id' => $ticketId,
                    'event_type' => 'invite_created',
                    'template_key' => 'ticket_invite',
                    'recipient_email' => $email,
                    'recipient_name' => (string) ($ticket['contact_person'] ?? ''),
                    'subject' => $tpl['subject'],
                    'body_html' => $tpl['body_html'],
                    'body_text' => $tpl['body_text'],
                    'visibility' => Visibility::END_CUSTOMER,
                    'dedupe_key' => $this->notifications->buildDedupeKey(
                        'invite_created',
                        'ticket_invite',
                        $ticketId,
                        $email,
                        substr(hash('sha256', $invitePlainToken), 0, 16)
                    ),
                ]);
            } catch (\Throwable $e) {
                $out['invite'] = ['ok' => false, 'error' => $e->getMessage()];
            }
        }

        $tplInternal = $this->templates->ticketOpenedInternal($ticket, $locale);
        foreach ($this->users->listStaff(true) as $staff) {
            $to = strtolower(trim((string) ($staff['email'] ?? '')));
            if ($to === '') {
                continue;
            }
            try {
                $res = $this->notifications->enqueue([
                    'ticket_id' => $ticketId,
                    'event_type' => 'ticket_opened',
                    'template_key' => 'ticket_opened_internal',
                    'recipient_email' => $to,
                    'recipient_name' => (string) ($staff['name'] ?? ''),
                    'subject' => $tplInternal['subject'],
                    'body_html' => $tplInternal['body_html'],
                    'body_text' => $tplInternal['body_text'],
                    'visibility' => Visibility::PRIVATE_INTERNAL,
                    'dedupe_key' => $this->notifications->buildDedupeKey(
                        'ticket_opened',
                        'ticket_opened_internal',
                        $ticketId,
                        $to
                    ),
                    'meta' => [
                        'staff_user_id' => (int) ($staff['id'] ?? 0),
                        'protocol' => $ticket['protocol'] ?? null,
                    ],
                ]);
                if (!empty($res['ok']) && empty($res['duplicate'])) {
                    $out['internal_count']++;
                }
            } catch (\Throwable $e) {
                // continue other staff
            }
        }

        return $out;
    }

    /**
     * Staff notice only. Used when the customer was already told by the verification e-mail.
     *
     * @param array<string, mixed> $ticket
     * @return array{internal_count: int}
     */
    public function onTicketAvailableToStaff(array $ticket, string $locale = 'pt-BR'): array
    {
        $out = ['internal_count' => 0];
        $ticketId = (int) ($ticket['id'] ?? 0);
        $tplInternal = $this->templates->ticketOpenedInternal($ticket, $locale);
        foreach ($this->users->listStaff(true) as $staff) {
            $to = strtolower(trim((string) ($staff['email'] ?? '')));
            if ($to === '') {
                continue;
            }
            try {
                $res = $this->notifications->enqueue([
                    'ticket_id' => $ticketId,
                    'event_type' => 'ticket_opened',
                    'template_key' => 'ticket_opened_internal',
                    'recipient_email' => $to,
                    'recipient_name' => (string) ($staff['name'] ?? ''),
                    'subject' => $tplInternal['subject'],
                    'body_html' => $tplInternal['body_html'],
                    'body_text' => $tplInternal['body_text'],
                    'visibility' => Visibility::PRIVATE_INTERNAL,
                    'dedupe_key' => $this->notifications->buildDedupeKey(
                        'ticket_opened',
                        'ticket_opened_internal',
                        $ticketId,
                        $to
                    ),
                    'meta' => [
                        'staff_user_id' => (int) ($staff['id'] ?? 0),
                        'protocol' => $ticket['protocol'] ?? null,
                    ],
                ]);
                if (!empty($res['ok']) && empty($res['duplicate'])) {
                    $out['internal_count']++;
                }
            } catch (\Throwable) {
            }
        }

        return $out;
    }

    /**
     * Notify assignee only (no external participants).
     *
     * @param array<string, mixed> $ticket
     * @param array<string, mixed> $assigneeUser
     */
    public function onTicketAssigned(
        array $ticket,
        array $assigneeUser,
        string $locale = 'pt-BR',
        bool $claimed = false
    ): array {
        $ticketId = (int) ($ticket['id'] ?? 0);
        $to = strtolower(trim((string) ($assigneeUser['email'] ?? '')));
        if ($to === '') {
            return ['ok' => false, 'error' => 'missing_assignee_email'];
        }

        $tpl = $this->templates->ticketAssigned($ticket, $assigneeUser, $locale, $claimed);
        $fingerprint = (string) ($ticket['assigned_at'] ?? date('c')) . '|' . ((int) ($assigneeUser['id'] ?? 0));

        return $this->notifications->enqueue([
            'ticket_id' => $ticketId,
            'event_type' => $claimed ? 'ticket_claimed' : 'ticket_assigned',
            'template_key' => 'ticket_assigned',
            'recipient_email' => $to,
            'recipient_name' => (string) ($assigneeUser['name'] ?? ''),
            'subject' => $tpl['subject'],
            'body_html' => $tpl['body_html'],
            'body_text' => $tpl['body_text'],
            'visibility' => Visibility::PRIVATE_INTERNAL,
            'dedupe_key' => $this->notifications->buildDedupeKey(
                $claimed ? 'ticket_claimed' : 'ticket_assigned',
                'ticket_assigned',
                $ticketId,
                $to,
                $fingerprint
            ),
            'meta' => [
                'assignee_user_id' => (int) ($assigneeUser['id'] ?? 0),
                'claimed' => $claimed,
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{sent: int, skipped_internal: bool}
     */
    public function onNewMessage(
        array $ticket,
        string $message,
        string $visibility,
        string $locale = 'pt-BR',
        ?string $actorEmail = null,
        ?int $messageId = null
    ): array {
        if (Visibility::isInternal($visibility)) {
            return ['sent' => 0, 'skipped_internal' => true];
        }

        $recipients = $this->recipients->forVisibility($ticket, $visibility, $actorEmail);
        $tpl = $this->templates->newMessage($ticket, $message, $locale);
        $count = $this->enqueueToMany(
            $ticket,
            $recipients,
            'message',
            'ticket_message',
            $tpl,
            $visibility,
            (string) ($messageId ?? hash('sha256', $message))
        );
        return ['sent' => $count, 'skipped_internal' => false];
    }

    /**
     * @param array<string, mixed> $ticket
     * @return array{sent: int}
     */
    public function onStatusChanged(
        array $ticket,
        string $from,
        string $to,
        string $locale = 'pt-BR',
        ?string $actorEmail = null
    ): array {
        $visibility = Visibility::ALL_PARTICIPANTS;
        $toCode = \App\Modules\Tickets\Services\TicketStatus::isKnown($to)
            ? \App\Modules\Tickets\Services\TicketStatus::interpret($to)['code']
            : $to;
        $reason = \App\Modules\Tickets\Services\TicketStatus::reasonOf($ticket)
            ?? (\App\Modules\Tickets\Services\TicketStatus::isKnown($to)
                ? \App\Modules\Tickets\Services\TicketStatus::interpret($to)['close_reason']
                : null);
        $terminal = in_array($toCode, ['waiting_customer', 'closed'], true)
            || in_array($to, ['Concluído', 'Cancelado', 'Aguardando Informações'], true);
        // Closure / info-request: keep assignee and actor among internal recipients.
        $exclude = $terminal ? null : $actorEmail;
        $recipients = $this->recipients->forVisibility($ticket, $visibility, $exclude);

        if ($toCode === 'waiting_customer' || $to === 'Aguardando Informações') {
            $tpl = $this->templates->informationRequested($ticket, $locale);
            $templateKey = 'ticket_info_requested';
            $eventType = 'info_requested';
        } elseif ($toCode === 'closed' && $reason === 'cancelled' || $to === 'Cancelado') {
            $tpl = $this->templates->ticketCancelled($ticket, $locale);
            $templateKey = 'ticket_cancelled';
            $eventType = 'ticket_cancelled';
        } elseif ($toCode === 'closed' || $to === 'Concluído') {
            $tpl = $this->templates->ticketClosed($ticket, $locale);
            $templateKey = 'ticket_closed';
            $eventType = 'ticket_closed';
        } else {
            $tpl = $this->templates->statusChanged($ticket, $from, $to, $locale);
            $templateKey = 'ticket_status_changed';
            $eventType = 'status_changed';
        }

        $count = $this->enqueueToMany(
            $ticket,
            $recipients,
            $eventType,
            $templateKey,
            $tpl,
            $visibility,
            $from . '=>' . $to . '|' . (string) ($ticket['updated_at'] ?? date('c'))
        );

        return ['sent' => $count];
    }

    /**
     * Tell participants of the source ticket which protocol they should follow.
     *
     * @param array<string, mixed> $source
     * @param array<string, mixed> $target
     * @param list<array{email: string, name: string}> $recipients
     * @return array{sent: int}
     */
    public function onMerged(array $source, array $target, array $recipients, string $locale = 'pt-BR'): array
    {
        $sourceProtocol = (string) ($source['protocol'] ?? '');
        $targetProtocol = (string) ($target['protocol'] ?? '');
        $tpl = $this->templates->mergedTicket($sourceProtocol, $targetProtocol, $locale);
        $normalized = [];
        foreach ($recipients as $recipient) {
            $email = strtolower(trim((string) ($recipient['email'] ?? '')));
            if ($email === '') {
                continue;
            }
            $normalized[] = [
                'email' => $email,
                'name' => (string) ($recipient['name'] ?? ''),
                'audience' => 'end_customer',
            ];
        }
        $count = $this->enqueueToMany(
            $target,
            $normalized,
            'ticket_merged',
            'ticket_merged',
            $tpl,
            Visibility::EVERYONE,
            $sourceProtocol . '=>' . $targetProtocol
        );

        return ['sent' => $count];
    }

    /**
     * External-visible attachment only.
     *
     * @param array<string, mixed> $ticket
     * @return array{sent: int, skipped: bool}
     */
    public function onAttachmentAdded(
        array $ticket,
        string $fileName,
        string $visibility,
        string $locale = 'pt-BR',
        ?string $actorEmail = null,
        ?int $attachmentId = null
    ): array {
        if (Visibility::isInternal($visibility)) {
            return ['sent' => 0, 'skipped' => true];
        }

        $recipients = $this->recipients->forVisibility($ticket, $visibility, $actorEmail);
        $tpl = $this->templates->attachmentAdded($ticket, $fileName, $locale);
        $count = $this->enqueueToMany(
            $ticket,
            $recipients,
            'attachment',
            'ticket_attachment',
            $tpl,
            $visibility,
            (string) ($attachmentId ?? $fileName)
        );

        return ['sent' => $count, 'skipped' => false];
    }

    /**
     * Notify previous assignee about transfer (internal only).
     *
     * @param array<string, mixed> $ticket
     * @param array<string, mixed> $previousAssignee
     * @param array<string, mixed> $newAssignee
     */
    public function onResponsibilityTransferred(
        array $ticket,
        array $previousAssignee,
        array $newAssignee,
        string $locale = 'pt-BR'
    ): array {
        $to = strtolower(trim((string) ($previousAssignee['email'] ?? '')));
        if ($to === '') {
            return ['ok' => false, 'error' => 'missing_previous_email'];
        }

        $tpl = $this->templates->responsibilityTransferred(
            $ticket,
            $previousAssignee,
            $newAssignee,
            $locale
        );
        $ticketId = (int) ($ticket['id'] ?? 0);
        $fingerprint = ((int) ($previousAssignee['id'] ?? 0)) . '=>' . ((int) ($newAssignee['id'] ?? 0))
            . '|' . (string) ($ticket['assigned_at'] ?? date('c'));

        return $this->notifications->enqueue([
            'ticket_id' => $ticketId,
            'event_type' => 'responsibility_transferred',
            'template_key' => 'ticket_transferred',
            'recipient_email' => $to,
            'recipient_name' => (string) ($previousAssignee['name'] ?? ''),
            'subject' => $tpl['subject'],
            'body_html' => $tpl['body_html'],
            'body_text' => $tpl['body_text'],
            'visibility' => Visibility::PRIVATE_INTERNAL,
            'dedupe_key' => $this->notifications->buildDedupeKey(
                'responsibility_transferred',
                'ticket_transferred',
                $ticketId,
                $to,
                $fingerprint
            ),
            'meta' => [
                'from_user_id' => (int) ($previousAssignee['id'] ?? 0),
                'to_user_id' => (int) ($newAssignee['id'] ?? 0),
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $ticket
     * @param list<array{email: string, name: string, audience: string}> $recipients
     * @param array{subject: string, body_html: string, body_text: string} $tpl
     */
    private function enqueueToMany(
        array $ticket,
        array $recipients,
        string $eventType,
        string $templateKey,
        array $tpl,
        string $visibility,
        string $fingerprint
    ): int {
        $ticketId = (int) ($ticket['id'] ?? 0);
        $count = 0;
        foreach ($recipients as $r) {
            // Hard rule: never send PRIVATE_INTERNAL content to external audiences
            if (Visibility::isInternal($visibility) && ($r['audience'] ?? '') !== 'internal') {
                continue;
            }

            $email = strtolower(trim((string) ($r['email'] ?? '')));
            $res = $this->notifications->enqueue([
                'ticket_id' => $ticketId,
                'event_type' => $eventType,
                'template_key' => $templateKey,
                'recipient_email' => $email,
                'recipient_name' => $r['name'] ?? '',
                'subject' => $tpl['subject'],
                'body_html' => $tpl['body_html'],
                'body_text' => $tpl['body_text'],
                'visibility' => $visibility,
                'skip_reason' => 'ignored: no email',
                'dedupe_key' => $this->notifications->buildDedupeKey(
                    $eventType,
                    $templateKey,
                    $ticketId,
                    $email !== '' ? $email : 'none',
                    $fingerprint
                ),
                'meta' => [
                    'audience' => $r['audience'] ?? '',
                    'content_fingerprint' => $fingerprint,
                ],
            ]);
            if (!empty($res['ok']) && empty($res['duplicate']) && empty($res['skipped'])) {
                $count++;
            }
        }
        return $count;
    }
}
