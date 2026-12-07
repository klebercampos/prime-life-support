<?php

declare(strict_types=1);

namespace App\Modules\Equipment\Services;

/**
 * URL-safe equipment code. Random only — never derived from a serial number.
 */
final class PublicCode
{
    public const MIN_LENGTH = 12;

    public static function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
    }

    public static function isWellFormed(string $code): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9_-]{12,64}$/', $code);
    }
}
