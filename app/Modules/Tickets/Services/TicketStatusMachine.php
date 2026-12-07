<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Services;

use App\Helpers\Visibility;
use App\Modules\Tickets\Repositories\TicketEvent;
use PDO;
use RuntimeException;

/**
 * Allowed ticket status transitions. Every successful change records an event
 * whose summary is the event code, with the from/to values in meta_json.
 */
final class TicketStatusMachine
{
    /**
     * unverified only becomes open. The team form may move among the other
     * statuses; the usual path is open → in_review → in_progress ⇄ waiting_customer → resolved → closed.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        TicketStatus::UNVERIFIED => [TicketStatus::OPEN],
        TicketStatus::OPEN => [
            TicketStatus::IN_REVIEW,
            TicketStatus::IN_PROGRESS,
            TicketStatus::WAITING_CUSTOMER,
            TicketStatus::RESOLVED,
            TicketStatus::CLOSED,
        ],
        TicketStatus::IN_REVIEW => [
            TicketStatus::OPEN,
            TicketStatus::IN_PROGRESS,
            TicketStatus::WAITING_CUSTOMER,
            TicketStatus::RESOLVED,
            TicketStatus::CLOSED,
        ],
        TicketStatus::IN_PROGRESS => [
            TicketStatus::OPEN,
            TicketStatus::IN_REVIEW,
            TicketStatus::WAITING_CUSTOMER,
            TicketStatus::RESOLVED,
            TicketStatus::CLOSED,
        ],
        TicketStatus::WAITING_CUSTOMER => [
            TicketStatus::OPEN,
            TicketStatus::IN_REVIEW,
            TicketStatus::IN_PROGRESS,
            TicketStatus::RESOLVED,
            TicketStatus::CLOSED,
        ],
        TicketStatus::RESOLVED => [
            TicketStatus::OPEN,
            TicketStatus::IN_REVIEW,
            TicketStatus::IN_PROGRESS,
            TicketStatus::WAITING_CUSTOMER,
            TicketStatus::CLOSED,
        ],
        TicketStatus::CLOSED => [
            TicketStatus::OPEN,
            TicketStatus::IN_REVIEW,
            TicketStatus::IN_PROGRESS,
            TicketStatus::WAITING_CUSTOMER,
            TicketStatus::RESOLVED,
        ],
    ];

    public function __construct(private readonly PDO $db)
    {
    }

    public function can(string $from, string $to): bool
    {
        $from = TicketStatus::interpret($from)['code'];
        $to = TicketStatus::interpret($to)['code'];
        if (!in_array($from, TicketStatus::CODES, true) || !in_array($to, TicketStatus::CODES, true)) {
            return false;
        }
        if ($from === $to) {
            return $to === TicketStatus::CLOSED;
        }

        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * @return list<string>
     */
    public function allowedTargets(string $from): array
    {
        $from = TicketStatus::interpret($from)['code'];

        return self::TRANSITIONS[$from] ?? [];
    }

    /**
     * @param array<string, mixed> $ticket
     */
    public function transition(
        array $ticket,
        string $to,
        ?string $closeReason = null,
        ?string $actorType = null,
        ?string $actorName = null,
        ?string $comment = null
    ): void {
        $from = TicketStatus::codeOf($ticket);
        $parsed = TicketStatus::interpret($to);
        $toCode = $parsed['code'];
        if (!in_array($toCode, TicketStatus::CODES, true)) {
            throw new RuntimeException('Invalid status');
        }

        if ($toCode === TicketStatus::CLOSED) {
            $closeReason = $closeReason ?: ($parsed['close_reason'] ?? TicketStatus::COMPLETED);
            if (!in_array($closeReason, TicketStatus::CLOSE_REASONS, true)) {
                throw new RuntimeException('Invalid close reason');
            }
        } else {
            $closeReason = null;
        }

        $same = $from === $toCode;
        if ($same && $toCode === TicketStatus::CLOSED && $closeReason === TicketStatus::reasonOf($ticket)) {
            return;
        }
        if ($same && $toCode !== TicketStatus::CLOSED) {
            return;
        }
        if (!$same && !$this->can($from, $toCode)) {
            throw new RuntimeException('Invalid status transition');
        }

        $legacy = TicketStatus::legacyFromCode($toCode, $closeReason);
        $stmt = $this->db->prepare(
            'UPDATE tickets
             SET status = :status,
                 status_code = :status_code,
                 close_reason = :close_reason,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        $stmt->execute([
            'status' => $legacy,
            'status_code' => $toCode,
            'close_reason' => $closeReason,
            'id' => (int) $ticket['id'],
        ]);

        (new TicketEvent($this->db))->record(
            (int) $ticket['id'],
            'status_changed',
            'status_changed',
            $actorType,
            $actorName,
            Visibility::ALL_PARTICIPANTS,
            [
                'key' => 'tickets.event.status_changed',
                'from' => $from,
                'to' => $toCode,
                'close_reason' => $closeReason,
                'comment' => $comment !== null ? trim($comment) : '',
            ]
        );
    }
}
