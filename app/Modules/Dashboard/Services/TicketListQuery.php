<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Services;

use App\Modules\Tickets\Services\TicketStatus;
use PDO;

/**
 * Paginated staff ticket list. The same WHERE builds indicator counts and pages,
 * and unverified tickets are excluded from every list, search and indicator.
 */
final class TicketListQuery
{
    public const PER_PAGE = 25;

    /** @var array<string, bool> */
    private array $columns = [];

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function page(array $filters, int $userId, string $userName): array
    {
        $total = $this->count($filters, $userId, $userName);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = (int) ($filters['page'] ?? 1);
        if ($page < 1) {
            $page = 1;
        }
        if ($page > $pages) {
            $page = $pages;
        }
        $rows = $total === 0
            ? []
            : $this->fetch($filters, $userId, $userName, self::PER_PAGE, ($page - 1) * self::PER_PAGE, false);
        $this->attachBadges($rows);

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public function all(array $filters, int $userId, string $userName): array
    {
        return $this->fetch($filters, $userId, $userName, null, 0, true);
    }

    /**
     * @param array<string, mixed> $filters
     */
    public function count(array $filters, int $userId, string $userName): int
    {
        [$where, $params] = $this->where($filters, $userId, $userName);
        $sql = 'SELECT COUNT(*)
                FROM tickets t
                INNER JOIN customers c ON c.id = t.customer_id
                INNER JOIN products p ON p.id = t.product_id
                WHERE ' . $where;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Indicator counts use only that queue, so each number matches the list it opens.
     *
     * @return array<string, int>
     */
    public function indicators(int $userId, string $userName): array
    {
        $out = [];
        foreach (DashboardFilters::QUEUES as $queue) {
            $out[$queue] = $this->count(
                DashboardFilters::fromQuery(['queue' => $queue]),
                $userId,
                $userName
            );
        }

        return $out;
    }

    public function countUnverified(): int
    {
        $stmt = $this->db->query(
            "SELECT COUNT(*) FROM tickets WHERE status_code = 'unverified'"
        );

        return (int) $stmt->fetchColumn();
    }

    /**
     * RMAs still waiting for receipt or finance. Unverified tickets are left out.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int}
     */
    public function financePage(int $page): array
    {
        $where = "r.status IN ('issued', 'awaiting_shipment', 'in_transit')
                  AND (t.status_code IS NULL OR t.status_code <> 'unverified')";
        $count = $this->db->query(
            'SELECT COUNT(*)
             FROM rma_records r
             INNER JOIN tickets t ON t.id = r.ticket_id
             WHERE ' . $where
        );
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        if ($page < 1) {
            $page = 1;
        }
        if ($page > $pages) {
            $page = $pages;
        }
        $stmt = $this->db->prepare(
            'SELECT r.id, r.rma_number, r.status, r.date_issued,
                    t.id AS ticket_id, t.protocol, c.company_name
             FROM rma_records r
             INNER JOIN tickets t ON t.id = r.ticket_id
             INNER JOIN customers c ON c.id = t.customer_id
             WHERE ' . $where . '
             ORDER BY r.date_issued ASC, r.id ASC
             LIMIT ' . self::PER_PAGE . ' OFFSET ' . (($page - 1) * self::PER_PAGE)
        );
        $stmt->execute();

        return [
            'rows' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    private function fetch(
        array $filters,
        int $userId,
        string $userName,
        ?int $limit,
        int $offset,
        bool $withOrgs
    ): array {
        [$where, $params] = $this->where($filters, $userId, $userName);
        $urgency = $this->hasColumn('tickets', 'urgency') ? 't.urgency' : 'NULL AS urgency';
        $sql = 'SELECT t.id, t.protocol, t.status, t.status_code, t.close_reason, ' . $urgency . ',
                       t.assigned_to, t.assigned_to_user_id, t.is_notified, t.created_at, t.updated_at,
                       c.company_name, c.contact_person, c.email,
                       p.product_name, p.serial_number';
        if ($withOrgs) {
            $sql .= ', od.name AS distributor_name, oc.name AS end_customer_org_name';
        }
        $sql .= ' FROM tickets t
                 INNER JOIN customers c ON c.id = t.customer_id
                 INNER JOIN products p ON p.id = t.product_id';
        if ($withOrgs) {
            $sql .= ' LEFT JOIN organizations od ON od.id = t.distributor_organization_id
                      LEFT JOIN organizations oc ON oc.id = t.end_customer_organization_id';
        }
        $sql .= ' WHERE ' . $where . ' ORDER BY ' . $this->orderBy($filters);
        if ($limit !== null) {
            $sql .= ' LIMIT ' . (int) $limit . ' OFFSET ' . max(0, $offset);
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function attachBadges(array &$rows): void
    {
        if ($rows === []) {
            return;
        }
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row['id'];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            'SELECT r.ticket_id, r.status
             FROM rma_records r
             INNER JOIN (
                SELECT ticket_id, MAX(id) AS id
                FROM rma_records
                WHERE ticket_id IN (' . $placeholders . ')
                  AND status NOT IN (\'cancelled\', \'draft\')
                GROUP BY ticket_id
             ) latest ON latest.id = r.id'
        );
        $stmt->execute($ids);
        $badges = [];
        foreach ($stmt->fetchAll() as $row) {
            $badges[(int) $row['ticket_id']] = self::badgeKey((string) $row['status']);
        }
        foreach ($rows as &$row) {
            $row['rma_badge'] = $badges[(int) $row['id']] ?? '';
        }
        unset($row);
    }

    public static function badgeKey(string $status): string
    {
        return match ($status) {
            'issued', 'awaiting_shipment' => 'issued',
            'in_transit' => 'transit',
            'received', 'under_evaluation', 'replacement_approved', 'credit_approved', 'returned_repaired', 'closed' => 'received',
            default => '',
        };
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<string, mixed>, 2: bool, 3: bool}
     */
    private function where(array $filters, int $userId, string $userName): array
    {
        $sql = "(t.status_code IS NULL OR t.status_code <> 'unverified')";
        $params = [];
        $needCustomer = false;
        $needProduct = false;

        $status = (string) ($filters['status'] ?? 'all');
        if ($status !== '' && $status !== 'all' && $status !== TicketStatus::UNVERIFIED) {
            $parsed = TicketStatus::interpret($status);
            if ($parsed['code'] !== TicketStatus::UNVERIFIED) {
                $sql .= ' AND (t.status_code = :status_code OR t.status = :status_legacy)';
                $params['status_code'] = $parsed['code'];
                $params['status_legacy'] = TicketStatus::legacyFromCode($parsed['code'], $parsed['close_reason']);
            }
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $sql .= ' AND (
                t.protocol LIKE :q1
                OR c.company_name LIKE :q2
                OR c.email LIKE :q3
                OR p.serial_number LIKE :q4
                OR EXISTS (
                    SELECT 1 FROM rma_records rsq
                    WHERE rsq.ticket_id = t.id AND rsq.rma_number LIKE :q5
                )
            )';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
            $params['q4'] = $like;
            $params['q5'] = $like;
            $needCustomer = true;
            $needProduct = true;
        }

        $dist = (int) ($filters['distributor_id'] ?? 0);
        if ($dist > 0) {
            $sql .= ' AND t.distributor_organization_id = :dist_id';
            $params['dist_id'] = $dist;
        }
        $cust = (int) ($filters['customer_org_id'] ?? 0);
        if ($cust > 0) {
            $sql .= ' AND t.end_customer_organization_id = :cust_id';
            $params['cust_id'] = $cust;
        }

        $assigned = trim((string) ($filters['assigned_to'] ?? ''));
        if ($assigned !== '' && $assigned !== 'all') {
            if ($assigned === '__unassigned__') {
                $sql .= " AND (t.assigned_to IS NULL OR t.assigned_to = '') AND t.assigned_to_user_id IS NULL";
            } else {
                $sql .= ' AND t.assigned_to = :assigned_to';
                $params['assigned_to'] = $assigned;
            }
        }

        $urgency = (string) ($filters['urgency'] ?? '');
        if ($urgency !== '' && $this->hasColumn('tickets', 'urgency')) {
            $sql .= ' AND t.urgency = :urgency';
            $params['urgency'] = $urgency;
        }

        $idle = (int) ($filters['idle'] ?? 0);
        if (in_array($idle, DashboardFilters::IDLE, true)) {
            $sql .= ' AND ' . $this->openSql() . ' AND t.updated_at < (NOW() - INTERVAL ' . $idle . ' DAY)';
        }

        $queue = (string) ($filters['queue'] ?? '');
        if ($queue === 'unassigned') {
            $sql .= ' AND ' . $this->openSql()
                . " AND (t.assigned_to IS NULL OR t.assigned_to = '') AND t.assigned_to_user_id IS NULL";
        } elseif ($queue === 'mine') {
            $sql .= ' AND ' . $this->openSql();
            if ($userId < 1 && trim($userName) === '') {
                $sql .= ' AND 1 = 0';
            } else {
                $sql .= ' AND (t.assigned_to_user_id = :mine_id OR t.assigned_to = :mine_name)';
                $params['mine_id'] = $userId;
                $params['mine_name'] = $userName;
            }
        } elseif ($queue === 'stale') {
            $days = DashboardFilters::staleDays();
            $sql .= ' AND ' . $this->openSql() . ' AND t.updated_at < (NOW() - INTERVAL ' . $days . ' DAY)';
        } elseif ($queue === 'rma') {
            $sql .= " AND EXISTS (
                SELECT 1 FROM rma_records rq
                WHERE rq.ticket_id = t.id
                  AND rq.status IN ('issued', 'awaiting_shipment', 'in_transit')
            )";
        } elseif ($queue === 'new') {
            $sql .= ' AND t.is_notified = 0';
        } elseif ($queue === 'duplicate') {
            if ($this->hasColumn('tickets', 'possible_duplicate_of')) {
                $sql .= ' AND t.possible_duplicate_of IS NOT NULL';
            } else {
                $sql .= ' AND 1 = 0';
            }
        }

        return [$sql, $params, $needCustomer, $needProduct];
    }

    private function openSql(): string
    {
        return "(
            (t.status_code IS NOT NULL AND t.status_code NOT IN ('closed', 'unverified'))
            OR (t.status_code IS NULL AND t.status NOT IN ('Concluído', 'Cancelado'))
        )";
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function orderBy(array $filters): string
    {
        $sort = (string) ($filters['sort'] ?? 'updated');
        $dir = (string) ($filters['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
        $column = match ($sort) {
            'protocol' => 't.protocol',
            'company' => 'c.company_name',
            'product' => 'p.product_name',
            'serial' => 'p.serial_number',
            'status' => 't.status_code',
            'urgency' => $this->hasColumn('tickets', 'urgency') ? 't.urgency' : 't.updated_at',
            'assignee' => 't.assigned_to',
            default => 't.updated_at',
        };
        $idDir = $dir;

        return $column . ' ' . $dir . ', t.id ' . $idDir;
    }

    private function hasColumn(string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        if (isset($this->columns[$key])) {
            return $this->columns[$key];
        }
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
        );
        $stmt->execute(['t' => $table, 'c' => $column]);
        $this->columns[$key] = (int) $stmt->fetchColumn() > 0;

        return $this->columns[$key];
    }
}
