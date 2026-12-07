<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Message, attachment and event visibility.
 *
 * Stored codes are `internal` (team only) and `all` (team and every participant).
 * Older codes are still accepted on read.
 */
final class Visibility
{
    public const INTERNAL = 'internal';
    public const EVERYONE = 'all';

    /** @deprecated Use INTERNAL. Value is the stored code. */
    public const PRIVATE_INTERNAL = self::INTERNAL;

    /** @deprecated Use EVERYONE. Value is the stored code. */
    public const ALL_PARTICIPANTS = self::EVERYONE;

    /** @deprecated Organization-level visibility was removed. Reads as everyone. */
    public const DISTRIBUTOR = self::EVERYONE;

    /** @deprecated Organization-level visibility was removed. Reads as everyone. */
    public const END_CUSTOMER = self::EVERYONE;

    public const ALL = [
        self::INTERNAL,
        self::EVERYONE,
    ];

    public static function normalize(?string $visibility): string
    {
        return match ($visibility) {
            'internal', 'PRIVATE_INTERNAL' => self::INTERNAL,
            'all', 'ALL_PARTICIPANTS', 'DISTRIBUTOR', 'END_CUSTOMER', '', null => self::EVERYONE,
            default => self::EVERYONE,
        };
    }

    /**
     * Codes that may still be stored for a canonical value, including legacy rows.
     *
     * @return list<string>
     */
    public static function storedVariants(string $visibility): array
    {
        return self::normalize($visibility) === self::INTERNAL
            ? ['internal', 'PRIVATE_INTERNAL']
            : ['all', 'ALL_PARTICIPANTS', 'DISTRIBUTOR', 'END_CUSTOMER'];
    }

    /**
     * @param list<string> $visibilities
     * @return list<string>
     */
    public static function expandStored(array $visibilities): array
    {
        $out = [];
        foreach ($visibilities as $visibility) {
            foreach (self::storedVariants($visibility) as $stored) {
                $out[$stored] = $stored;
            }
        }

        return array_values($out);
    }

    /**
     * Viewer contexts: prime | distributor | end_customer
     *
     * @return list<string>
     */
    public static function allowedForViewer(string $viewer): array
    {
        $codes = $viewer === 'prime'
            ? [self::INTERNAL, self::EVERYONE]
            : [self::EVERYONE];

        return self::expandStored($codes);
    }

    public static function canView(string $visibility, string $viewer): bool
    {
        $normalized = self::normalize($visibility);
        if ($viewer === 'prime') {
            return true;
        }

        return $normalized === self::EVERYONE;
    }

    public static function isInternal(?string $visibility): bool
    {
        return self::normalize($visibility) === self::INTERNAL;
    }
}
