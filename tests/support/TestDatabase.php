<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Migrator;
use App\Core\Settings;
use PDO;
use RuntimeException;

/**
 * Isolated MySQL database for PHPUnit (never the app database).
 */
final class TestDatabase
{
    public const NAME = 'prime_support_test';

    private static bool $ready = false;

    private static ?PDO $pdo = null;

    private static string $root = '';

    public static function boot(string $root): void
    {
        if (self::$ready) {
            return;
        }

        self::$root = $root;
        $envDatabase = self::envDatabaseName($root);
        if ($envDatabase === self::NAME) {
            throw new RuntimeException(
                'Recusa: DB_DATABASE no .env não pode ser ' . self::NAME . '.'
            );
        }

        $config = require $root . '/config/config.php';

        $server = self::serverPdo($config);
        $server->exec(
            'CREATE DATABASE IF NOT EXISTS `' . self::NAME . '`
             CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );

        $pdo = self::connect($config, self::NAME);
        $pdo->exec("SET time_zone = '+00:00'");

        $migrator = new Migrator($pdo, $root);
        $migrator->up();

        Settings::setConnection($pdo);
        self::$pdo = $pdo;
        self::$ready = true;
    }

    public static function pdo(): PDO
    {
        if (!self::$ready || !(self::$pdo instanceof PDO)) {
            throw new RuntimeException('TestDatabase não inicializado.');
        }

        return self::$pdo;
    }

    public static function root(): string
    {
        return self::$root;
    }

    /**
     * Truncate business tables between integration tests. Keeps schema_migrations.
     */
    public static function resetData(): void
    {
        $pdo = self::pdo();
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $tables = $pdo->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_TYPE = 'BASE TABLE'
               AND TABLE_NAME NOT IN ('schema_migrations', 'settings')"
        )->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tables as $table) {
            $name = (string) $table;
            if ($name === '') {
                continue;
            }
            $pdo->exec('TRUNCATE TABLE `' . str_replace('`', '``', $name) . '`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        if ($pdo->query(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'rma_number_sequence'"
        )->fetchColumn()) {
            $pdo->exec('INSERT IGNORE INTO `rma_number_sequence` (`id`, `last_number`) VALUES (1, 1000)');
            $pdo->exec('UPDATE `rma_number_sequence` SET `last_number` = 1000 WHERE `id` = 1');
        }
    }

    private static function envDatabaseName(string $root): string
    {
        $path = $root . DIRECTORY_SEPARATOR . '.env';
        if (!is_file($path)) {
            return 'prime_support';
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            if (trim($key) !== 'DB_DATABASE') {
                continue;
            }
            $value = trim($value);
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"'))
                || (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            return $value;
        }

        return 'prime_support';
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function serverPdo(array $config): PDO
    {
        $db = $config['db'];
        $dsn = sprintf(
            'mysql:host=%s;port=%d;charset=%s',
            $db['host'],
            (int) $db['port'],
            $db['charset']
        );

        return new PDO($dsn, (string) $db['username'], (string) $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function connect(array $config, string $database): PDO
    {
        $db = $config['db'];
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'],
            (int) $db['port'],
            $database,
            $db['charset']
        );

        return new PDO($dsn, (string) $db['username'], (string) $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}
