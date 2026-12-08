<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Services;

use App\Core\RateLimiter;
use App\Core\Settings;
use App\Helpers\Mailer;
use App\Models\AppSetting;
use App\Models\NotificationOutbox;
use PDO;

/**
 * Queue-backed notification orchestrator.
 * Homologation: one outbox row per real recipient, delivered to the test list in a single send.
 */
final class NotificationService
{
    public const ACCESS_KINDS = [
        'access_verify',
        'access_invite',
        'access_magic',
        'access_protocol',
        'access_participant_ready',
        'email_verification',
        'participant_invite',
        'access_link',
    ];

    private NotificationOutbox $outbox;
    private Mailer $mailer;
    /** @var array<string, mixed> */
    private array $notificationConfig;

    /**
     * @param array<string, mixed> $config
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

    public function isHomologationMode(): bool
    {
        return !empty($this->notificationConfig['homologation_mode']);
    }

    /**
     * Mask e-mails for UI (qa***@domain.com).
     */
    public static function maskEmail(string $email): string
    {
        $email = strtolower(trim($email));
        if ($email === '' || !str_contains($email, '@')) {
            return '***';
        }
        [$local, $domain] = explode('@', $email, 2);
        $keep = min(2, max(1, (int) floor(strlen($local) / 2)));
        $visible = substr($local, 0, $keep);
        return $visible . str_repeat('*', max(3, strlen($local) - $keep)) . '@' . $domain;
    }

    /**
     * @return list<string>
     */
    public function maskedHomologationRecipients(): array
    {
        return array_map([self::class, 'maskEmail'], $this->homologationRecipients());
    }

    /**
     * @param array{
     *   ticket_id?: ?int,
     *   event_type: string,
     *   template_key: string,
     *   recipient_email?: ?string,
     *   recipient_name?: ?string,
     *   subject: string,
     *   body_html: string,
     *   body_text?: ?string,
     *   visibility?: ?string,
     *   dedupe_key?: ?string,
     *   meta?: array<string, mixed>|null,
     *   priority?: bool,
     *   skip_reason?: ?string
     * } $payload
     * @return array{ok: bool, id: int, duplicate: bool, processed?: bool, error?: string, skipped?: bool}
     */
    public function enqueue(array $payload): array
    {
        if (!$this->isEnabled()) {
            return ['ok' => false, 'id' => 0, 'duplicate' => false, 'error' => 'notifications_disabled'];
        }

        $email = strtolower(trim((string) ($payload['recipient_email'] ?? '')));
        $eventType = trim((string) ($payload['event_type'] ?? ''));
        $templateKey = trim((string) ($payload['template_key'] ?? ''));
        if ($eventType === '' || $templateKey === '') {
            return ['ok' => false, 'id' => 0, 'duplicate' => false, 'error' => 'missing_event_or_template'];
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $reason = trim((string) ($payload['skip_reason'] ?? 'ignored: no email'));
            return $this->enqueueSkipped($payload, $reason);
        }

        $priority = !empty($payload['priority']) || $this->isAccessTemplate($templateKey, $eventType);
        if ($priority && $this->isAccessRateLimited($email, $templateKey)) {
            return $this->enqueueSkipped(
                array_merge($payload, ['recipient_email' => $email]),
                'ignored: access rate limit'
            );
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

            // One outbox row per real recipient; deliver to the whole test list in a single send.
            return $this->enqueueSingle($payload, $email, $testList[0], true, $testList, $priority);
        }

        return $this->enqueueSingle($payload, $email, $email, false, [], $priority);
    }

