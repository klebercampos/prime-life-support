<?php

declare(strict_types=1);

namespace App\Models;

use PDO;
use RuntimeException;

final class Organization
{
    public const TYPE_PRIME = 'prime';
    public const TYPE_DISTRIBUTOR = 'distributor';
    public const TYPE_END_CUSTOMER = 'end_customer';

    public const TYPES = [
        self::TYPE_PRIME,
        self::TYPE_DISTRIBUTOR,
        self::TYPE_END_CUSTOMER,
    ];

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

    /**
     * @return list<array<string, mixed>>
     */
    public function list(?string $type = null, bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM organizations WHERE 1=1';
        $params = [];
        if ($type !== null && $type !== '' && $type !== 'all') {
            $sql .= ' AND type = :type';
            $params['type'] = $type;
        }
        if ($activeOnly) {
            $sql .= ' AND is_active = 1';
        }
        $sql .= ' ORDER BY type ASC, name ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        $type = (string) ($data['type'] ?? '');
        if (!in_array($type, self::TYPES, true)) {
            throw new RuntimeException('Invalid organization type');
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
        $type = (string) ($data['type'] ?? '');
        if (!in_array($type, self::TYPES, true)) {
            throw new RuntimeException('Invalid organization type');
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
