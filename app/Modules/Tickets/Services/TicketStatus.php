<?php

declare(strict_types=1);

namespace App\Modules\Tickets\Services;

/**
 * Ticket status codes and the legacy Portuguese column.
 *
 * The old `status` column stays until a later release. New code reads
 * `status_code` when it is filled and falls back to this map.
 */
final class TicketStatus
{
    public const UNVERIFIED = 'unverified';
    public const OPEN = 'open';
    public const IN_REVIEW = 'in_review';
    public const IN_PROGRESS = 'in_progress';
    public const WAITING_CUSTOMER = 'waiting_customer';
    public const RESOLVED = 'resolved';
    public const CLOSED = 'closed';

    public const CODES = [
        self::UNVERIFIED,
        self::OPEN,
        self::IN_REVIEW,
        self::IN_PROGRESS,
        self::WAITING_CUSTOMER,
        self::RESOLVED,
        self::CLOSED,
    ];

    /** Shown in the team UI. unverified is accepted by the machine only. */
    public const TEAM_CODES = [
        self::OPEN,
        self::IN_REVIEW,
        self::IN_PROGRESS,
        self::WAITING_CUSTOMER,
        self::RESOLVED,
        self::CLOSED,
    ];

    public const COMPLETED = 'completed';
    public const MERGED = 'merged';
    public const DUPLICATE = 'duplicate';
    public const NO_RESPONSE = 'no_response';
    public const CANCELLED = 'cancelled';

    public const CLOSE_REASONS = [
        self::COMPLETED,
        self::MERGED,
        self::DUPLICATE,
        self::NO_RESPONSE,
        self::CANCELLED,
    ];

    /**
     * Legacy label => [code, close_reason|null].
     *
     * @var array<string, array{0: string, 1: ?string}>
     */
    private const FROM_LEGACY = [
        'Aberto' => [self::OPEN, null],
        'Em Análise' => [self::IN_REVIEW, null],
        'Aguardando Informações' => [self::WAITING_CUSTOMER, null],
        'Aguardando Envio RMA' => [self::IN_PROGRESS, null],
        'Aguardando Envio (RMA)' => [self::IN_PROGRESS, null],
        'Concluído' => [self::CLOSED, self::COMPLETED],
        'Cancelado' => [self::CLOSED, self::CANCELLED],
        'Resolvido' => [self::RESOLVED, null],
    ];

    /**
     * @return array{code: string, close_reason: ?string}
     */
    public static function interpret(string $value): array
    {
        $value = trim($value);
        if (in_array($value, self::CODES, true)) {
            return [
                'code' => $value,
                'close_reason' => $value === self::CLOSED ? self::COMPLETED : null,
            ];
        }

        if (isset(self::FROM_LEGACY[$value])) {
            return [
                'code' => self::FROM_LEGACY[$value][0],
                'close_reason' => self::FROM_LEGACY[$value][1],
            ];
        }

        return ['code' => self::OPEN, 'close_reason' => null];
    }

    public static function isKnown(string $value): bool
    {
        $value = trim($value);

        return in_array($value, self::CODES, true) || isset(self::FROM_LEGACY[$value]);
    }

    public static function fromLegacy(string $status): string
    {
        return self::interpret($status)['code'];
    }

    public static function reasonFromLegacy(string $status): ?string
    {
        return self::interpret($status)['close_reason'];
    }

    /**
     * Value written back to the legacy `status` column so older code still reads it.
     */
    public static function legacyFromCode(string $code, ?string $closeReason = null): string
    {
        return match ($code) {
            self::UNVERIFIED => 'Aberto',
            self::OPEN => 'Aberto',
            self::IN_REVIEW => 'Em Análise',
            self::IN_PROGRESS => 'Aguardando Envio RMA',
            self::WAITING_CUSTOMER => 'Aguardando Informações',
            self::RESOLVED => 'Resolvido',
            self::CLOSED => $closeReason === self::CANCELLED ? 'Cancelado' : 'Concluído',
            default => 'Aberto',
        };
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function codeOf(array $row): string
    {
        $code = trim((string) ($row['status_code'] ?? ''));
        if (in_array($code, self::CODES, true)) {
            return $code;
        }

        return self::fromLegacy((string) ($row['status'] ?? ''));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function reasonOf(array $row): ?string
    {
        $reason = trim((string) ($row['close_reason'] ?? ''));
        if (in_array($reason, self::CLOSE_REASONS, true)) {
            return $reason;
        }
        if (self::codeOf($row) === self::CLOSED) {
            return self::reasonFromLegacy((string) ($row['status'] ?? '')) ?? self::COMPLETED;
        }

        return null;
    }

    public static function isClosed(array|string $status): bool
    {
        if (is_array($status)) {
            return self::codeOf($status) === self::CLOSED;
        }

        return self::interpret($status)['code'] === self::CLOSED;
    }
}
