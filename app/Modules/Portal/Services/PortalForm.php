<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

/**
 * Choices shown on the public form. Codes stay in English; labels are translated.
 */
final class PortalForm
{
    /** @var list<string> */
    public const CATEGORIES = ['operation', 'installation', 'parts', 'other'];

    /** @var list<string> */
    public const URGENCIES = ['low', 'normal', 'high'];

    /** @var list<string> */
    public const CHANNELS = ['end_customer', 'distributor'];

    /** @var list<string> */
    public const COUNTRIES = ['+55', '+1', '+351', '+34', '+52', '+54', '+56', '+57'];

    public static function countryKey(string $code): string
    {
        return 'portal.phone.' . ltrim($code, '+');
    }
}
