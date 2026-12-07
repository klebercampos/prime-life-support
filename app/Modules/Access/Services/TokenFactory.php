<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

/**
 * Opaque secrets. 32 bytes is 256 bits. Only the SHA-256 hash is stored.
 */
final class TokenFactory
{
    /**
     * @return array{plain: string, hash: string}
     */
    public static function make(): array
    {
        $plain = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return [
            'plain' => $plain,
            'hash' => hash('sha256', $plain),
        ];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function code(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }
}
