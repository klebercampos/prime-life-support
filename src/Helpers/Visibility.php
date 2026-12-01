<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Message/attachment/event visibility rules for shared tickets.
 */
final class Visibility
{
    public const PRIVATE_INTERNAL = 'PRIVATE_INTERNAL';
    public const DISTRIBUTOR = 'DISTRIBUTOR';
    public const END_CUSTOMER = 'END_CUSTOMER';
    public const ALL_PARTICIPANTS = 'ALL_PARTICIPANTS';

    public const ALL = [
        self::PRIVATE_INTERNAL,
        self::DISTRIBUTOR,
        self::END_CUSTOMER,
        self::ALL_PARTICIPANTS,
    ];

    /**
     * Viewer contexts: prime | distributor | end_customer
     *
     * @return list<string>
     */
    public static function allowedForViewer(string $viewer): array
    {
        return match ($viewer) {
            'prime' => self::ALL,
            'distributor' => [self::ALL_PARTICIPANTS, self::DISTRIBUTOR],
            'end_customer' => [self::ALL_PARTICIPANTS, self::END_CUSTOMER],
            default => [self::ALL_PARTICIPANTS],
        };
    }

    public static function canView(string $visibility, string $viewer): bool
    {
        return in_array($visibility, self::allowedForViewer($viewer), true);
    }
}
