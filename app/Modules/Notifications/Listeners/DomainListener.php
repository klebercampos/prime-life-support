<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Helpers\Mailer;
use App\Helpers\TicketNotifier;

/**
 * Notifications reacts to domain events. Tickets does not call this module.
 * RMA events are observed without sending a new email: issuance does not email today.
 */
final class DomainListener
{
    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function onTicketCreated(array $payload): array
    {
        return $this->notifier()->onTicketOpened(
            is_array($payload['ticket'] ?? null) ? $payload['ticket'] : [],
            isset($payload['invite_token']) && is_string($payload['invite_token']) ? $payload['invite_token'] : null,
            (string) ($payload['locale'] ?? 'pt-BR')
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function onAssigned(array $payload): array
    {
        $ticket = is_array($payload['ticket'] ?? null) ? $payload['ticket'] : [];
        $assignee = is_array($payload['assignee'] ?? null) ? $payload['assignee'] : [];
        $locale = (string) ($payload['locale'] ?? 'pt-BR');
        $notifier = $this->notifier();
        $out = $notifier->onTicketAssigned($ticket, $assignee, $locale, !empty($payload['claimed']));
        $previous = $payload['previous'] ?? null;
        if (is_array($previous)) {
            $out['transferred'] = $notifier->onResponsibilityTransferred($ticket, $previous, $assignee, $locale);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function onStatusChanged(array $payload): array
    {
        return $this->notifier()->onStatusChanged(
            is_array($payload['ticket'] ?? null) ? $payload['ticket'] : [],
            (string) ($payload['from'] ?? ''),
            (string) ($payload['to'] ?? ''),
            (string) ($payload['locale'] ?? 'pt-BR'),
            isset($payload['actor_email']) ? (string) $payload['actor_email'] : null
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function onMessageCreated(array $payload): array
    {
        return $this->notifier()->onNewMessage(
            is_array($payload['ticket'] ?? null) ? $payload['ticket'] : [],
            (string) ($payload['message'] ?? ''),
            (string) ($payload['visibility'] ?? ''),
            (string) ($payload['locale'] ?? 'pt-BR'),
            isset($payload['actor_email']) ? (string) $payload['actor_email'] : null,
            isset($payload['message_id']) ? (int) $payload['message_id'] : null
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function onAttachmentAdded(array $payload): array
    {
        return $this->notifier()->onAttachmentAdded(
            is_array($payload['ticket'] ?? null) ? $payload['ticket'] : [],
            (string) ($payload['file_name'] ?? 'file'),
            (string) ($payload['visibility'] ?? ''),
            (string) ($payload['locale'] ?? 'pt-BR'),
            isset($payload['actor_email']) ? (string) $payload['actor_email'] : null,
            isset($payload['attachment_id']) ? (int) $payload['attachment_id'] : null
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, mode: string, path?: string, error?: string}
     */
    public function onParticipantInvited(array $payload): array
    {
        $config = app_config();
        $mailer = new Mailer(
            $config['mail'] ?? [],
            (string) ($config['app']['root_path'] ?? dirname(__DIR__, 4)),
            $config['company'] ?? []
        );

        return $mailer->sendTicketInvite(
            is_array($payload['ticket'] ?? null) ? $payload['ticket'] : [],
            (string) ($payload['email'] ?? ''),
            (string) ($payload['access_url'] ?? ''),
            (string) ($payload['viewer_role'] ?? 'end_customer'),
            (string) ($payload['locale'] ?? 'pt-BR')
        );
    }

    /**
     * Observed only. Issuing an RMA does not send mail in the current behavior.
     *
     * @param array<string, mixed> $payload
     */
    public function onRmaIssued(array $payload): void
    {
    }

    /**
     * Observed only. An RMA lifecycle change does not send mail in the current behavior.
     *
     * @param array<string, mixed> $payload
     */
    public function onRmaStatusChanged(array $payload): void
    {
    }

    private function notifier(): TicketNotifier
    {
        return new TicketNotifier(db(), app_config());
    }
}
