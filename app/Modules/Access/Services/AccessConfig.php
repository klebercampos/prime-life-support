<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Core\Settings;

/**
 * Access settings. Missing keys fall back to the defaults from section 7.
 */
final class AccessConfig
{
    /** @var array<string, int> */
    private const DEFAULTS = [
        'access.magic_ttl_seconds' => 1800,
        'access.session_ttl_seconds' => 43200,
        'access.verify_ttl_seconds' => 86400,
        'access.verify_max_attempts' => 5,
        'access.magic_max_per_hour' => 5,
        'access.resend_cooldown_seconds' => 60,
        'access.resend_max_per_hour' => 5,
        'access.reopen_days' => 14,
        'access.purge_hours' => 48,
        'access.max_participants' => 10,
        'access.invite_ttl_seconds' => 2_592_000,
    ];

    public function magicTtl(): int
    {
        return $this->int('access.magic_ttl_seconds');
    }

    public function sessionTtl(): int
    {
        return $this->int('access.session_ttl_seconds');
    }

    public function verifyTtl(): int
    {
        return $this->int('access.verify_ttl_seconds');
    }

    public function verifyMaxAttempts(): int
    {
        return $this->int('access.verify_max_attempts');
    }

    public function magicMaxPerHour(): int
    {
        return $this->int('access.magic_max_per_hour');
    }

    public function resendCooldown(): int
    {
        return $this->int('access.resend_cooldown_seconds');
    }

    public function resendMaxPerHour(): int
    {
        return $this->int('access.resend_max_per_hour');
    }

    public function reopenDays(): int
    {
        return $this->int('access.reopen_days');
    }

    public function purgeHours(): int
    {
        return $this->int('access.purge_hours');
    }

    public function maxParticipants(): int
    {
        return $this->int('access.max_participants');
    }

    public function inviteTtl(): int
    {
        return $this->int('access.invite_ttl_seconds');
    }

    public function canReopen(?string $closedAt): bool
    {
        if ($closedAt === null || trim($closedAt) === '') {
            return false;
        }
        $closed = strtotime($closedAt);
        if ($closed === false) {
            return false;
        }
        $limit = $this->reopenDays() * 86400;

        return (time() - $closed) <= $limit;
    }

    private function int(string $key): int
    {
        $default = self::DEFAULTS[$key];
        $raw = Settings::get($key);
        if ($raw === null || !preg_match('/^\d+$/', $raw)) {
            return $default;
        }

        return (int) $raw;
    }
}
