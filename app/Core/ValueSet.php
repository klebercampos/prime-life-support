<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Allowed values for columns that used to be MySQL ENUMs.
 * The database stores VARCHAR; this catalog is the application constraint.
 */
final class ValueSet
{
    public const TICKET_STATUS = [
        'Aberto',
        'Em Análise',
        'Aguardando Informações',
        'Aguardando Envio RMA',
        'Concluído',
        'Cancelado',
    ];

    public const SENDER_TYPE = ['CLIENT', 'AGENT'];

    public const VISIBILITY = [
        'internal',
        'all',
    ];

    public const TICKET_STATUS_CODE = [
        'unverified',
        'open',
        'in_review',
        'in_progress',
        'waiting_customer',
        'resolved',
        'closed',
    ];

    public const CLOSE_REASON = [
        'completed',
        'merged',
        'duplicate',
        'no_response',
        'cancelled',
    ];

    public const SALES_CHANNEL = ['direct_prime', 'distributor', 'unknown'];

    public const OPENED_BY_CHANNEL = ['end_customer', 'distributor', 'prime'];

    public const USER_ROLE = ['admin', 'agent', 'finance', 'distributor'];

    public const ORGANIZATION_TYPE = ['prime', 'distributor', 'end_customer'];

    public const PARTICIPANT_ROLE = [
        'requester',
        'distributor',
        'end_customer',
        'prime_agent',
        'observer',
    ];

    public const VIEWER_ROLE = ['end_customer', 'distributor', 'prime'];

    public const ACCESS_PURPOSE = ['ticket_access', 'file_download', 'invite', 'password_reset', 'login', 'verify'];

    public const OUTBOX_STATUS = ['pending', 'processing', 'sent', 'failed', 'cancelled', 'skipped'];

    public const ATTEMPT_STATUS = ['sent', 'failed'];

    public const RMA_ACTION = ['Credit', 'Replace', 'Repair'];

    public const YES_NO = ['Yes', 'No'];

    /**
     * @return list<string>
     */
    public static function values(string $set): array
    {
        $values = self::catalog()[$set] ?? null;
        if ($values === null) {
            throw new RuntimeException('Unknown value set: ' . $set);
        }

        return $values;
    }

    public static function allows(string $set, ?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        return in_array($value, self::values($set), true);
    }

    public static function assert(string $set, ?string $value, bool $nullable = false): void
    {
        if ($nullable && ($value === null || $value === '')) {
            return;
        }

        if (!self::allows($set, $value)) {
            throw new RuntimeException('Invalid value for ' . $set);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    private static function catalog(): array
    {
        return [
            'ticket_status' => self::TICKET_STATUS,
            'sender_type' => self::SENDER_TYPE,
            'visibility' => self::VISIBILITY,
            'ticket_status_code' => self::TICKET_STATUS_CODE,
            'close_reason' => self::CLOSE_REASON,
            'sales_channel' => self::SALES_CHANNEL,
            'opened_by_channel' => self::OPENED_BY_CHANNEL,
            'user_role' => self::USER_ROLE,
            'organization_type' => self::ORGANIZATION_TYPE,
            'participant_role' => self::PARTICIPANT_ROLE,
            'viewer_role' => self::VIEWER_ROLE,
            'access_purpose' => self::ACCESS_PURPOSE,
            'outbox_status' => self::OUTBOX_STATUS,
            'attempt_status' => self::ATTEMPT_STATUS,
            'rma_action' => self::RMA_ACTION,
            'yes_no' => self::YES_NO,
        ];
    }
}
