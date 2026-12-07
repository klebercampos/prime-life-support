<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Services;

use App\Core\Settings;
use App\Modules\Tickets\Services\TicketStatus;
use Throwable;

/**
 * Query-string filters for the staff ticket list.
 * Empty values stay out of the URL. unverified is never a valid status.
 */
final class DashboardFilters
{
    public const QUEUES = ['unassigned', 'mine', 'stale', 'rma', 'new', 'duplicate'];

    public const IDLE = [3, 7, 14];

    public const SORTS = ['protocol', 'company', 'product', 'serial', 'status', 'urgency', 'assignee', 'updated'];

    public const URGENCIES = ['low', 'normal', 'high'];

    public static function staleDays(): int
    {
        try {
            $days = (int) Settings::get('dashboard.stale_days', '7');
        } catch (Throwable) {
            return 7;
        }
        if ($days < 1 || $days > 90) {
            return 7;
        }

        return $days;
    }

    /**
     * @param array<string, mixed> $get
     * @return array{
     *   q: string,
     *   status: string,
     *   assigned_to: string,
     *   distributor_id: int,
     *   customer_org_id: int,
     *   urgency: string,
     *   idle: int,
     *   queue: string,
     *   sort: string,
     *   dir: string,
     *   page: int,
     *   rpage: int
     * }
     */
    public static function fromQuery(array $get): array
    {
        $status = trim((string) ($get['status'] ?? 'all'));
        if ($status === TicketStatus::UNVERIFIED || ($status !== 'all' && !TicketStatus::isKnown($status))) {
            $status = 'all';
        }
        if ($status !== 'all') {
            $status = TicketStatus::interpret($status)['code'];
            if ($status === TicketStatus::UNVERIFIED) {
                $status = 'all';
            }
        }

        $queue = trim((string) ($get['queue'] ?? ''));
        if (!in_array($queue, self::QUEUES, true)) {
            $queue = '';
        }

        $sort = trim((string) ($get['sort'] ?? 'updated'));
        if (!in_array($sort, self::SORTS, true)) {
            $sort = 'updated';
        }
        $dir = strtolower(trim((string) ($get['dir'] ?? 'desc')));
        if ($dir !== 'asc' && $dir !== 'desc') {
            $dir = 'desc';
        }

        $urgency = trim((string) ($get['urgency'] ?? ''));
        if (!in_array($urgency, self::URGENCIES, true)) {
            $urgency = '';
        }

        $idle = (int) ($get['idle'] ?? 0);
        if (!in_array($idle, self::IDLE, true)) {
            $idle = 0;
        }

        $assigned = trim((string) ($get['assigned_to'] ?? 'all'));
        if ($assigned === '') {
            $assigned = 'all';
        }
        if (strlen($assigned) > 100) {
            $assigned = 'all';
        }

        $q = trim((string) ($get['q'] ?? ''));
        if (strlen($q) > 120) {
            $q = substr($q, 0, 120);
        }

        $page = (int) ($get['page'] ?? 1);
        if ($page < 1) {
            $page = 1;
        }
        if ($page > 100000) {
            $page = 100000;
        }
        $rpage = (int) ($get['rpage'] ?? 1);
        if ($rpage < 1) {
            $rpage = 1;
        }

        return [
            'q' => $q,
            'status' => $status,
            'assigned_to' => $assigned,
            'distributor_id' => max(0, (int) ($get['distributor_id'] ?? 0)),
            'customer_org_id' => max(0, (int) ($get['customer_org_id'] ?? 0)),
            'urgency' => $urgency,
            'idle' => $idle,
            'queue' => $queue,
            'sort' => $sort,
            'dir' => $dir,
            'page' => $page,
            'rpage' => $rpage,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @param array<string, mixed> $overrides
     */
    public static function toQuery(array $filters, array $overrides = [], string $route = 'admin'): string
    {
        $filters = array_merge($filters, $overrides);
        $params = ['route' => $route];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $params['q'] = $q;
        }
        $status = (string) ($filters['status'] ?? 'all');
        if ($status !== '' && $status !== 'all') {
            $params['status'] = $status;
        }
        $assigned = (string) ($filters['assigned_to'] ?? 'all');
        if ($assigned !== '' && $assigned !== 'all') {
            $params['assigned_to'] = $assigned;
        }
        $dist = (int) ($filters['distributor_id'] ?? 0);
        if ($dist > 0) {
            $params['distributor_id'] = $dist;
        }
        $cust = (int) ($filters['customer_org_id'] ?? 0);
        if ($cust > 0) {
            $params['customer_org_id'] = $cust;
        }
        $urgency = (string) ($filters['urgency'] ?? '');
        if ($urgency !== '') {
            $params['urgency'] = $urgency;
        }
        $idle = (int) ($filters['idle'] ?? 0);
        if ($idle > 0) {
            $params['idle'] = $idle;
        }
        $queue = (string) ($filters['queue'] ?? '');
        if ($queue !== '') {
            $params['queue'] = $queue;
        }
        $sort = (string) ($filters['sort'] ?? 'updated');
        $dir = (string) ($filters['dir'] ?? 'desc');
        if ($sort !== 'updated' || $dir !== 'desc') {
            $params['sort'] = $sort;
            $params['dir'] = $dir;
        }
        $page = (int) ($filters['page'] ?? 1);
        if ($page > 1) {
            $params['page'] = $page;
        }
        $rpage = (int) ($filters['rpage'] ?? 1);
        if ($rpage > 1 && $route === 'admin') {
            $params['rpage'] = $rpage;
        }

        return '/?' . http_build_query($params);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public static function stored(array $filters): array
    {
        $copy = $filters;
        $copy['page'] = 1;
        $copy['rpage'] = 1;

        return $copy;
    }
}
