<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services;

/**
 * Local open-ticket URL. The query carries only the public code.
 */
final class EquipmentLinks
{
    public static function openUrl(string $baseUrl, string $code): string
    {
        return rtrim($baseUrl, '/') . '/abrir?e=' . rawurlencode($code);
    }
}
