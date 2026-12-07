<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Services;

use App\Core\AuditLog;
use App\Helpers\Visibility;
use App\Modules\Participants\Services\ParticipantsService;
use App\Modules\Tickets\Repositories\Ticket;
use App\Modules\Tickets\Repositories\TicketEvent;
use PDO;
use Throwable;

/**
 * Moves messages, attachments and participants onto the principal ticket.
 * The source stays closed and consultable. Nothing is deleted.
 */
final class TicketMerge
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array{id?: int, name?: string, email?: string, ip?: string} $actor
     * @return array{ok: true, target_id: int}|array{ok: false, error: string}
     */
    public function merge(int $sourceId, int $targetId, array $actor, string $locale = 'pt-BR'): array
    {
        if ($sourceId <= 0 || $targetId <= 0 || $sourceId === $targetId) {
            return ['ok' => false, 'error' => 'tickets.error.merge_same'];
        }

        $tickets = new Ticket($this->db);
        $participants = new ParticipantsService($this->db);
        $this->db->beginTransaction();
        try {
            $this->lockPair($sourceId, $targetId);
            $source = $tickets->findById($sourceId);
            $target = $tickets->findById($targetId);
            if ($source === null || $target === null) {
                $this->db->rollBack();

                return ['ok' => false, 'error' => 'tickets.error.merge_missing'];
            }
            if ($this->blocked($source) || $this->blocked($target)) {
                $this->db->rollBack();

                return ['ok' => false, 'error' => 'tickets.error.merge'];
            }

            $messageIds = $tickets->messageIds($sourceId);
            $attachmentIds = $tickets->attachmentIds($sourceId);
            $participantIds = $participants->idsOnTicket($sourceId);
            $contacts = $this->contacts($source, $participants->list($sourceId));
            $previousCode = TicketStatus::codeOf($source);
            $previousReason = TicketStatus::reasonOf($source);

            $tickets->relocateMessages($sourceId, $targetId);
            $tickets->relocateAttachments($sourceId, $targetId);
            $participants->relocateToTicket($participantIds, $targetId, $sourceId);

            (new TicketStatusMachine($this->db))->transition(
                $source,
                TicketStatus::CLOSED,
                TicketStatus::MERGED,
                'agent',
                (string) ($actor['name'] ?? '')
            );
            $tickets->markMergedInto($sourceId, $targetId);
            $tickets->markClosed(
                $sourceId,
                (int) ($actor['id'] ?? 0),
                (string) ($actor['name'] ?? '')
            );

            $events = new TicketEvent($this->db);
            $sourceProtocol = (string) $source['protocol'];
            $targetProtocol = (string) $target['protocol'];
            $events->record(
                $sourceId,
                'merged_away',
                'merged_away',
                'agent',
                (string) ($actor['name'] ?? ''),
                Visibility::EVERYONE,
                [
                    'key' => 'tickets.event.merged_away',
                    'source' => $sourceProtocol,
                    'target' => $targetProtocol,
                    'target_id' => $targetId,
                    'previous_code' => $previousCode,
                    'previous_reason' => $previousReason,
                    'message_ids' => $messageIds,
                    'attachment_ids' => $attachmentIds,
                    'participant_ids' => $participantIds,
                ]
            );
            $events->record(
                $targetId,
                'merged_into',
                'merged_into',
                'agent',
                (string) ($actor['name'] ?? ''),
                Visibility::EVERYONE,
                [
                    'key' => 'tickets.event.merged_into',
                    'source' => $sourceProtocol,
                    'target' => $targetProtocol,
                    'source_id' => $sourceId,
                ]
            );
            (new AuditLog($this->db))->record(
                'ticket.merged',
                'ticket',
                (string) $sourceId,
                $sourceProtocol . ' ' . $previousCode,
                'merged into ' . $targetProtocol,
                (int) ($actor['id'] ?? 0) ?: null,
                (string) ($actor['email'] ?? ''),
                (string) ($actor['ip'] ?? '')
            );
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            return ['ok' => false, 'error' => 'tickets.error.merge'];
        }

        $freshTarget = $tickets->findById($targetId) ?? $target;
        try {
            domain_event('ticket.merged', [
                'source' => $source,
                'target' => $freshTarget,
                'recipients' => $contacts,
                'locale' => $locale,
            ]);
        } catch (Throwable $e) {
            // The merge is already stored. Mail failure stays in the outbox.
        }

        return ['ok' => true, 'target_id' => $targetId];
    }

    /**
     * @param array{id?: int, name?: string, email?: string, ip?: string} $actor
     * @return array{ok: true, source_id: int}|array{ok: false, error: string}
     */
    public function undo(int $sourceId, array $actor): array
    {
        $tickets = new Ticket($this->db);
        $participants = new ParticipantsService($this->db);
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT id FROM tickets WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $sourceId]);
            if ($stmt->fetch() === false) {
                $this->db->rollBack();

                return ['ok' => false, 'error' => 'tickets.error.merge_missing'];
            }
            $source = $tickets->findById($sourceId);
            if ($source === null || (int) ($source['merged_into_ticket_id'] ?? 0) <= 0) {
                $this->db->rollBack();

                return ['ok' => false, 'error' => 'tickets.error.undo'];
            }
            $event = (new TicketEvent($this->db))->latestOfType($sourceId, 'merged_away');
            $meta = $this->meta($event);
            $targetId = (int) ($source['merged_into_ticket_id'] ?? 0);
            if ((int) ($meta['target_id'] ?? 0) > 0) {
                $targetId = (int) $meta['target_id'];
            }
            $messageIds = $this->idList($meta['message_ids'] ?? null);
            $attachmentIds = $this->idList($meta['attachment_ids'] ?? null);
            $participantIds = $this->idList($meta['participant_ids'] ?? null);
            if ($messageIds === [] && $attachmentIds === [] && $participantIds === []) {
                $messageIds = $tickets->idsFromOrigin('ticket_messages', $sourceId, $targetId);
                $attachmentIds = $tickets->idsFromOrigin('ticket_attachments', $sourceId, $targetId);
                $participantIds = $participants->idsFromOrigin($sourceId, $targetId);
            }
            foreach ($messageIds as $id) {
                $tickets->restoreMessage($id, $sourceId);
            }
            foreach ($attachmentIds as $id) {
                $tickets->restoreAttachment($id, $sourceId);
            }
            $participants->restoreToTicket($participantIds, $sourceId);

            $previousCode = (string) ($meta['previous_code'] ?? TicketStatus::OPEN);
            if (!in_array($previousCode, TicketStatus::CODES, true) || $previousCode === TicketStatus::UNVERIFIED) {
                $previousCode = TicketStatus::OPEN;
            }
            $previousReason = isset($meta['previous_reason']) && is_string($meta['previous_reason'])
                ? $meta['previous_reason']
                : null;
            if ($previousCode !== TicketStatus::CLOSED) {
                $previousReason = null;
            } elseif (!in_array((string) $previousReason, TicketStatus::CLOSE_REASONS, true)) {
                $previousReason = TicketStatus::COMPLETED;
            }
            $tickets->restoreClosure($sourceId, $previousCode, $previousReason);
            (new TicketEvent($this->db))->record(
                $sourceId,
                'merge_undone',
                'merge_undone',
                'agent',
                (string) ($actor['name'] ?? ''),
                Visibility::EVERYONE,
                [
                    'key' => 'tickets.event.merge_undone',
                    'source' => (string) ($source['protocol'] ?? ''),
                    'target' => (string) ($meta['target'] ?? ''),
                ]
            );
            (new TicketEvent($this->db))->record(
                $targetId,
                'merge_undone',
                'merge_undone',
                'agent',
                (string) ($actor['name'] ?? ''),
                Visibility::EVERYONE,
                [
                    'key' => 'tickets.event.merge_undone',
                    'source' => (string) ($source['protocol'] ?? ''),
                    'target' => (string) ($meta['target'] ?? ''),
                ]
            );
            (new AuditLog($this->db))->record(
                'ticket.merge_undone',
                'ticket',
                (string) $sourceId,
                'merged into ' . $targetId,
                $previousCode,
                (int) ($actor['id'] ?? 0) ?: null,
                (string) ($actor['email'] ?? ''),
                (string) ($actor['ip'] ?? '')
            );
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            return ['ok' => false, 'error' => 'tickets.error.undo'];
        }

        return ['ok' => true, 'source_id' => $sourceId];
    }

    private function lockPair(int $left, int $right): void
    {
        $first = min($left, $right);
        $second = max($left, $right);
        $stmt = $this->db->prepare('SELECT id FROM tickets WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $first]);
        $stmt->execute(['id' => $second]);
    }

    /**
     * @param array<string, mixed> $ticket
     */
    private function blocked(array $ticket): bool
    {
        if (TicketStatus::codeOf($ticket) === TicketStatus::UNVERIFIED) {
            return true;
        }

        return (int) ($ticket['merged_into_ticket_id'] ?? 0) > 0;
    }

    /**
     * @param array<string, mixed> $ticket
     * @param list<array<string, mixed>> $rows
     * @return list<array{email: string, name: string}>
     */
    private function contacts(array $ticket, array $rows): array
    {
        $bucket = [];
        $add = static function (string $email, string $name) use (&$bucket): void {
            $email = strtolower(trim($email));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return;
            }
            if (!isset($bucket[$email])) {
                $bucket[$email] = [
                    'email' => $email,
                    'name' => trim($name) !== '' ? trim($name) : $email,
                ];
            }
        };
        foreach ($rows as $row) {
            $status = (string) ($row['status'] ?? 'active');
            if ($status === 'removed') {
                continue;
            }
            $email = (string) (($row['email'] ?? '') ?: ($row['contact_email'] ?? '') ?: ($row['user_email'] ?? ''));
            $name = (string) (($row['name'] ?? '') ?: ($row['contact_name'] ?? '') ?: ($row['user_name'] ?? ''));
            $add($email, $name);
        }
        $add((string) ($ticket['email'] ?? ''), (string) ($ticket['contact_person'] ?? ''));

        return array_values($bucket);
    }

    /**
     * @param array<string, mixed>|null $event
     * @return array<string, mixed>
     */
    private function meta(?array $event): array
    {
        if ($event === null) {
            return [];
        }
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
     * @return list<int>
     */
    private function idList(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $ids = [];
        foreach ($value as $id) {
            $id = (int) $id;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
