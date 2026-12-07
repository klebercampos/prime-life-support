<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Repositories;

use App\Core\ValueSet;
use App\Helpers\Visibility;
use App\Modules\Tickets\Services\EventText;
use PDO;

final class TicketEvent
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array<string, mixed>|null $meta
     */
    public function record(
        int $ticketId,
        string $eventType,
        string $summary,
        ?string $actorType = null,
        ?string $actorName = null,
        string $visibility = 'ALL_PARTICIPANTS',
        ?array $meta = null
    ): int {
        $visibility = Visibility::normalize($visibility);
        ValueSet::assert('visibility', $visibility);
        $parsed = (new EventText())->parse($summary);
        if ($parsed['key'] !== null) {
            $meta ??= [];
            $meta['key'] = $parsed['key'];
            foreach ($parsed['params'] as $name => $value) {
                if (!array_key_exists($name, $meta)) {
                    $meta[$name] = $value;
                }
            }
            $summary = $eventType !== '' ? $eventType : 'event';
        }
        $stmt = $this->db->prepare(
            'INSERT INTO ticket_events
            (ticket_id, event_type, summary, actor_type, actor_name, visibility, meta_json)
            VALUES
            (:ticket_id, :event_type, :summary, :actor_type, :actor_name, :visibility, :meta_json)'
        );
        $stmt->execute([
            'ticket_id' => $ticketId,
            'event_type' => $eventType,
            'summary' => $summary,
            'actor_type' => $actorType,
            'actor_name' => $actorName,
            'visibility' => $visibility,
            'meta_json' => $meta !== null ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * @param list<string>|null $allowedVisibilities
     * @return list<array<string, mixed>>
     */
    public function listByTicket(int $ticketId, ?array $allowedVisibilities = null): array
    {
        $sql = 'SELECT * FROM ticket_events WHERE ticket_id = :ticket_id';
        $params = ['ticket_id' => $ticketId];
        if ($allowedVisibilities !== null && $allowedVisibilities !== []) {
            $allowedVisibilities = Visibility::expandStored($allowedVisibilities);
            $placeholders = [];
            foreach (array_values($allowedVisibilities) as $i => $vis) {
                $key = 'v' . $i;
                $placeholders[] = ':' . $key;
                $params[$key] = $vis;
            }
            $sql .= ' AND visibility IN (' . implode(',', $placeholders) . ')';
        }
        $sql .= ' ORDER BY created_at ASC, id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function latestOfType(int $ticketId, string $eventType): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM ticket_events
             WHERE ticket_id = :ticket_id AND event_type = :event_type
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute(['ticket_id' => $ticketId, 'event_type' => $eventType]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }
}
