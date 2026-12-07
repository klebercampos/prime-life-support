<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services;

use App\Core\Lang;
use App\Modules\Equipment\Repositories\EquipmentRepository;
use App\Modules\Rma\Services\RmaEquipmentQuery;
use App\Modules\Tickets\Services\TicketEquipmentQuery;
use App\Modules\Tickets\Services\TicketStatus;
use PDO;

/**
 * Staff history. Labels stay as translation keys until the view renders them.
 */
final class EquipmentHistory
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function present(int $id): ?array
    {
        $equipment = (new EquipmentRepository($this->db))->find($id);
        if ($equipment === null) {
            return null;
        }
        $tickets = (new TicketEquipmentQuery($this->db))->staffTimeline($id);
        $rmas = (new RmaEquipmentQuery($this->db))->staffTimeline($id);
        $items = [];
        foreach ($tickets as $ticket) {
            $code = $this->ticketCode($ticket);
            $items[] = [
                'at' => (string) ($ticket['created_at'] ?? ''),
                'kind' => 'ticket',
                'href' => '/?route=admin/ticket&id=' . (int) $ticket['id'],
                'protocol' => (string) $ticket['protocol'],
                'company_name' => (string) ($ticket['company_name'] ?? ''),
                'status_key' => 'tickets.status.' . $code,
                'action_key' => '',
                'number' => '',
            ];
        }
        foreach ($rmas as $rma) {
            $action = strtolower((string) ($rma['action_required'] ?? ''));
            $status = (string) ($rma['status'] ?? 'issued');
            $items[] = [
                'at' => (string) (($rma['created_at'] ?? '') !== '' ? $rma['created_at'] : $rma['date_issued']),
                'kind' => 'rma',
                'href' => '/?route=rma/print&id=' . (int) $rma['id'],
                'protocol' => (string) ($rma['protocol'] ?? ''),
                'company_name' => '',
                'status_key' => 'rma.status.' . $status,
                'action_key' => 'equipment.action.' . $action,
                'number' => (string) $rma['rma_number'],
            ];
        }
        usort($items, static function (array $a, array $b): int {
            return strcmp((string) $b['at'], (string) $a['at']);
        });

        return [
            'equipment' => $equipment,
            'items' => $items,
            'state_key' => $this->stateKey($rmas, $tickets),
        ];
    }

    /**
     * @param array<string, mixed> $item
     */
    public function lineLabel(array $item): string
    {
        if (($item['kind'] ?? '') === 'rma') {
            return __('equipment.timeline.rma', [
                'number' => (string) ($item['number'] ?? ''),
                'action' => __((string) ($item['action_key'] ?? '')),
                'status' => __((string) ($item['status_key'] ?? '')),
            ]);
        }

        return __('equipment.timeline.ticket', [
            'protocol' => (string) ($item['protocol'] ?? ''),
            'status' => __((string) ($item['status_key'] ?? '')),
            'company' => (string) ($item['company_name'] ?? ''),
        ]);
    }

    /**
     * @param list<array<string, mixed>> $rmas
     * @param list<array<string, mixed>> $tickets
     */
    private function stateKey(array $rmas, array $tickets): string
    {
        foreach ($rmas as $rma) {
            $status = (string) ($rma['status'] ?? '');
            if (!in_array($status, ['closed', 'cancelled'], true)) {
                $key = 'equipment.state.rma.' . $status;
                if ($this->has($key)) {
                    return $key;
                }
            }
        }
        $ticket = null;
        foreach ($tickets as $row) {
            if ($this->ticketCode($row) !== TicketStatus::CLOSED) {
                $ticket = $row;
                break;
            }
        }
        $ticket ??= $tickets[0] ?? null;
        if ($ticket === null) {
            return 'equipment.state.none';
        }
        $key = 'equipment.state.ticket.' . $this->ticketCode($ticket);

        return $this->has($key) ? $key : 'equipment.state.none';
    }

    /**
     * @param array<string, mixed> $ticket
     */
    private function ticketCode(array $ticket): string
    {
        $code = trim((string) ($ticket['status_code'] ?? ''));
        if ($code !== '') {
            return $code;
        }
        $parsed = TicketStatus::interpret((string) ($ticket['status'] ?? ''));

        return $parsed['code'];
    }

    private function has(string $key): bool
    {
        $kernel = function_exists('app') ? app() : null;
        if ($kernel !== null && isset($kernel->lang) && $kernel->lang instanceof Lang) {
            return $kernel->lang->has($key);
        }

        return false;
    }
}
