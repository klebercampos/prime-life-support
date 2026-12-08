<?php

declare(strict_types=1);

/**
 * Global application configuration.
 * Loads .env from project root when present.
 */

$rootPath = dirname(__DIR__);

if (!function_exists('loadEnvFile')) {
    function loadEnvFile(string $path): void
    {
        if (!is_file($path)) {
            return;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (!str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            if ($key !== '' && getenv($key) === false) {
                putenv("{$key}={$value}");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }

        return match (strtolower((string) $value)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            default => $value,
        };
    }
}

loadEnvFile($rootPath . DIRECTORY_SEPARATOR . '.env');

return [
    'app' => [
        'name' => env('APP_NAME', 'Prime Life Science Support'),
        'url' => env('APP_URL', 'http://prime-support.test'),
        'env' => env('APP_ENV', 'local'),
        'debug' => (bool) env('APP_DEBUG', false),

        'locale' => env('APP_LOCALE', 'pt-BR'),
        'root_path' => $rootPath,
    ],
    'db' => [
        'driver' => env('DB_DRIVER', 'mysql'),
        'host' => env('DB_HOST', '127.0.0.1'),
        'port' => (int) env('DB_PORT', 3306),
        'database' => env('DB_DATABASE', 'prime_support'),
        'username' => env('DB_USERNAME', 'root'),
        'password' => env('DB_PASSWORD', ''),
        'charset' => 'utf8mb4',
    ],
    'mail' => [
        // brevo (default, existing setups) | smtp (authenticated TLS) | log
        'driver' => env('MAIL_DRIVER', 'brevo'),
        'host' => env('MAIL_HOST', ''),
        'port' => (int) env('MAIL_PORT', 587),
        'username' => env('MAIL_USERNAME', ''),
        'password' => env('MAIL_PASSWORD', ''),
        'encryption' => env('MAIL_ENCRYPTION', 'tls'),
        'from_address' => env('MAIL_FROM_ADDRESS', 'support@primelifescience.com'),
        'from_name' => env('MAIL_FROM_NAME', 'Prime Life Science Support'),
        'reply_to' => env('MAIL_REPLY_TO', env('MAIL_FROM_ADDRESS', 'support@primelifescience.com')),
        'timeout' => (int) env('MAIL_TIMEOUT', 20),
        // When SMTP fails: keep a copy in storage/mail_log and optionally count as success.
        'accept_log_fallback_as_success' => (bool) env('MAIL_ACCEPT_LOG_FALLBACK', false),
        'allow_mail_fallback' => (bool) env('MAIL_ALLOW_PHP_MAIL', false),
        'force_local_log' => (bool) env('MAIL_FORCE_LOCAL_LOG', false),
    ],
    'notifications' => [
        'enabled' => (bool) env('NOTIFICATIONS_ENABLED', true),
        'max_attempts' => (int) env('NOTIFICATIONS_MAX_ATTEMPTS', 5),
        'batch_size' => (int) env('NOTIFICATIONS_BATCH_SIZE', 25),
        // Process the enqueued item immediately in-request (still non-blocking for DB commit callers).
        'process_after_enqueue' => (bool) env('NOTIFICATIONS_PROCESS_AFTER_ENQUEUE', true),
        // Homologation (prefer Settings / app_settings; env is bootstrap fallback).
        'homologation_mode' => (bool) env('MAIL_HOMOLOGATION_MODE', false),
        'homologation_recipients' => env('MAIL_HOMOLOGATION_RECIPIENTS', ''),
        'access_rate_max' => (int) env('NOTIFICATIONS_ACCESS_RATE_MAX', 5),
        'access_rate_window' => (int) env('NOTIFICATIONS_ACCESS_RATE_WINDOW', 3600),
    ],
    'company' => [
        'name' => env('COMPANY_NAME', 'Prime Life Science Corp.'),
        'website' => env('COMPANY_WEBSITE', 'www.primelifescience.com'),
        'email' => env('COMPANY_EMAIL', 'support@primelifescience.com'),
        'phone' => env('COMPANY_PHONE', '346 6260672'),
        'attention' => env('COMPANY_ATTENTION', 'Decio Júnior'),
        'address' => env('COMPANY_ADDRESS', '5550 Glades Rd, Boca Raton, FL 33431, Suite 300'),
        'rma_processed_by' => env('RMA_PROCESSED_BY', 'Kleber Campos'),
    ],
    'security' => [
        'session_lifetime' => (int) env('SESSION_LIFETIME', 7200),
        // auto | true | false — auto follows HTTPS / X-Forwarded-Proto
        'session_secure' => env('SESSION_SECURE', 'auto'),
        'login_max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'login_window_seconds' => (int) env('LOGIN_WINDOW_SECONDS', 900),
        'password_reset_ttl' => (int) env('PASSWORD_RESET_TTL', 1800),
        'ticket_access_ttl' => (int) env('TICKET_ACCESS_TTL', 14400),
        'invite_ttl' => (int) env('INVITE_TTL', 2592000),
    ],
];

