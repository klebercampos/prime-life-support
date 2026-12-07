<?php

declare(strict_types=1);

namespace App\Core;

use InvalidArgumentException;
use PDO;

/**
 * Key/value settings and feature flags stored in the `settings` table.
 */
final class Settings
{
    private static ?PDO $connection = null;

    public static function setConnection(?PDO $pdo): void
    {
        self::$connection = $pdo;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        self::assertKey($key);
        $stmt = self::pdo()->prepare('SELECT `value` FROM settings WHERE `key` = :k LIMIT 1');
        $stmt->execute(['k' => $key]);
        $value = $stmt->fetchColumn();
        if ($value === false) {
            return $default;
        }

        return (string) $value;
    }

    public static function set(string $key, string $value): void
    {
        self::assertKey($key);
        if (strlen($value) > 65535) {
            throw new InvalidArgumentException('Settings value is too long');
        }

        $stmt = self::pdo()->prepare(
            'INSERT INTO settings (`key`, `value`)
             VALUES (:k, :v) AS new_row
             ON DUPLICATE KEY UPDATE `value` = new_row.`value`'
        );
        $stmt->execute([
            'k' => $key,
            'v' => $value,
        ]);
    }

    private static function pdo(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        if (!function_exists('db')) {
            require_once dirname(__DIR__, 2) . '/config/database.php';
        }

        return db();
    }

    private static function assertKey(string $key): void
    {
        if (!preg_match('/^[A-Za-z0-9._:-]{1,191}$/', $key)) {
            throw new InvalidArgumentException('Invalid settings key');
        }
    }
}
