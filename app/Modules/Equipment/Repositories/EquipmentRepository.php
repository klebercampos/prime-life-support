<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Repositories;

use App\Modules\Equipment\Services\PublicCode;
use PDO;

final class EquipmentRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insert(array $data): int
    {
        $code = PublicCode::generate();
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $stmt = $this->db->prepare('SELECT id FROM equipment WHERE public_code = :code LIMIT 1');
            $stmt->execute(['code' => $code]);
            if ($stmt->fetchColumn() === false) {
                break;
            }
            $code = PublicCode::generate();
        }

        $stmt = $this->db->prepare(
            'INSERT INTO equipment
            (serial_number, model, item_number, product_name, brand, purchase_date, purchase_origin, organization_id, public_code)
            VALUES
            (:serial_number, :model, :item_number, :product_name, :brand, :purchase_date, :purchase_origin, :organization_id, :public_code)'
        );
        $stmt->execute([
            'serial_number' => $this->nullableString($data['serial_number'] ?? null),
            'model' => mb_substr($this->requiredString($data['model'] ?? ''), 0, 100),
            'item_number' => $this->nullableString($data['item_number'] ?? null),
            'product_name' => mb_substr($this->requiredString($data['product_name'] ?? ''), 0, 255),
            'brand' => mb_substr($this->requiredString($data['brand'] ?? ''), 0, 100),
            'purchase_date' => $this->dateOrNull($data['purchase_date'] ?? null),
            'purchase_origin' => $this->nullableString($data['purchase_origin'] ?? null),
            'organization_id' => null,
            'public_code' => $code,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM equipment WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Active code only. Revoked codes are indistinguishable from unknown ones.
     *
     * @return array<string, mixed>|null
     */
    public function findActiveByCode(string $code): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, product_name, brand, model, item_number, serial_number
             FROM equipment
             WHERE public_code = :code AND public_code_revoked_at IS NULL
             LIMIT 1'
        );
        $stmt->execute(['code' => $code]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findBySerial(string $serial): array
    {
        $serial = trim($serial);
        if ($serial === '') {
            return [];
        }
        $stmt = $this->db->prepare(
            'SELECT id, serial_number, model, item_number, product_name, brand, purchase_date, purchase_origin, public_code
             FROM equipment
             WHERE serial_number = :serial
             ORDER BY id ASC'
        );
        $stmt->execute(['serial' => $serial]);

        return $stmt->fetchAll() ?: [];
    }

    /**
     * Partial serial. "123456" matches "BY-123456789".
     *
     * @return list<array{id: int, serial_number: string, product_name: string, brand: string, model: string, item_number: string}>
     */
    public function searchSerial(string $partial, int $limit = 8): array
    {
        $partial = trim($partial);
        if (mb_strlen($partial) < 2) {
            return [];
        }
        $limit = max(1, min(50, $limit));
        $like = '%' . $this->escapeLike($partial) . '%';
        $stmt = $this->db->prepare(
            'SELECT id, serial_number, product_name, brand, model, item_number
             FROM equipment
             WHERE serial_number LIKE :q ESCAPE \'\\\\\'
             ORDER BY serial_number ASC, id ASC
             LIMIT ' . $limit
        );
        $stmt->execute(['q' => $like]);
        $rows = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            $rows[] = [
                'id' => (int) $row['id'],
                'serial_number' => (string) ($row['serial_number'] ?? ''),
                'product_name' => (string) $row['product_name'],
                'brand' => (string) $row['brand'],
                'model' => (string) $row['model'],
                'item_number' => (string) ($row['item_number'] ?? ''),
            ];
        }

        return $rows;
    }

    /**
     * @param list<int> $ids
     * @return list<array{id: int, product_name: string, model: string, public_code: string}>
     */
    public function labelRows(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $placeholders[] = ':id' . $i;
            $params['id' . $i] = $id;
        }
        $stmt = $this->db->prepare(
            'SELECT id, product_name, model, public_code, public_code_revoked_at
             FROM equipment
             WHERE id IN (' . implode(', ', $placeholders) . ')
             ORDER BY id ASC'
        );
        $stmt->execute($params);
        $rows = [];
        foreach ($stmt->fetchAll() ?: [] as $row) {
            if ($row['public_code_revoked_at'] !== null) {
                continue;
            }
            $rows[] = [
                'id' => (int) $row['id'],
                'product_name' => (string) $row['product_name'],
                'model' => (string) $row['model'],
                'public_code' => (string) $row['public_code'],
            ];
        }

        return $rows;
    }

    public function replacePublicCode(int $id, string $code): void
    {
        $stmt = $this->db->prepare(
            'UPDATE equipment
             SET public_code = :code, public_code_revoked_at = NULL
             WHERE id = :id'
        );
        $stmt->execute(['code' => $code, 'id' => $id]);
    }

    public function revoke(int $id): void
    {
        $stmt = $this->db->prepare(
            'UPDATE equipment
             SET public_code_revoked_at = UTC_TIMESTAMP()
             WHERE id = :id AND public_code_revoked_at IS NULL'
        );
        $stmt->execute(['id' => $id]);
    }

    public function assignOrganization(int $id, ?int $organizationId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE equipment SET organization_id = :organization_id WHERE id = :id'
        );
        $stmt->execute([
            'organization_id' => $organizationId,
            'id' => $id,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentConflicts(int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $stmt = $this->db->query(
            'SELECT id, conflict_type, serial_number, product_id, equipment_id, detail, created_at
             FROM equipment_import_conflicts
             ORDER BY id DESC
             LIMIT ' . $limit
        );

        return $stmt->fetchAll() ?: [];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private function requiredString(mixed $value): string
    {
        return mb_substr(trim((string) $value), 0, 255);
    }

    private function nullableString(mixed $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, 100);
    }

    private function dateOrNull(mixed $value): ?string
    {
        $text = trim((string) $value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
            return null;
        }

        return $text;
    }
}
