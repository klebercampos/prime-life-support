<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Repositories;

use PDO;

final class Product
{
    public const PURCHASE_ORIGINS = [
        'Nikon',
        'Biolab',
        'Nexcope',
        'Prime Life Science',
        'Outros',
    ];

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array{
     *   customer_id: int,
     *   product_name: string,
     *   brand: string,
     *   model: string,
     *   item_number?: ?string,
     *   serial_number: string,
     *   purchase_date?: ?string,
     *   purchase_origin: string
     * } $data
     */
    public function create(array $data): int
    {
        $columns = 'customer_id, product_name, brand, model, item_number, serial_number, purchase_date, purchase_origin';
        $values = ':customer_id, :product_name, :brand, :model, :item_number, :serial_number, :purchase_date, :purchase_origin';
        if (!empty($data['equipment_id'])) {
            $columns .= ', equipment_id';
            $values .= ', :equipment_id';
        }

        $stmt = $this->db->prepare(
            'INSERT INTO products (' . $columns . ') VALUES (' . $values . ')'
        );

        $purchaseDate = $data['purchase_date'] ?? null;
        if ($purchaseDate === '') {
            $purchaseDate = null;
        }

        $params = [
            'customer_id' => $data['customer_id'],
            'product_name' => $data['product_name'],
            'brand' => $data['brand'],
            'model' => $data['model'],
            'item_number' => ($data['item_number'] ?? '') !== '' ? $data['item_number'] : null,
            'serial_number' => $data['serial_number'],
            'purchase_date' => $purchaseDate,
            'purchase_origin' => $data['purchase_origin'],
        ];
        if (!empty($data['equipment_id'])) {
            $params['equipment_id'] = (int) $data['equipment_id'];
        }
        $stmt->execute($params);

        return (int) $this->db->lastInsertId();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }
}
