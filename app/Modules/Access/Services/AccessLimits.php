<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Core\RateLimiter;
use PDO;

/**
 * Hourly and cooldown limits. Keys store a hash, never the e-mail itself.
 */
final class AccessLimits
{
    private RateLimiter $limiter;

    public function __construct(
        private readonly PDO $db,
        private readonly AccessConfig $config
    ) {
        $this->limiter = new RateLimiter($db);
    }

    public static function emailKey(string $purpose, string $email): string
    {
        return 'access:' . $purpose . ':email:' . hash('sha256', strtolower(trim($email)));
    }

    public static function ipKey(string $purpose, string $ip): string
    {
        return 'access:' . $purpose . ':ip:' . hash('sha256', trim($ip));
    }

    public function allowMagic(string $email, string $ip): bool
    {
        $max = max(1, $this->config->magicMaxPerHour());
        $emailHit = $this->limiter->hit(self::emailKey('magic', $email), $max, 3600);
        $ipHit = $this->limiter->hit(self::ipKey('magic', $ip), $max, 3600);

        return !$emailHit['limited'] && !$ipHit['limited'];
    }

    /**
     * True when a new confirmation e-mail may be sent.
     * A cooldown of 0 disables only the short window.
     */
    public function allowResend(string $email): bool
    {
        $hourKey = self::emailKey('resend', $email);
        $max = max(1, $this->config->resendMaxPerHour());
        $cooldown = $this->config->resendCooldown();
        $coolKey = self::emailKey('resend-cool', $email);

        if ($cooldown > 0 && $this->limiter->tooManyAttempts($coolKey, 1, $cooldown)) {
            return false;
        }
        if ($this->limiter->tooManyAttempts($hourKey, $max, 3600)) {
            return false;
        }
        if ($cooldown > 0) {
            $this->limiter->hit($coolKey, 1, $cooldown);
        }
        $hour = $this->limiter->hit($hourKey, $max, 3600);

        return !$hour['limited'];
    }
}
