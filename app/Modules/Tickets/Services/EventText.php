<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Services;

use App\Core\Lang;

/**
 * Renders ticket history from an event code plus structured data.
 * Legacy sentences are parsed when possible; otherwise the stored text is shown.
 */
final class EventText
{
    public function __construct(private readonly ?Lang $lang = null)
    {
    }

    /**
     * @param array<string, mixed> $event
     */
    public function render(array $event, ?string $locale = null): string
    {
        $summary = trim((string) ($event['summary'] ?? ''));
        $type = trim((string) ($event['event_type'] ?? ''));
        $meta = $this->meta($event);
        $parsed = $this->parse($summary);
        $key = (string) ($meta['key'] ?? $parsed['key'] ?? '');
        if ($key === '' && $type !== '') {
            $candidate = 'tickets.event.' . $type;
            if ($this->lang !== null && $this->lang->has($candidate, $locale)) {
                $key = $candidate;
            }
        }

        $params = array_merge($parsed['params'], $this->stringParams($meta));
        if (!isset($params['reason_suffix'])) {
            $reason = trim((string) ($params['close_reason'] ?? ''));
            $params['reason_suffix'] = $reason !== '' ? ' (' . $this->reasonLabel($reason) . ')' : '';
        }
        if (!isset($params['comment_suffix'])) {
            $comment = trim(str_replace(['{', '}'], '', (string) ($params['comment'] ?? '')));
            $params['comment_suffix'] = $comment !== '' ? ' — ' . $comment : '';
        }
        if ($key !== '' && $this->lang !== null && $this->lang->has($key, $locale)) {
            return $this->fill($this->lang->get($key, $locale), $params);
        }
        if ($key !== '' && function_exists('__') && $this->lang === null) {
            $text = __($key, $params);
            if ($text !== $key) {
                return $text;
            }
        }

        return $summary !== '' ? $summary : $type;
    }

    /**
     * @return array{key: ?string, params: array<string, string>}
     */
    public function parse(string $summary): array
    {
        $summary = trim($summary);
        if ($summary === '') {
            return ['key' => null, 'params' => []];
        }

        $rules = [
            '/^Ticket opened via ([a-z_]+)/i' => ['tickets.event.opened', ['channel']],
            '/^RMA (.+) issued$/i' => ['tickets.event.rma_issued', ['rma_number']],
            '/^Attachment uploaded: (.+)$/i' => ['tickets.event.attachment', ['file_name']],
            '/^Access invite created for (.+)$/i' => ['tickets.event.invite_created', ['email']],
            '/^Invite created for (.+) \((.+)\)$/i' => ['tickets.event.invite_created_role', ['email', 'role']],
            '/^Status:\s*(.+?)\s*→\s*(.+)$/u' => ['tickets.event.status_changed', ['from', 'to']],
            '/^Assigned to (.+)$/i' => ['tickets.event.assigned', ['name']],
            '/^Claimed by (.+)$/i' => ['tickets.event.claimed', ['name']],
            '/^Assignee cleared$/i' => ['tickets.event.assignment_cleared', []],
            '/^Participant added: (.+)$/i' => ['tickets.event.participant_added', ['role']],
            '/^Participant removed #(\d+)$/i' => ['tickets.event.participant_removed', ['id']],
            '/^Invite revoked #(\d+)$/i' => ['tickets.event.invite_revoked', ['id']],
            '/^RMA (.+) revised to v(\d+)$/i' => ['tickets.event.rma_revised', ['rma_number', 'version']],
            '/^RMA (.+) updated \((.+)\)$/i' => ['tickets.event.rma_updated', ['rma_number', 'fields']],
            '/^Internal note by (.+)$/i' => ['tickets.event.internal_note', ['name']],
            '/^Reply by (.+)$/i' => ['tickets.event.reply', ['name']],
            '/^Participant message \((.+)\)$/i' => ['tickets.event.participant_message', ['viewer']],
            '/^Auto-claimed on first reply by (.+)$/i' => ['tickets.event.auto_claimed', ['name']],
            '/^Ticket opened \(legacy import\)/i' => ['tickets.event.opened_legacy', []],
        ];

        foreach ($rules as $pattern => [$key, $names]) {
            if (!preg_match($pattern, $summary, $matches)) {
                continue;
            }
            $params = [];
            foreach ($names as $index => $name) {
                $params[$name] = trim((string) ($matches[$index + 1] ?? ''));
            }
            if ($key === 'tickets.event.status_changed') {
                $params['from'] = $this->labelCode($params['from'] ?? '');
                $params['to'] = $this->labelCode($params['to'] ?? '');
            }
            if ($key === 'tickets.event.opened') {
                $params['channel'] = $this->channelLabel($params['channel'] ?? '');
            }
            if ($key === 'tickets.event.participant_added' || $key === 'tickets.event.invite_created_role') {
                if (isset($params['role'])) {
                    $params['role'] = $this->roleLabel($params['role']);
                }
            }

            return ['key' => $key, 'params' => $params];
        }

        return ['key' => null, 'params' => []];
    }

