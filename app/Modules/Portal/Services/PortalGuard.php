<?php

declare(strict_types=1);

namespace App\Modules\Portal\Services;

use App\Core\RateLimiter;
use PDO;

/**
 * Stops repeated, instant and scripted public submissions.
 * The rate key stores a hash of the address.
 */
final class PortalGuard
{
    public const MIN_SECONDS = 3;
    public const MAX_PER_HOUR = 20;

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @return array{token: string}
     */
    public function arm(): array
    {
        if (empty($_SESSION['portal_form_at'])) {
            $_SESSION['portal_form_at'] = time();
        }
        $token = bin2hex(random_bytes(16));
        $_SESSION['portal_token'] = $token;

        return ['token' => $token];
    }

    /**
     * @param array<string, mixed> $post
     */
    public function inspect(array $post): ?string
    {
        if (!$this->allowIp()) {
            return 'portal.error.rate';
        }

        $token = trim((string) ($post['portal_token'] ?? ''));
        $used = $_SESSION['portal_used'] ?? [];
        if ($token !== '' && is_array($used) && isset($used[$token])) {
            return 'replay';
        }

        $expected = (string) ($_SESSION['portal_token'] ?? '');
        if ($expected === '' || $token === '' || !hash_equals($expected, $token)) {
            return 'portal.error.token';
        }
        if (trim((string) ($post['website'] ?? '')) !== '') {
            return 'honeypot';
        }

        $started = (int) ($_SESSION['portal_form_at'] ?? 0);
        if ($started <= 0 || (time() - $started) < self::MIN_SECONDS) {
            return 'portal.error.fast';
        }

        return null;
    }

    public function consume(string $token): void
    {
        $used = $_SESSION['portal_used'] ?? [];
        if (!is_array($used)) {
            $used = [];
        }
        $used[$token] = time();
        if (count($used) > 8) {
            $used = array_slice($used, -8, null, true);
        }
        $_SESSION['portal_used'] = $used;
        unset($_SESSION['portal_token'], $_SESSION['portal_form_at']);
    }

    private function allowIp(): bool
    {
        $ip = function_exists('client_ip') ? client_ip() : '0.0.0.0';
        $key = 'portal:open:' . hash('sha256', trim($ip));
        $hit = (new RateLimiter($this->db))->hit($key, self::MAX_PER_HOUR, 3600);

        return !$hit['limited'];
    }
}
