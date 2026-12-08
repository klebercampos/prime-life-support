<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Repositories;

use App\Core\ValueSet;
use PDO;

final class Organization
{
    public const TYPE_PRIME = 'prime';
    public const TYPE_DISTRIBUTOR = 'distributor';
    public const TYPE_END_CUSTOMER = 'end_customer';

    /** Canonical order for filters and forms. */
    public const TYPES = [
        self::TYPE_PRIME,
        self::TYPE_DISTRIBUTOR,
        self::TYPE_END_CUSTOMER,
    ];

    /** Types that may be created via the UI. */
    public const CREATABLE_TYPES = [
        self::TYPE_DISTRIBUTOR,
        self::TYPE_END_CUSTOMER,
    ];

    public const PER_PAGE = 25;

    public function __construct(private readonly PDO $db)
    {
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM organizations WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findByNameAndType(string $name, string $type): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM organizations WHERE name = :name AND type = :type LIMIT 1'
        );
        $stmt->execute(['name' => trim($name), 'type' => $type]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findByLegacyCustomerId(int $customerId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM organizations WHERE legacy_customer_id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $customerId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function findPrime(): ?array
    {
        $stmt = $this->db->query(
            "SELECT * FROM organizations WHERE type = 'prime' ORDER BY id ASC LIMIT 1"
        );
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public function countPrime(): int
    {
        return (int) $this->db->query(
            "SELECT COUNT(*) FROM organizations WHERE type = 'prime'"
        )->fetchColumn();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function list(?string $type = null, bool $activeOnly = false): array
    {
        $result = $this->search([
            'type' => $type,
            'status' => $activeOnly ? 'active' : 'all',
            'q' => '',
            'page' => 1,
            'per_page' => 10000,
        ]);

        return $result['rows'];
    }

    /**
     * @param array{q?: string, type?: string|null, status?: string, page?: int, per_page?: int} $filters
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, pages: int, per_page: int}
     */
    public function search(array $filters = []): array
    {
        $q = trim((string) ($filters['q'] ?? ''));
        $type = trim((string) ($filters['type'] ?? ''));
        $status = trim((string) ($filters['status'] ?? 'all'));
        $perPage = max(1, (int) ($filters['per_page'] ?? self::PER_PAGE));
        $page = max(1, (int) ($filters['page'] ?? 1));

        $sql = 'FROM organizations WHERE 1=1';
        $params = [];

        if ($q !== '') {
            $sql .= ' AND name LIKE :q';
            $params['q'] = '%' . $q . '%';
        }
        if ($type !== '' && $type !== 'all' && in_array($type, self::TYPES, true)) {
            $sql .= ' AND type = :type';
            $params['type'] = $type;
        }
        if ($status === 'active') {
            $sql .= ' AND is_active = 1';
        } elseif ($status === 'inactive') {
            $sql .= ' AND is_active = 0';
        }

        $countStmt = $this->db->prepare('SELECT COUNT(*) ' . $sql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        if ($page > $pages) {
            $page = $pages;
        }
        $offset = ($page - 1) * $perPage;

        $listSql = 'SELECT * ' . $sql
            . ' ORDER BY FIELD(type, \'prime\', \'distributor\', \'end_customer\'), name ASC'
            . ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset;
        $stmt = $this->db->prepare($listSql);
        $stmt->execute($params);

        return [
            'rows' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'pages' => $pages,
            'per_page' => $perPage,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $type = (string) ($data['type'] ?? '');
        ValueSet::assert('organization_type', $type);

        if ($type === self::TYPE_PRIME && $this->countPrime() > 0) {
            throw new \RuntimeException('prime_exists');
        }

        $stmt = $this->db->prepare(
            'INSERT INTO organizations
            (name, type, account_number, email, phone, address, city, state, zip_code, fax, notes, is_active, legacy_customer_id)
            VALUES
            (:name, :type, :account_number, :email, :phone, :address, :city, :state, :zip_code, :fax, :notes, :is_active, :legacy_customer_id)'
        );
        $stmt->execute([
            'name' => trim((string) $data['name']),
            'type' => $type,
            'account_number' => $this->nullIfEmpty($data['account_number'] ?? null),
            'email' => $this->nullIfEmpty(isset($data['email']) ? strtolower(trim((string) $data['email'])) : null),
            'phone' => $this->nullIfEmpty($data['phone'] ?? null),
            'address' => $this->nullIfEmpty($data['address'] ?? null),
            'city' => $this->nullIfEmpty($data['city'] ?? null),
            'state' => $this->nullIfEmpty($data['state'] ?? null),
            'zip_code' => $this->nullIfEmpty($data['zip_code'] ?? null),
            'fax' => $this->nullIfEmpty($data['fax'] ?? null),
            'notes' => $this->nullIfEmpty($data['notes'] ?? null),
            'is_active' => !empty($data['is_active']) || !array_key_exists('is_active', $data) ? 1 : 0,
            'legacy_customer_id' => isset($data['legacy_customer_id']) ? (int) $data['legacy_customer_id'] : null,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function update(int $id, array $data): bool
    {
        $existing = $this->findById($id);
        if ($existing === null) {
            return false;
        }

        $type = (string) ($data['type'] ?? $existing['type']);
        ValueSet::assert('organization_type', $type);

        // Prime org cannot change type; another org cannot become prime if one exists.
        if ((string) $existing['type'] === self::TYPE_PRIME) {
            $type = self::TYPE_PRIME;
        } elseif ($type === self::TYPE_PRIME) {
            $prime = $this->findPrime();
            if ($prime !== null && (int) $prime['id'] !== $id) {
                throw new \RuntimeException('prime_exists');
            }
        }

        $stmt = $this->db->prepare(
            'UPDATE organizations SET
                name = :name, type = :type, account_number = :account_number, email = :email,
                phone = :phone, address = :address, city = :city, state = :state, zip_code = :zip_code,
                fax = :fax, notes = :notes, is_active = :is_active, updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );

        return $stmt->execute([
            'id' => $id,
            'name' => trim((string) $data['name']),
            'type' => $type,
            'account_number' => $this->nullIfEmpty($data['account_number'] ?? null),
            'email' => $this->nullIfEmpty(isset($data['email']) ? strtolower(trim((string) $data['email'])) : null),
            'phone' => $this->nullIfEmpty($data['phone'] ?? null),
            'address' => $this->nullIfEmpty($data['address'] ?? null),
            'city' => $this->nullIfEmpty($data['city'] ?? null),
            'state' => $this->nullIfEmpty($data['state'] ?? null),
            'zip_code' => $this->nullIfEmpty($data['zip_code'] ?? null),
            'fax' => $this->nullIfEmpty($data['fax'] ?? null),
            'notes' => $this->nullIfEmpty($data['notes'] ?? null),
            'is_active' => !empty($data['is_active']) ? 1 : 0,
        ]);
    }

    public function setActive(int $id, bool $active): bool
    {
        $stmt = $this->db->prepare(
            'UPDATE organizations SET is_active = :is_active, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
        );

        return $stmt->execute([
            'id' => $id,
            'is_active' => $active ? 1 : 0,
        ]);
    }

    public function ensureNamed(string $name, string $type, array $extra = []): array
    {
        $existing = $this->findByNameAndType($name, $type);
        if ($existing !== null) {
            return $existing;
        }
        $id = $this->create(array_merge($extra, [
            'name' => $name,
            'type' => $type,
            'is_active' => true,
        ]));

        return $this->findById($id) ?? ['id' => $id, 'name' => $name, 'type' => $type];
    }

    private function nullIfEmpty(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
