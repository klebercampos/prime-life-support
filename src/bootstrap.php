<?php

declare(strict_types=1);

/**
 * Minimal PSR-4 style autoloader for App\* classes.
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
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

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = dirname(__DIR__) . '/src/' . str_replace('\\', '/', $relative) . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});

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
        if (session_status() !== PHP_SESSION_ACTIVE) {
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
        if (session_status() !== PHP_SESSION_ACTIVE) {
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
