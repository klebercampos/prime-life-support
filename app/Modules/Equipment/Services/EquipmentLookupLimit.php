<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services;

use App\Core\RateLimiter;
use App\Core\Settings;
use PDO;

/**
 * Per-IP limit for the public QR route. The key stores a hash, not the address.
 */
final class EquipmentLookupLimit
{
    public const KEY = 'equipment.lookup_max_per_hour';

    public function __construct(private readonly PDO $db)
    {
    }

    public static function rateKey(string $ip): string
    {
        return 'equipment:abrir:' . hash('sha256', trim($ip));
    }

    public function allow(string $ip): bool
    {
        $max = (int) (Settings::get(self::KEY, '30') ?? '30');
        if ($max < 1) {
            $max = 30;
        }
        $hit = (new RateLimiter($this->db))->hit(self::rateKey($ip), $max, 3600);

        return !$hit['limited'];
    }
}
