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
        $ticket = is_array($payload['ticket'] ?? null) ? $payload['ticket'] : [];
        $locale = (string) ($payload['locale'] ?? 'pt-BR');
        if (!empty($payload['staff_only'])) {
            return $this->notifier()->onTicketAvailableToStaff($ticket, $locale);
        }

        return $this->notifier()->onTicketOpened(
            $ticket,
            isset($payload['invite_token']) && is_string($payload['invite_token']) ? $payload['invite_token'] : null,
            $locale
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, id?: int, duplicate?: bool, processed?: bool, error?: string}
     */
    public function onVerificationRequested(array $payload): array
    {
        return $this->sendAccessMail(
            $payload,
            'access.mail.verify.subject',
            'access.mail.verify.intro',
            'access.mail.verify.link',
            'email_verification',
            'access_verify'
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, id?: int}
     */
    public function onTicketVerified(array $payload): array
    {
        $ticket = is_array($payload['ticket'] ?? null) ? $payload['ticket'] : [];
        $locale = (string) ($payload['locale'] ?? 'pt-BR');
        $protocol = (string) ($ticket['protocol'] ?? '');
        $email = strtolower(trim((string) ($payload['email'] ?? ($ticket['email'] ?? ''))));
        $subject = $this->text('access.mail.protocol.subject', $locale, ['protocol' => $protocol]);
        $intro = $this->text('access.mail.protocol.intro', $locale, ['protocol' => $protocol]);

        return $this->queueAccessMail(
            $email,
            (string) ($ticket['contact_person'] ?? ''),
            $subject,
            $this->html($this->text('access.verified', $locale), [$intro]),
            (int) ($ticket['id'] ?? 0),
            'ticket_verified',
            'access_protocol',
            substr(hash('sha256', $protocol . '|' . $email), 0, 16)
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, id?: int}
     */
    public function onParticipantVerified(array $payload): array
    {
        $ticket = is_array($payload['ticket'] ?? null) ? $payload['ticket'] : [];
        $locale = (string) ($payload['locale'] ?? 'pt-BR');
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $code = (string) ($ticket['status_code'] ?? '');
        $protocol = (string) ($ticket['protocol'] ?? '');
        $introKey = ($code !== '' && $code !== 'unverified')
            ? 'access.mail.participant_ready.protocol'
            : 'access.mail.participant_ready.intro';
        $intro = $this->text($introKey, $locale, ['protocol' => $protocol]);

        return $this->queueAccessMail(
            $email,
            $email,
            $this->text('access.mail.participant_ready.subject', $locale),
            $this->html($this->text('access.mail.participant_ready.subject', $locale), [$intro]),
            (int) ($ticket['id'] ?? 0),
            'participant_verified',
            'access_participant_ready',
            substr(hash('sha256', $email . '|' . (string) ($ticket['id'] ?? 0)), 0, 16)
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, id?: int}
     */
    public function onAccessLinkRequested(array $payload): array
    {
        $url = trim((string) ($payload['access_url'] ?? ''));
        if ($url === '') {
            return ['ok' => true];
        }
        $locale = (string) ($payload['locale'] ?? 'pt-BR');
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $link = '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
            . htmlspecialchars($this->text('access.mail.magic.link', $locale), ENT_QUOTES, 'UTF-8') . '</a>';

        return $this->queueAccessMail(
            $email,
            $email,
            $this->text('access.mail.magic.subject', $locale),
            $this->html($this->text('access.mail.magic.subject', $locale), [
                $this->text('access.mail.magic.intro', $locale),
                $link,
            ]),
            isset($payload['ticket_id']) ? (int) $payload['ticket_id'] : null,
            'access_link',
            'access_magic',
            substr(hash('sha256', $url), 0, 16)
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
        $visibility = (string) ($payload['visibility'] ?? '');
        if (\App\Helpers\Visibility::isInternal($visibility) || array_key_exists('notify', $payload) && $payload['notify'] === false) {
            return ['sent' => 0, 'skipped_internal' => true];
        }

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
        if (trim((string) ($payload['code'] ?? '')) !== '') {
            return $this->sendAccessMail(
                $payload,
                'access.mail.invite.subject',
                'access.mail.invite.intro',
                'access.mail.verify.link',
                'participant_invite',
                'access_invite'
            );
        }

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
     * @param array<string, mixed> $payload
     * @return array{sent: int}
     */
    public function onMerged(array $payload): array
    {
        $recipients = is_array($payload['recipients'] ?? null) ? $payload['recipients'] : [];
        $normalized = [];
        foreach ($recipients as $recipient) {
            if (!is_array($recipient)) {
                continue;
            }
            $normalized[] = [
                'email' => (string) ($recipient['email'] ?? ''),
                'name' => (string) ($recipient['name'] ?? ''),
            ];
        }

        return $this->notifier()->onMerged(
            is_array($payload['source'] ?? null) ? $payload['source'] : [],
            is_array($payload['target'] ?? null) ? $payload['target'] : [],
            $normalized,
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

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, id?: int}
     */
    private function sendAccessMail(
        array $payload,
        string $subjectKey,
        string $introKey,
        string $linkKey,
        string $eventType,
        string $templateKey
    ): array {
        $locale = (string) ($payload['locale'] ?? 'pt-BR');
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $url = trim((string) ($payload['access_url'] ?? ''));
        $code = trim((string) ($payload['code'] ?? ''));
        $lines = [$this->text($introKey, $locale)];
        if ($code !== '') {
            $lines[] = $this->text('access.mail.verify.code', $locale, ['code' => $code]);
        }
        if ($url !== '') {
            $lines[] = '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
                . htmlspecialchars($this->text($linkKey, $locale), ENT_QUOTES, 'UTF-8') . '</a>';
        }
        $ticket = is_array($payload['ticket'] ?? null) ? $payload['ticket'] : [];

        return $this->queueAccessMail(
            $email,
            (string) ($payload['name'] ?? ''),
            $this->text($subjectKey, $locale),
            $this->html($this->text($subjectKey, $locale), $lines),
            (int) ($ticket['id'] ?? ($payload['ticket_id'] ?? 0)),
            $eventType,
            $templateKey,
            substr(hash('sha256', $url . '|' . $code . '|' . $email), 0, 16)
        );
    }

    /**
     * @return array{ok: bool, id?: int, duplicate?: bool, processed?: bool, error?: string}
     */
    private function queueAccessMail(
        string $email,
        string $name,
        string $subject,
        string $html,
        ?int $ticketId,
        string $eventType,
        string $templateKey,
        string $fingerprint
    ): array {
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'invalid_recipient'];
        }
        $notifier = $this->notifier();
        $result = $notifier->service()->enqueue([
            'ticket_id' => $ticketId,
            'event_type' => $eventType,
            'template_key' => $templateKey,
            'recipient_email' => $email,
            'recipient_name' => $name,
            'subject' => $subject,
            'body_html' => $html,
            'body_text' => trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>'], "\n", $html)))),
            'visibility' => \App\Helpers\Visibility::EVERYONE,
            'dedupe_key' => $notifier->service()->buildDedupeKey(
                $eventType,
                $templateKey,
                (int) $ticketId,
                $email,
                $fingerprint
            ),
            'meta' => ['kind' => $templateKey],
        ]);
        if (empty($result['processed']) && !empty($result['id']) && empty($result['duplicate'])) {
            $notifier->service()->processOne((int) $result['id']);
        }

        return $result;
    }

    /**
     * @param array<string, scalar|null> $replace
     */
    private function text(string $key, string $locale, array $replace = []): string
    {
        $kernel = function_exists('app') ? app() : null;
        $text = $kernel instanceof \App\Core\Kernel ? $kernel->lang->get($key, $locale) : $key;
        foreach ($replace as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }

        return $text;
    }

    /**
     * @param list<string> $lines
     */
    private function html(string $title, array $lines): string
    {
        $config = app_config();
        $mailer = new Mailer(
            $config['mail'] ?? [],
            (string) ($config['app']['root_path'] ?? dirname(__DIR__, 4)),
            $config['company'] ?? []
        );

        return $mailer->buildHtml($title, $lines);
    }
}
