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
        'debug' => (bool) env('APP_DEBUG', true),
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
        'sqlite_path' => env('DB_SQLITE_PATH', 'storage/database.sqlite'),
        'charset' => 'utf8mb4',
    ],
    'mail' => [
        'host' => env('MAIL_HOST', ''),
        'port' => (int) env('MAIL_PORT', 587),
        'username' => env('MAIL_USERNAME', ''),
        'password' => env('MAIL_PASSWORD', ''),
        'encryption' => env('MAIL_ENCRYPTION', 'tls'),
        'from_address' => env('MAIL_FROM_ADDRESS', 'support@primelifescience.com'),
        'from_name' => env('MAIL_FROM_NAME', 'Prime Life Science Support'),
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
        'login_max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
        'login_window_seconds' => (int) env('LOGIN_WINDOW_SECONDS', 900),
        'ticket_access_ttl' => (int) env('TICKET_ACCESS_TTL', 14400),
        'invite_ttl' => (int) env('INVITE_TTL', 2592000),
    ],
];