    /**
     * @param array<string, mixed> $event
     * @return array<string, mixed>
     */
    private function meta(array $event): array
    {
        $raw = $event['meta_json'] ?? null;
        if (is_array($raw)) {
            return $raw;
        }
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, mixed> $meta
     * @return array<string, string>
     */
    private function stringParams(array $meta): array
    {
        $out = [];
        foreach ($meta as $name => $value) {
            if (!is_string($name) || $name === 'key' || $name === 'legacy_summary') {
                continue;
            }
            if (is_scalar($value) || $value === null) {
                $text = trim((string) $value);
                if ($name === 'from' || $name === 'to') {
                    $text = $this->labelCode($text);
                } elseif ($name === 'channel' || $name === 'opened_by_channel') {
                    $text = $this->channelLabel($text);
                } elseif ($name === 'role' || $name === 'viewer_role') {
                    $text = $this->roleLabel($text);
                }
                $out[$name] = $text;
            }
        }
        if (isset($meta['rma_number']) && !isset($out['rma_number'])) {
            $out['rma_number'] = (string) $meta['rma_number'];
        }

        return $out;
    }

    /**
     * @param array<string, string> $params
     */
    private function fill(string $template, array $params): string
    {
        foreach ($params as $name => $value) {
            $template = str_replace('{' . $name . '}', $value, $template);
        }

        return $template;
    }

    private function labelCode(string $value): string
    {
        if (!TicketStatus::isKnown($value)) {
            return $value;
        }
        $code = TicketStatus::interpret($value)['code'];
        $key = 'tickets.status.' . $code;
        if ($this->lang !== null && $this->lang->has($key)) {
            return $this->lang->get($key);
        }
        if (function_exists('__')) {
            $text = __($key);
            if ($text !== $key) {
                return $text;
            }
        }

        return $value;
    }

    private function channelLabel(string $value): string
    {
        $key = 'client.channel.' . $value;
        if ($this->lang !== null && $this->lang->has($key)) {
            return $this->lang->get($key);
        }
        if (function_exists('__')) {
            $text = __($key);
            if ($text !== $key) {
                return $text;
            }
        }

        return $value;
    }

    private function reasonLabel(string $value): string
    {
        $key = 'tickets.close_reason.' . $value;
        if ($this->lang !== null && $this->lang->has($key)) {
            return $this->lang->get($key);
        }
        if (function_exists('__')) {
            $text = __($key);
            if ($text !== $key) {
                return $text;
            }
        }

        return $value;
    }

    private function roleLabel(string $value): string
    {
        foreach (['org.role.', 'client.channel.'] as $prefix) {
            $key = $prefix . $value;
            if ($this->lang !== null && $this->lang->has($key)) {
                return $this->lang->get($key);
            }
            if (function_exists('__')) {
                $text = __($key);
                if ($text !== $key) {
                    return $text;
                }
            }
        }

        return $value;
    }
}
