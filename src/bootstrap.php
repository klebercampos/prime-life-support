<?php

declare(strict_types=1);

/**
 * Minimal PSR-4 style autoloader for App\* classes.
 */

require_once dirname(__DIR__) . '/app/Core/autoload.php';

if (!function_exists('app_config')) {
    function app_config(): array
    {
        static $config = null;
        if ($config === null) {
            $config = require dirname(__DIR__) . '/config/config.php';
        }

        return $config;
    }
}

if (!function_exists('request_is_https')) {
    function request_is_https(): bool
    {
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            return true;
        }
        if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
            return true;
        }
        $forwarded = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''));
        if ($forwarded !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            return $first === 'https';
        }
        return false;
    }
}

if (!function_exists('session_cookie_secure')) {
    function session_cookie_secure(?array $config = null): bool
    {
        $config ??= function_exists('app_config') ? app_config() : [];
        $mode = strtolower((string) ($config['security']['session_secure'] ?? 'auto'));
        return match ($mode) {
            '1', 'true', 'on', 'yes' => true,
            '0', 'false', 'off', 'no' => false,
            default => request_is_https(),
        };
    }
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = session_cookie_secure();
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('pls_session');
    session_start();
}

if (PHP_SAPI !== 'cli') {
    \App\Core\SecurityHeaders::send();
}

if (!function_exists('e')) {
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('redirect')) {
    function redirect(string $url): never
    {
        header('Location: ' . $url);
        exit;
    }
}

if (!function_exists('flash_set')) {
    function flash_set(string $key, mixed $value): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        $_SESSION['_flash'][$key] = $value;
    }
}

if (!function_exists('flash_get')) {
    function flash_get(string $key, mixed $default = null): mixed
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (!isset($_SESSION['_flash'][$key])) {
            return $default;
        }
        $value = $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);

        return $value;
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf'];
    }
}

if (!function_exists('csrf_verify')) {
    function csrf_verify(?string $token): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        return is_string($token)
            && isset($_SESSION['_csrf'])
            && hash_equals((string) $_SESSION['_csrf'], $token);
    }
}

if (!function_exists('grant_ticket_access')) {
    /**
     * Grants temporary session access to a ticket after protocol+email or invite token.
     */
    function grant_ticket_access(
        int $ticketId,
        string $email = '',
        int $ttlSeconds = 14400,
        string $viewer = 'end_customer'
    ): void {
        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            session_start();
        }
        if (!in_array($viewer, ['end_customer', 'distributor', 'prime'], true)) {
            $viewer = 'end_customer';
        }
        $_SESSION['ticket_access'][$ticketId] = [
            'email' => strtolower(trim($email)),
            'viewer' => $viewer,
            'expires' => time() + max(300, $ttlSeconds),
        ];
    }
}

if (!function_exists('ticket_access_viewer')) {
    function ticket_access_viewer(int $ticketId): ?string
    {
        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            session_start();
        }
        $access = $_SESSION['ticket_access'][$ticketId] ?? null;
        if (!is_array($access)) {
            return null;
        }
        if ((int) ($access['expires'] ?? 0) <= time()) {
            return null;
        }
        return (string) ($access['viewer'] ?? 'end_customer');
    }
}

if (!function_exists('client_ip')) {
    function client_ip(): string
    {
        return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    }
}

if (!function_exists('redact_secrets')) {
    function redact_secrets(string $text): string
    {
        $text = preg_replace('/([?&]token=)[^&\s"\']+/i', '$1[redacted]', $text) ?? $text;
        $text = preg_replace('/https?:\/\/[^\s"\'<>]*[?&]token=[^\s"\'<>]+/i', '[link de acesso]', $text) ?? $text;
        $text = preg_replace('/(access-code\s*[:=]\s*)\d{6}/i', '$1[redacted]', $text) ?? $text;
        $text = preg_replace('/\b(código|code)\s*[:=]?\s*\d{6}\b/iu', '$1: [redacted]', $text) ?? $text;
        $text = preg_replace('/\b(password|passwd|secret|authorization)=[^\s&]+/i', '$1=[redacted]', $text) ?? $text;
        return $text;
    }
}

if (!function_exists('__')) {
    /**
     * @param array<string, scalar|null> $replace
     */
    function __(string $key, array $replace = []): string
    {
        $kernel = function_exists('app') ? app() : null;
        $text = $kernel instanceof \App\Core\Kernel ? $kernel->lang->get($key) : $key;
        foreach ($replace as $name => $value) {
            $text = str_replace('{' . $name . '}', (string) $value, $text);
        }

        return $text;
    }
}

if (!function_exists('format_date')) {
    function format_date(mixed $value, string $style = 'datetime'): string
    {
        return \App\Core\Format::date($value, $style);
    }
}

if (!function_exists('format_phone')) {
    function format_phone(?string $value): string
    {
        return \App\Core\Format::phone($value);
    }
}

if (!function_exists('status_code')) {
    /**
     * @param array<string, mixed> $row
     */
    function status_code(array $row): string
    {
        return \App\Modules\Tickets\Services\TicketStatus::codeOf($row);
    }
}

if (!function_exists('event_text')) {
    /**
     * @param array<string, mixed> $event
     */
    function event_text(array $event): string
    {
        $kernel = function_exists('app') ? app() : null;
        $lang = $kernel instanceof \App\Core\Kernel ? $kernel->lang : null;

        return (new \App\Modules\Tickets\Services\EventText($lang))->render($event);
    }
}
