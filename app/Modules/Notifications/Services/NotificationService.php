<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Helpers\Mailer;
use App\Models\AppSetting;
use App\Models\NotificationOutbox;
use PDO;

/**
 * Queue-backed notification orchestrator.
 * Enqueue never throws for transport failures; processPending performs delivery.
 * DB app_settings override env defaults when present (ETAPA 5).
 */
final class NotificationService
{
    private NotificationOutbox $outbox;
    private Mailer $mailer;
    /** @var array<string, mixed> */
    private array $notificationConfig;

    /**
     * @param array<string, mixed> $config Full app config or subset with mail/notifications/app/company
     */
    public function __construct(
        private readonly PDO $db,
        private readonly array $config
    ) {
        $this->outbox = new NotificationOutbox($db);
        $this->mailer = new Mailer(
            $this->config['mail'] ?? [],
            (string) ($this->config['app']['root_path'] ?? dirname(__DIR__, 4)),
            $this->config['company'] ?? []
        );
        $this->notificationConfig = $this->mergeSettings($this->config['notifications'] ?? []);
    }

    /**
     * Effective notification settings (env + DB).
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return $this->notificationConfig;
    }

    public function isEnabled(): bool
    {
        return ($this->notificationConfig['enabled'] ?? true) !== false;
    }

    /**
     * @param array{
     *   ticket_id?: ?int,
     *   event_type: string,
     *   template_key: string,
     *   recipient_email: string,
     *   recipient_name?: ?string,
     *   subject: string,
     *   body_html: string,
     *   body_text?: ?string,
     *   visibility?: ?string,
     *   dedupe_key?: ?string,
     *   meta?: array<string, mixed>|null
     * } $payload
     * @return array{ok: bool, id: int, duplicate: bool, processed?: bool, error?: string, fanout?: int}
     */
    public function enqueue(array $payload): array
    {
        if (!$this->isEnabled()) {
            return ['ok' => false, 'id' => 0, 'duplicate' => false, 'error' => 'notifications_disabled'];
        }

        $email = strtolower(trim((string) ($payload['recipient_email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'id' => 0, 'duplicate' => false, 'error' => 'invalid_recipient'];
        }

        $eventType = trim((string) ($payload['event_type'] ?? ''));
        $templateKey = trim((string) ($payload['template_key'] ?? ''));
        if ($eventType === '' || $templateKey === '') {
            return ['ok' => false, 'id' => 0, 'duplicate' => false, 'error' => 'missing_event_or_template'];
        }

        if ($this->isHomologationMode()) {
            $testList = $this->homologationRecipients();
            if ($testList === []) {
                return [
                    'ok' => false,
                    'id' => 0,
                    'duplicate' => false,
                    'error' => 'homologation_mode_without_recipients',
                ];
            }

            $first = null;
            $fanout = 0;
            foreach ($testList as $effectiveEmail) {
                $one = $this->enqueueSingle($payload, $email, $effectiveEmail, true, $testList);
                if ($first === null) {
                    $first = $one;
                }
                if (!empty($one['ok']) && empty($one['duplicate'])) {
                    $fanout++;
                }
            }
            $first = $first ?? ['ok' => false, 'id' => 0, 'duplicate' => false, 'error' => 'homologation_fanout_failed'];
            $first['fanout'] = $fanout;
            return $first;
        }

        return $this->enqueueSingle($payload, $email, $email, false, []);
    }

    /**
     * Manual resend: failed → requeue; otherwise clone with new dedupe.
     *
     * @return array{ok: bool, id: int, error?: string}
     */
    public function manualResend(int $id): array
    {
        $row = $this->outbox->findById($id);
        if ($row === null) {
            return ['ok' => false, 'id' => 0, 'error' => 'not_found'];
        }

        $status = (string) ($row['status'] ?? '');
        if (in_array($status, [NotificationOutbox::STATUS_FAILED, NotificationOutbox::STATUS_CANCELLED], true)) {
            if (!$this->outbox->requeue($id)) {
                return ['ok' => false, 'id' => $id, 'error' => 'requeue_failed'];
            }
            $stats = $this->processOne($id);
            return ['ok' => ($stats['sent'] ?? 0) > 0 || ($stats['deferred'] ?? 0) > 0, 'id' => $id];
        }

        $meta = [];
        if (!empty($row['meta_json'])) {
            $decoded = json_decode((string) $row['meta_json'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }
        $meta['manual_resend_of'] = $id;
        $meta['content_fingerprint'] = 'resend-' . $id . '-' . time();

        $original = (string) (($row['original_recipient_email'] ?? '') ?: ($row['recipient_email'] ?? ''));
        $result = $this->enqueue([
            'ticket_id' => isset($row['ticket_id']) ? (int) $row['ticket_id'] : null,
            'event_type' => (string) ($row['event_type'] ?? 'manual_resend'),
            'template_key' => (string) ($row['template_key'] ?? 'manual_resend'),
            'recipient_email' => $original,
            'recipient_name' => $row['recipient_name'] ?? null,
            'subject' => (string) ($row['subject'] ?? ''),
            'body_html' => (string) ($row['body_html'] ?? ''),
            'body_text' => $row['body_text'] ?? null,
            'visibility' => $row['visibility'] ?? null,
            'meta' => $meta,
        ]);

        return [
            'ok' => !empty($result['ok']),
            'id' => (int) ($result['id'] ?? 0),
            'error' => $result['error'] ?? null,
        ];
    }

    /**
     * @return array{claimed: int, sent: int, failed: int, deferred: int}
     */
    public function processPending(?int $limit = null): array
    {
        $batch = $limit ?? (int) ($this->notificationConfig['batch_size'] ?? 25);
        $rows = $this->outbox->claimPending($batch);
        $stats = ['claimed' => count($rows), 'sent' => 0, 'failed' => 0, 'deferred' => 0];

        foreach ($rows as $row) {
            $outcome = $this->deliverRow($row);
            $stats[$outcome]++;
        }

        return $stats;
    }

    /**
     * @return array{claimed: int, sent: int, failed: int, deferred: int}
     */
    public function processOne(int $id): array
    {
        $row = $this->outbox->findById($id);
        $stats = ['claimed' => 0, 'sent' => 0, 'failed' => 0, 'deferred' => 0];
        if ($row === null) {
            return $stats;
        }
        if (($row['status'] ?? '') !== NotificationOutbox::STATUS_PENDING
            && ($row['status'] ?? '') !== NotificationOutbox::STATUS_PROCESSING) {
            return $stats;
        }

        if (($row['status'] ?? '') === NotificationOutbox::STATUS_PENDING) {
            $stmt = $this->db->prepare(
                "UPDATE notification_outbox SET status = 'processing' WHERE id = :id AND status = 'pending'"
            );
            $stmt->execute(['id' => $id]);
            if ($stmt->rowCount() === 0) {
                return $stats;
            }
            $row = $this->outbox->findById($id) ?? $row;
        }

        $stats['claimed'] = 1;
        $outcome = $this->deliverRow($row);
        $stats[$outcome]++;
        return $stats;
    }

    public function requeue(int $id): bool
    {
        return $this->outbox->requeue($id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function historyForTicket(int $ticketId, int $limit = 100): array
    {
        return $this->outbox->listByTicket($ticketId, $limit);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recent(?string $status = null, int $limit = 50): array
    {
        return $this->outbox->listRecent($limit, $status);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function attempts(int $outboxId): array
    {
        return $this->outbox->listAttempts($outboxId);
    }

    public function buildDedupeKey(
        string $eventType,
        string $templateKey,
        int $ticketId,
        string $recipientEmail,
        mixed $fingerprint = null
    ): string {
        $fp = $fingerprint !== null && $fingerprint !== ''
            ? (string) $fingerprint
            : 'default';
        $raw = strtolower($eventType . '|' . $templateKey . '|' . $ticketId . '|' . trim($recipientEmail) . '|' . $fp);
        return hash('sha256', $raw);
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $testList
     * @return array{ok: bool, id: int, duplicate: bool, processed?: bool, error?: string}
     */
    private function enqueueSingle(
        array $payload,
        string $originalEmail,
        string $effectiveEmail,
        bool $homologation,
        array $testList
    ): array {
        $eventType = trim((string) ($payload['event_type'] ?? ''));
        $templateKey = trim((string) ($payload['template_key'] ?? ''));
        $subject = (string) ($payload['subject'] ?? '');
        $bodyHtml = (string) ($payload['body_html'] ?? '');
        $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];

        if ($homologation) {
            if (!str_starts_with($subject, '[TESTE]') && !str_starts_with($subject, '[TEST]')) {
                $subject = '[TESTE] ' . $subject;
            }
            $meta['homologation'] = true;
            $meta['original_recipient'] = $originalEmail;
            $meta['homologation_recipients'] = $testList;
            $banner = '<p style="margin:0 0 16px;padding:10px 12px;background:#fff7ed;border-left:4px solid #bd0997;color:#9a3412;font-size:13px;font-family:Arial,sans-serif;">'
                . '<strong>MODO HOMOLOGAÇÃO / TEST MODE</strong><br>'
                . 'Destinatário original: ' . htmlspecialchars($originalEmail, ENT_QUOTES, 'UTF-8')
                . '<br>Destinatário efetivo: ' . htmlspecialchars($effectiveEmail, ENT_QUOTES, 'UTF-8')
                . '</p>';
            if (!str_contains($bodyHtml, 'MODO HOMOLOGAÇÃO')) {
                $bodyHtml = $banner . $bodyHtml;
            }
        }

        $dedupe = trim((string) ($payload['dedupe_key'] ?? ''));
        if ($dedupe === '') {
            $dedupe = $this->buildDedupeKey(
                $eventType,
                $templateKey,
                (int) ($payload['ticket_id'] ?? 0),
                $originalEmail,
                $meta['content_fingerprint'] ?? null
            );
        }
        if ($homologation) {
            // Unique per effective test inbox
            $dedupe = hash('sha256', $dedupe . '|homo|' . $effectiveEmail);
        }

        $maxAttempts = (int) ($this->notificationConfig['max_attempts'] ?? 5);

        $result = $this->outbox->enqueue([
            'dedupe_key' => $dedupe,
            'ticket_id' => isset($payload['ticket_id']) ? (int) $payload['ticket_id'] : null,
            'event_type' => $eventType,
            'template_key' => $templateKey,
            'recipient_email' => $effectiveEmail,
            'recipient_name' => $payload['recipient_name'] ?? null,
            'original_recipient_email' => $originalEmail !== $effectiveEmail ? $originalEmail : null,
            'subject' => $subject,
            'body_html' => $bodyHtml,
            'body_text' => $payload['body_text'] ?? null,
            'visibility' => $payload['visibility'] ?? null,
            'max_attempts' => $maxAttempts,
            'meta' => $meta,
        ]);

        $response = [
            'ok' => true,
            'id' => $result['id'],
            'duplicate' => $result['duplicate'],
        ];

        if (
            !$result['duplicate']
            && !empty($this->notificationConfig['process_after_enqueue'])
            && $result['id'] > 0
        ) {
            $stats = $this->processOne($result['id']);
            $response['processed'] = ($stats['sent'] ?? 0) > 0;
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $base
     * @return array<string, mixed>
     */
    private function mergeSettings(array $base): array
    {
        $merged = $base;
        // Tests may set lock_config=true to keep an explicit in-memory profile.
        if (!empty($base['lock_config'])) {
            return $merged;
        }
        try {
            $settings = new AppSetting($this->db);
            $rows = $settings->getMany([
                'notifications.enabled',
                'notifications.homologation_mode',
                'notifications.homologation_recipients',
            ]);
            if (array_key_exists('notifications.enabled', $rows)) {
                $merged['enabled'] = in_array(strtolower(trim($rows['notifications.enabled'])), ['1', 'true', 'yes', 'on'], true);
            }
            if (array_key_exists('notifications.homologation_mode', $rows)) {
                $merged['homologation_mode'] = in_array(
                    strtolower(trim($rows['notifications.homologation_mode'])),
                    ['1', 'true', 'yes', 'on'],
                    true
                );
            }
            if (array_key_exists('notifications.homologation_recipients', $rows)) {
                $merged['homologation_recipients'] = $rows['notifications.homologation_recipients'];
            }
        } catch (\Throwable $e) {
            // Table may not exist yet during early boot/migrate
        }

        return $merged;
    }

    /**
     * @param array<string, mixed> $row
     * @return 'sent'|'failed'|'deferred'
     */
    private function deliverRow(array $row): string
    {
        $id = (int) $row['id'];
        $attemptNo = (int) ($row['attempts'] ?? 0) + 1;
        $maxAttempts = (int) ($row['max_attempts'] ?? 5);

        $result = $this->mailer->send(
            (string) $row['recipient_email'],
            (string) $row['subject'],
            (string) $row['body_html'],
            (string) ($row['body_text'] ?? '')
        );

        if (!empty($result['ok'])) {
            $this->outbox->markSent($id, $attemptNo, (string) ($result['mode'] ?? 'unknown'));
            return 'sent';
        }

        $error = (string) ($result['error'] ?? 'send_failed');
        $this->outbox->markFailed($id, $attemptNo, $maxAttempts, $error, (string) ($result['mode'] ?? null));

        return $attemptNo >= $maxAttempts ? 'failed' : 'deferred';
    }

    private function isHomologationMode(): bool
    {
        return !empty($this->notificationConfig['homologation_mode']);
    }

    /**
     * @return list<string>
     */
    private function homologationRecipients(): array
    {
        $raw = (string) ($this->notificationConfig['homologation_recipients'] ?? '');
        $parts = preg_split('/[\s,;]+/', $raw) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $email = strtolower(trim($p));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $out[] = $email;
            }
        }
        return array_values(array_unique($out));
    }
}
