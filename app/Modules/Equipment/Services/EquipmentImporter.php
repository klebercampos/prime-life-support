<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services;

use PDO;
use Throwable;

/**
 * Copies existing products into equipment without deleting product, ticket or RMA columns.
 * Repeated or missing serials stay as separate rows and are listed in equipment_import_conflicts.
 * Organization is left empty: it is linked later by the team, never from an e-mail domain.
 */
final class EquipmentImporter
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function import(): void
    {
        $own = !$this->db->inTransaction();
        if ($own) {
            $this->db->beginTransaction();
        }
        try {
            $products = $this->db->query(
                'SELECT id, product_name, brand, model, item_number, serial_number, purchase_date, purchase_origin
                 FROM products
                 WHERE equipment_id IS NULL
                 ORDER BY id ASC'
            )->fetchAll() ?: [];
            $groups = [];
            foreach ($products as $product) {
                $serial = trim((string) $product['serial_number']);
                $key = $serial === '' ? 'missing:' . (int) $product['id'] : 'serial:' . mb_strtoupper($serial);
                $groups[$key][] = $product;
            }
            foreach ($groups as $key => $group) {
                if (str_starts_with($key, 'missing:')) {
                    $this->createFor($group, 'missing_serial', null);
                    continue;
                }
                $fingers = [];
                foreach ($group as $product) {
                    $fingers[$this->fingerprint($product)][] = $product;
                }
                if (count($fingers) > 1) {
                    foreach ($fingers as $subset) {
                        $this->createFor($subset, 'duplicate_serial', $this->fieldDiff($group));
                    }
                    continue;
                }
                $diff = $this->purchaseDiff($group);
                $this->createFor($group, $diff === '' ? null : 'attribute_mismatch', $diff === '' ? null : $diff);
            }
            $this->linkRmasByItemSerial();
            if ($own) {
                $this->db->commit();
            }
        } catch (Throwable $e) {
            if ($own && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param list<array<string, mixed>> $group
     */
    private function createFor(array $group, ?string $conflict, ?string $detail): void
    {
        $first = $group[0];
        $serial = trim((string) $first['serial_number']);
        $purchaseDate = null;
        $origin = null;
        foreach ($group as $product) {
            $date = trim((string) ($product['purchase_date'] ?? ''));
            if ($date !== '' && ($purchaseDate === null || $date < $purchaseDate)) {
                $purchaseDate = $date;
            }
            $value = trim((string) ($product['purchase_origin'] ?? ''));
            if ($origin === null && $value !== '') {
                $origin = $value;
            }
        }
        $stmt = $this->db->prepare(
            'INSERT INTO equipment
            (serial_number, model, item_number, product_name, brand, purchase_date, purchase_origin, organization_id, public_code)
            VALUES
            (:serial_number, :model, :item_number, :product_name, :brand, :purchase_date, :purchase_origin, NULL, :public_code)'
        );
        $stmt->execute([
            'serial_number' => $serial === '' ? null : mb_substr($serial, 0, 100),
            'model' => mb_substr(trim((string) $first['model']), 0, 100),
            'item_number' => $this->blank($first['item_number'] ?? null),
            'product_name' => mb_substr(trim((string) $first['product_name']), 0, 255),
            'brand' => mb_substr(trim((string) $first['brand']), 0, 100),
            'purchase_date' => $purchaseDate,
            'purchase_origin' => $origin === null ? null : mb_substr($origin, 0, 100),
            'public_code' => $this->uniqueCode(),
        ]);
        $equipmentId = (int) $this->db->lastInsertId();
        $productIds = [];
        foreach ($group as $product) {
            $productId = (int) $product['id'];
            $productIds[] = $productId;
            $this->db->prepare('UPDATE products SET equipment_id = :equipment WHERE id = :id')
                ->execute(['equipment' => $equipmentId, 'id' => $productId]);
            $this->db->prepare(
                'UPDATE tickets SET equipment_id = :equipment WHERE product_id = :product AND equipment_id IS NULL'
            )->execute(['equipment' => $equipmentId, 'product' => $productId]);
            $this->db->prepare(
                'UPDATE rma_records r
                 INNER JOIN tickets t ON t.id = r.ticket_id
                 SET r.equipment_id = :equipment
                 WHERE t.product_id = :product AND r.equipment_id IS NULL'
            )->execute(['equipment' => $equipmentId, 'product' => $productId]);
        }
        if ($conflict !== null) {
            $this->conflict($conflict, $serial === '' ? null : $serial, $productIds[0], $equipmentId, $detail);
        }
    }

    private function linkRmasByItemSerial(): void
    {
        $rows = $this->db->query(
            'SELECT r.id AS rma_id, ri.serial_number
             FROM rma_records r
             INNER JOIN rma_items ri ON ri.rma_id = r.id
             WHERE r.equipment_id IS NULL
               AND ri.serial_number IS NOT NULL
               AND ri.serial_number <> \'\''
        )->fetchAll() ?: [];
        foreach ($rows as $row) {
            $serial = trim((string) $row['serial_number']);
            if ($serial === '') {
                continue;
            }
            $stmt = $this->db->prepare('SELECT id FROM equipment WHERE serial_number = :serial ORDER BY id ASC');
            $stmt->execute(['serial' => $serial]);
            $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
            if (count($ids) !== 1) {
                if (count($ids) > 1) {
                    $this->conflict('duplicate_serial', $serial, null, null, 'rma:' . (int) $row['rma_id']);
                }
                continue;
            }
            $this->db->prepare(
                'UPDATE rma_records SET equipment_id = :equipment WHERE id = :id AND equipment_id IS NULL'
            )->execute(['equipment' => $ids[0], 'id' => (int) $row['rma_id']]);
        }
    }

    /**
     * @param array<string, mixed> $product
     */
    private function fingerprint(array $product): string
    {
        $parts = [
            $this->norm($product['model'] ?? ''),
            $this->norm($product['brand'] ?? ''),
            $this->norm($product['item_number'] ?? ''),
            $this->norm($product['product_name'] ?? ''),
        ];

        return implode('|', $parts);
    }

    /**
     * @param list<array<string, mixed>> $group
     */
    private function fieldDiff(array $group): string
    {
        $fields = ['model', 'brand', 'item_number', 'product_name'];
        $diff = [];
        foreach ($fields as $field) {
            $values = [];
            foreach ($group as $product) {
                $values[$this->norm($product[$field] ?? '')] = true;
            }
            if (count($values) > 1) {
                $diff[] = $field;
            }
        }

        return implode(',', $diff);
    }

    /**
     * @param list<array<string, mixed>> $group
     */
    private function purchaseDiff(array $group): string
    {
        $dates = [];
        $origins = [];
        foreach ($group as $product) {
            $date = trim((string) ($product['purchase_date'] ?? ''));
            if ($date !== '') {
                $dates[$date] = true;
            }
            $origin = trim((string) ($product['purchase_origin'] ?? ''));
            if ($origin !== '') {
                $origins[mb_strtolower($origin)] = true;
            }
        }
        $diff = [];
        if (count($dates) > 1) {
            $diff[] = 'purchase_date';
        }
        if (count($origins) > 1) {
            $diff[] = 'purchase_origin';
        }

        return implode(',', $diff);
    }

    private function conflict(?string $type, ?string $serial, ?int $productId, ?int $equipmentId, ?string $detail): void
    {
        if ($type === null) {
            return;
        }
        $stmt = $this->db->prepare(
            'INSERT INTO equipment_import_conflicts
            (conflict_type, serial_number, product_id, equipment_id, detail)
            VALUES (:type, :serial, :product, :equipment, :detail)'
        );
        $stmt->execute([
            'type' => $type,
            'serial' => $serial === null || $serial === '' ? null : mb_substr($serial, 0, 100),
            'product' => $productId,
            'equipment' => $equipmentId,
            'detail' => $detail === null || $detail === '' ? null : mb_substr($detail, 0, 255),
        ]);
    }

    private function uniqueCode(): string
    {
        for ($attempt = 0; $attempt < 8; $attempt++) {
            $code = PublicCode::generate();
            $stmt = $this->db->prepare('SELECT id FROM equipment WHERE public_code = :code LIMIT 1');
            $stmt->execute(['code' => $code]);
            if ($stmt->fetchColumn() === false) {
                return $code;
            }
        }

        return PublicCode::generate();
    }

    private function norm(mixed $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    private function blank(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : mb_substr($text, 0, 100);
    }
}
