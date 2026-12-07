<?php

declare(strict_types=1);

/**
 * PDO database connection factory.
 * MySQL 8 only.
 */

$config = require __DIR__ . '/config.php';

if (!function_exists('db')) {
    /**
     * Returns a shared PDO instance.
     *
     * @throws PDOException
     */
    function db(): PDO
    {
        static $pdo = null;

        if ($pdo instanceof PDO) {
            return $pdo;
        }

        $config = require __DIR__ . '/config.php';
        $db = $config['db'];
        $driver = strtolower((string) ($db['driver'] ?? 'mysql'));

        if ($driver !== 'mysql') {
            throw new RuntimeException('Apenas MySQL 8 é suportado. DB_DRIVER recebido: ' . $driver);
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'],
            $db['port'],
            $db['database'],
            $db['charset']
        );

        $pdo = new PDO($dsn, (string) $db['username'], (string) $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");

        return $pdo;
    }
}

if (!function_exists('dbConnectWithoutDatabase')) {
    /**
     * MySQL-only helper: connect without selecting a database (for bootstrap/create).
     *
     * @throws PDOException
     */
    function dbConnectWithoutDatabase(): PDO
    {
        $config = require __DIR__ . '/config.php';
        $db = $config['db'];

        $dsn = sprintf(
            'mysql:host=%s;port=%d;charset=%s',
            $db['host'],
            $db['port'],
            $db['charset']
        );

        return new PDO($dsn, (string) $db['username'], (string) $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
}

return $config;
