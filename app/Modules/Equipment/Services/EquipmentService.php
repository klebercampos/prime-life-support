<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services;

use App\Modules\Equipment\Repositories\Product;
use PDO;

/**
 * Public API for recording equipment linked to a ticket.
 */
final class EquipmentService
{
    public const PURCHASE_ORIGINS = Product::PURCHASE_ORIGINS;

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array<string, mixed> $data
     */
    public function create(array $data): int
    {
        return (new Product($this->db))->create($data);
    }
}
