<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services;

use App\Modules\Equipment\Repositories\EquipmentRepository;
use PDO;

/**
 * Public lookup. The return value is the whole response: no history, organization or ticket.
 */
final class EquipmentPublic
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array{ok: false}|array{ok: true, product_name: string, brand: string, model: string, item_number: string, serial_number: string}
     */
    public function lookup(string $code): array
    {
        $code = trim($code);
        if (!PublicCode::isWellFormed($code)) {
            return ['ok' => false];
        }
        $row = (new EquipmentRepository($this->db))->findActiveByCode($code);
        if ($row === null) {
            return ['ok' => false];
        }

        return [
            'ok' => true,
            'product_name' => (string) $row['product_name'],
            'brand' => (string) $row['brand'],
            'model' => (string) $row['model'],
            'item_number' => (string) ($row['item_number'] ?? ''),
            'serial_number' => (string) ($row['serial_number'] ?? ''),
        ];
    }
}
