<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Helpers\Mailer;
use App\Helpers\TicketNotifier;
use App\Helpers\Visibility;
use App\Modules\Notifications\Services\NotificationTemplates;
use App\Modules\Tickets\Repositories\Ticket as TicketRepo;

/**
 * Notifications reacts to domain events. Tickets does not call this module.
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
     * @return array{ok: bool, id?: int, duplicate?: bool, processed?: bool, error?: string, skipped?: bool}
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
     * @return array{ok: bool, id?: int, skipped?: bool}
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
     * @return array{ok: bool, id?: int, skipped?: bool}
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
     * @return array{ok: bool, id?: int, skipped?: bool}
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
        if (Visibility::isInternal($visibility) || array_key_exists('notify', $payload) && $payload['notify'] === false) {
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
     * @return array{ok: bool, id?: int, skipped?: bool, mode?: string, path?: string, error?: string}
     */
    public function onParticipantInvited(array $payload): array
    {
        if (trim((string) ($payload['code'] ?? '')) !== '' || trim((string) ($payload['access_url'] ?? '')) !== '') {
            return $this->sendAccessMail(
                $payload,
                'access.mail.invite.subject',
                'access.mail.invite.intro',
                'access.mail.verify.link',
                'participant_invite',
                'access_invite'
            );
        }

        // Fallback invite without code/url still goes through the queue (homologation-aware).
        $ticket = is_array($payload['ticket'] ?? null) ? $payload['ticket'] : [];
        $locale = (string) ($payload['locale'] ?? 'pt-BR');
        $email = strtolower(trim((string) ($payload['email'] ?? '')));
        $accessUrl = trim((string) ($payload['access_url'] ?? ''));
        $protocol = (string) ($ticket['protocol'] ?? '');
        $subject = $locale === 'en-US'
            ? "Ticket access invite — {$protocol}"
            : "Convite de acesso ao chamado — {$protocol}";
        $html = $this->html(
            $locale === 'en-US' ? 'Ticket access invite' : 'Convite de acesso ao chamado',
            [
                $locale === 'en-US'
                    ? 'You were invited to follow a support ticket.'
                    : 'Você foi convidado(a) a acompanhar um chamado.',
                $accessUrl !== ''
                    ? '<a href="' . htmlspecialchars($accessUrl, ENT_QUOTES, 'UTF-8') . '">'
                        . htmlspecialchars($this->text('access.mail.verify.link', $locale), ENT_QUOTES, 'UTF-8')
                        . '</a>'
                    : '',
            ]
        );

        return $this->queueAccessMail(
            $email,
            $email,
            $subject,
            $html,
            (int) ($ticket['id'] ?? 0),
            'participant_invite',
            'access_invite',
            substr(hash('sha256', $email . '|' . $protocol . '|' . $accessUrl), 0, 16)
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
     * @param array<string, mixed> $payload
     * @return array{sent: int}
     */
    public function onRmaIssued(array $payload): array
    {
        return $this->notifyRma($payload, 'rma_issued', 'rma_issued', true);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{sent: int}
     */
    public function onRmaStatusChanged(array $payload): array
    {
        return $this->notifyRma($payload, 'rma_status_changed', 'rma_status_changed', false);
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{sent: int}
     */
    private function notifyRma(array $payload, string $eventType, string $templateKey, bool $issued): array
    {
        $ticketId = (int) ($payload['ticket_id'] ?? 0);
        $locale = (string) ($payload['locale'] ?? 'pt-BR');
        $ticket = is_array($payload['ticket'] ?? null)
            ? $payload['ticket']
            : (($ticketId > 0) ? ((new TicketRepo(db()))->findById($ticketId) ?? []) : []);
        $rma = [
            'rma_number' => (string) ($payload['rma_number'] ?? ''),
            'status' => (string) (($payload['fields']['status'] ?? null) ?? ($payload['status'] ?? '')),
        ];

        $config = app_config();
        $mailer = new Mailer(
            $config['mail'] ?? [],
            (string) ($config['app']['root_path'] ?? dirname(__DIR__, 4)),
            $config['company'] ?? []
        );
        $templates = new NotificationTemplates($mailer, $config['company'] ?? [], (string) ($config['app']['url'] ?? ''));
        $tpl = $issued
            ? $templates->rmaIssued($ticket, $rma, $locale)
            : $templates->rmaStatusChanged($ticket, $rma, $locale);

        $notifier = $this->notifier();
        $recipients = $notifier->service()->isEnabled()
            ? (new \App\Modules\Notifications\Services\NotificationRecipients(db()))
                ->forVisibility($ticket, Visibility::EVERYONE)
            : [];

        // RMA goes to active external participants only (not internal staff by default for issued).
        $external = array_values(array_filter(
            $recipients,
            static fn (array $r): bool => ($r['audience'] ?? '') !== 'internal'
        ));
        if ($external === []) {
            $external = [[
                'email' => (string) ($ticket['email'] ?? ''),
                'name' => (string) ($ticket['contact_person'] ?? ''),
                'audience' => 'end_customer',
            ]];
        }

        $count = 0;
        $fingerprint = $eventType . '|' . ($rma['rma_number'] ?? '') . '|' . ($rma['status'] ?? '') . '|' . time();
        foreach ($external as $r) {
            $res = $notifier->service()->enqueue([
                'ticket_id' => $ticketId > 0 ? $ticketId : null,
                'event_type' => $eventType,
                'template_key' => $templateKey,
                'recipient_email' => (string) ($r['email'] ?? ''),
                'recipient_name' => (string) ($r['name'] ?? ''),
                'subject' => $tpl['subject'],
                'body_html' => $tpl['body_html'],
                'body_text' => $tpl['body_text'],
                'visibility' => Visibility::EVERYONE,
                'skip_reason' => 'ignored: no email',
                'dedupe_key' => $notifier->service()->buildDedupeKey(
                    $eventType,
                    $templateKey,
                    $ticketId,
                    (string) ($r['email'] ?? 'none'),
                    $fingerprint
                ),
                'meta' => [
                    'rma_number' => $rma['rma_number'],
                    'content_fingerprint' => $fingerprint,
                ],
            ]);
            if (!empty($res['ok']) && empty($res['duplicate']) && empty($res['skipped'])) {
                $count++;
            }
        }

        return ['sent' => $count];
    }

    private function notifier(): TicketNotifier
    {
        return new TicketNotifier(db(), app_config());
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, id?: int, skipped?: bool}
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
     * @return array{ok: bool, id?: int, duplicate?: bool, processed?: bool, error?: string, skipped?: bool}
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
        $notifier = $this->notifier();
        return $notifier->service()->enqueue([
            'ticket_id' => $ticketId,
            'event_type' => $eventType,
            'template_key' => $templateKey,
            'recipient_email' => $email,
            'recipient_name' => $name,
            'subject' => $subject,
            'body_html' => $html,
            'body_text' => trim(html_entity_decode(strip_tags(str_replace(['<br>', '</p>'], "\n", $html)))),
            'visibility' => Visibility::EVERYONE,
            'priority' => true,
            'skip_reason' => 'ignored: no email',
            'dedupe_key' => $notifier->service()->buildDedupeKey(
                $eventType,
                $templateKey,
                (int) $ticketId,
                $email !== '' ? $email : 'none',
                $fingerprint
            ),
            'meta' => ['kind' => $templateKey, 'content_fingerprint' => $fingerprint],
        ]);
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