    /**
     * @return array{ok: bool, id: int, error?: string}
     */
    public function manualResend(int $id): array
    {
        $row = $this->outbox->findById($id);
        if ($row === null) {
            return ['ok' => false, 'id' => 0, 'error' => 'not_found'];
        }

        $status = (string) ($row['status'] ?? '');
        if (in_array($status, [
            NotificationOutbox::STATUS_FAILED,
            NotificationOutbox::STATUS_CANCELLED,
            NotificationOutbox::STATUS_PENDING,
        ], true)) {
            if ($status !== NotificationOutbox::STATUS_PENDING && !$this->outbox->requeue($id)) {
                return ['ok' => false, 'id' => $id, 'error' => 'requeue_failed'];
            }
            if ($status === NotificationOutbox::STATUS_PENDING) {
                $this->outbox->resetAttempts($id);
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
     * @param list<int> $ids
     * @return array{ok: int, failed: int}
     */
    public function manualResendBatch(array $ids): array
    {
        $ok = 0;
        $failed = 0;
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id <= 0) {
                continue;
            }
            $result = $this->manualResend($id);
            if (!empty($result['ok'])) {
                $ok++;
            } else {
                $failed++;
            }
        }
        return ['ok' => $ok, 'failed' => $failed];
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
     * @param array{status?: ?string, event?: ?string, date_from?: ?string, date_to?: ?string, page?: int, per_page?: int} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function search(array $filters = []): array
    {
        return $this->outbox->search($filters);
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

    /**
     * @return array{pending: int, failed: int, sent: int, skipped: int}
     */
    public function counts(): array
    {
        return $this->outbox->counts();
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
     * Persist settings to Settings (canonical) and app_settings (legacy fallback).
     *
     * @param array{enabled: string, homologation_mode: string, homologation_recipients: string} $values
     */
    public function saveSettings(array $values, ?int $userId = null): void
    {
        $pairs = [
            'notifications.enabled' => (string) ($values['enabled'] ?? '1'),
            'notifications.homologation_mode' => (string) ($values['homologation_mode'] ?? '0'),
            'notifications.homologation_recipients' => (string) ($values['homologation_recipients'] ?? ''),
        ];

        try {
            foreach ($pairs as $key => $value) {
                Settings::set($key, $value);
            }
        } catch (\Throwable) {
            // settings table may be unavailable in early boot
        }

        try {
            (new AppSetting($this->db))->setMany($pairs, $userId);
        } catch (\Throwable) {
        }

        $this->notificationConfig = $this->mergeSettings($this->config['notifications'] ?? []);
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $testList
     * @return array{ok: bool, id: int, duplicate: bool, processed?: bool, error?: string, skipped?: bool}
     */
    private function enqueueSingle(
        array $payload,
        string $originalEmail,
        string $effectiveEmail,
        bool $homologation,
        array $testList,
        bool $priority = false
    ): array {
        $eventType = trim((string) ($payload['event_type'] ?? ''));
        $templateKey = trim((string) ($payload['template_key'] ?? ''));
        $subject = (string) ($payload['subject'] ?? '');
        $bodyHtml = (string) ($payload['body_html'] ?? '');
        $bodyText = $payload['body_text'] ?? null;
        $meta = is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
        $isAccess = $priority || $this->isAccessTemplate($templateKey, $eventType);

        if ($homologation) {
            if (!str_starts_with($subject, '[TESTE]') && !str_starts_with($subject, '[TEST]')) {
                $subject = '[TESTE] ' . $subject;
            }
            $meta['homologation'] = true;
            $meta['original_recipient'] = $originalEmail;
            $meta['homologation_recipients'] = $testList;
            $banner = '<p style="margin:0 0 16px;padding:10px 12px;background:#fff7ed;border-left:4px solid #bd0997;color:#9a3412;font-size:13px;font-family:Arial,sans-serif;">'
                . '<strong>MODO HOMOLOGAÇÃO / TEST MODE</strong><br>'
                . 'Destinatário original / Original recipient: ' . htmlspecialchars($originalEmail, ENT_QUOTES, 'UTF-8')
                . '<br>Destinatários de teste / Test recipients: ' . htmlspecialchars(implode(', ', $testList), ENT_QUOTES, 'UTF-8')
                . '</p>';
            if (!str_contains($bodyHtml, 'MODO HOMOLOGAÇÃO')) {
                $bodyHtml = $banner . $bodyHtml;
            }
        }

        // Access e-mails: never store raw token/code in the outbox history.
        $storeHtml = $bodyHtml;
        $storeText = is_string($bodyText) ? $bodyText : null;
        $storeSubject = $subject;
        if ($isAccess) {
            $storeHtml = $this->redactAccessContent($bodyHtml);
            $storeText = $storeText !== null ? $this->redactAccessContent($storeText) : null;
            $storeSubject = $this->redactAccessContent($subject);
            $meta['access_mail'] = true;
            $meta['has_access_link'] = true;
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
            $dedupe = hash('sha256', $dedupe . '|homo');
        }

        $maxAttempts = (int) ($this->notificationConfig['max_attempts'] ?? 5);

        // Always record the original recipient in homologation (even when equal to effective).
        $originalColumn = $homologation ? $originalEmail : ($originalEmail !== $effectiveEmail ? $originalEmail : null);

        $result = $this->outbox->enqueue([
            'dedupe_key' => $dedupe,
            'ticket_id' => isset($payload['ticket_id']) ? (int) $payload['ticket_id'] : null,
            'event_type' => $eventType,
            'template_key' => $templateKey,
            'recipient_email' => $effectiveEmail,
            'recipient_name' => $payload['recipient_name'] ?? null,
            'original_recipient_email' => $originalColumn,
            'subject' => $storeSubject,
            'body_html' => $storeHtml,
            'body_text' => $storeText,
            'visibility' => $payload['visibility'] ?? null,
            'max_attempts' => $maxAttempts,
            'meta' => $meta,
        ]);

        $response = [
            'ok' => true,
            'id' => $result['id'],
            'duplicate' => $result['duplicate'],
        ];

        if ($result['duplicate'] || $result['id'] <= 0) {
            return $response;
        }

        // Priority access: deliver immediately with the real (non-redacted) body.
        if ($isAccess) {
            $deliverTo = $homologation ? $testList : [$effectiveEmail];
            $send = $this->mailer->send($deliverTo, $subject, $bodyHtml, (string) ($bodyText ?? ''));
            if (!empty($send['ok'])) {
                $this->outbox->markSent($result['id'], 1, (string) ($send['mode'] ?? 'immediate'));
                $response['processed'] = true;
            } else {
                $this->outbox->markFailed(
                    $result['id'],
                    1,
                    $maxAttempts,
                    (string) ($send['error'] ?? 'send_failed'),
                    (string) ($send['mode'] ?? null)
                );
                $response['processed'] = false;
                $response['error'] = (string) ($send['error'] ?? 'send_failed');
            }
            return $response;
        }

        if (!empty($this->notificationConfig['process_after_enqueue'])) {
            $stats = $this->processOne($result['id']);
            $response['processed'] = ($stats['sent'] ?? 0) > 0;
        }

        return $response;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array{ok: bool, id: int, duplicate: bool, skipped: bool, error?: string}
     */
    private function enqueueSkipped(array $payload, string $reason): array
    {
        $eventType = trim((string) ($payload['event_type'] ?? 'unknown'));
        $templateKey = trim((string) ($payload['template_key'] ?? 'unknown'));
        $email = strtolower(trim((string) ($payload['recipient_email'] ?? '')));
        $placeholder = $email !== '' ? $email : 'none@invalid.local';
        $dedupe = $this->buildDedupeKey(
            $eventType,
            $templateKey,
            (int) ($payload['ticket_id'] ?? 0),
            $placeholder,
            'skip|' . ($payload['meta']['content_fingerprint'] ?? microtime(true))
        );

        $result = $this->outbox->enqueueSkipped([
            'dedupe_key' => $dedupe,
            'ticket_id' => isset($payload['ticket_id']) ? (int) $payload['ticket_id'] : null,
            'event_type' => $eventType,
            'template_key' => $templateKey,
            'recipient_email' => $placeholder,
            'recipient_name' => $payload['recipient_name'] ?? null,
            'original_recipient_email' => $email !== '' ? $email : null,
            'subject' => (string) ($payload['subject'] ?? $reason),
            'body_html' => (string) ($payload['body_html'] ?? '<p>' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . '</p>'),
            'body_text' => $reason,
            'visibility' => $payload['visibility'] ?? null,
            'last_error' => $reason,
            'meta' => array_merge(
                is_array($payload['meta'] ?? null) ? $payload['meta'] : [],
                ['skipped' => true, 'skip_reason' => $reason]
            ),
        ]);

        return [
            'ok' => true,
            'id' => $result['id'],
            'duplicate' => $result['duplicate'],
            'skipped' => true,
            'error' => $reason,
        ];
    }

    /**
     * @param array<string, mixed> $base
     * @return array<string, mixed>
     */
    private function mergeSettings(array $base): array
    {
        $merged = $base;
        if (!empty($base['lock_config'])) {
            return $merged;
        }

        $keys = [
            'notifications.enabled',
            'notifications.homologation_mode',
            'notifications.homologation_recipients',
        ];
        $fromSettings = [];

        // Canonical: settings table
        try {
            foreach ($keys as $key) {
                $value = Settings::get($key, null);
                if ($value === null) {
                    continue;
                }
                $fromSettings[$key] = true;
                if ($key === 'notifications.enabled') {
                    $merged['enabled'] = in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
                } elseif ($key === 'notifications.homologation_mode') {
                    $merged['homologation_mode'] = in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
                } else {
                    $merged['homologation_recipients'] = $value;
                }
            }
        } catch (\Throwable) {
        }

        // Legacy fallback: app_settings (only for keys missing in settings)
        try {
            $settings = new AppSetting($this->db);
            $rows = $settings->getMany($keys);
            if (empty($fromSettings['notifications.enabled']) && array_key_exists('notifications.enabled', $rows)) {
                $merged['enabled'] = in_array(strtolower(trim($rows['notifications.enabled'])), ['1', 'true', 'yes', 'on'], true);
            }
            if (
                empty($fromSettings['notifications.homologation_mode'])
                && array_key_exists('notifications.homologation_mode', $rows)
            ) {
                $merged['homologation_mode'] = in_array(
                    strtolower(trim($rows['notifications.homologation_mode'])),
                    ['1', 'true', 'yes', 'on'],
                    true
                );
            }
            if (
                empty($fromSettings['notifications.homologation_recipients'])
                && array_key_exists('notifications.homologation_recipients', $rows)
            ) {
                $merged['homologation_recipients'] = $rows['notifications.homologation_recipients'];
            }
        } catch (\Throwable) {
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

        $meta = [];
        if (!empty($row['meta_json'])) {
            $decoded = json_decode((string) $row['meta_json'], true);
            if (is_array($decoded)) {
                $meta = $decoded;
            }
        }

        $to = (string) $row['recipient_email'];
        if (!empty($meta['homologation']) && !empty($meta['homologation_recipients']) && is_array($meta['homologation_recipients'])) {
            $to = array_values(array_filter(array_map('strval', $meta['homologation_recipients'])));
        }

        // Access rows already delivered at enqueue; body is redacted — skip re-send of secrets.
        if (!empty($meta['access_mail']) && ($row['status'] ?? '') === NotificationOutbox::STATUS_PROCESSING) {
            // Re-queued access mail: cannot reconstruct token; mark failed with clear reason.
            if (str_contains((string) ($row['body_html'] ?? ''), 'link de acesso')
                || str_contains((string) ($row['body_html'] ?? ''), 'access link')
            ) {
                $this->outbox->markFailed(
                    $id,
                    $attemptNo,
                    $maxAttempts,
                    'access mail body redacted; request a new access link',
                    'skipped_redacted'
                );
                return $attemptNo >= $maxAttempts ? 'failed' : 'deferred';
            }
        }

        $result = $this->mailer->send(
            $to,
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

    private function isAccessTemplate(string $templateKey, string $eventType): bool
    {
        if (in_array($templateKey, self::ACCESS_KINDS, true) || in_array($eventType, self::ACCESS_KINDS, true)) {
            return true;
        }
        return str_starts_with($templateKey, 'access_')
            || str_starts_with($eventType, 'access_')
            || in_array($eventType, ['email_verification', 'participant_invite', 'access_link'], true);
    }

    private function isAccessRateLimited(string $email, string $templateKey): bool
    {
        $max = (int) ($this->notificationConfig['access_rate_max'] ?? 5);
        $window = (int) ($this->notificationConfig['access_rate_window'] ?? 3600);
        try {
            $limiter = new RateLimiter($this->db);
            $hit = $limiter->hit('notif_access:' . $templateKey . ':' . $email, $max, $window);
            return !empty($hit['limited']);
        } catch (\Throwable) {
            return false;
        }
    }

    private function redactAccessContent(string $value): string
    {
        $value = function_exists('redact_secrets') ? redact_secrets($value) : $value;
        $value = preg_replace(
            '/https?:\/\/[^\s"\'<>]*[?&]token=[^\s"\'<>]+/i',
            '[link de acesso]',
            $value
        ) ?? $value;
        $value = preg_replace(
            '/\b\d{6}\b/',
            '[código]',
            $value
        ) ?? $value;
        $value = preg_replace(
            '/(<a\s+[^>]*href=["\'])[^"\']+(["\'][^>]*>)(.*?)(<\/a>)/is',
            '$1#$2[link de acesso]$4',
            $value
        ) ?? $value;
        return $value;
    }
}
