<?php

declare(strict_types=1);

/**
 * Writes database/schema.snapshot.sql from the current MySQL catalog.
 * The file is a read-only consultation snapshot. Migrations remain the source of truth.
 *
 * Usage:
 *   php scripts/schema_snapshot.php [--database=name]
 */

$root = dirname(__DIR__);
require_once $root . '/app/Core/autoload.php';
require_once $root . '/config/database.php';

use App\Core\SchemaSnapshot;

$database = null;
foreach (array_slice($argv, 1) as $arg) {
    if (preg_match('/^--database=([A-Za-z0-9_]+)$/', $arg, $match)) {
        $database = $match[1];
        continue;
    }
    fwrite(STDERR, "ERRO: opção desconhecida: {$arg}\n");
    exit(1);
}

try {
    if ($database === null) {
        $pdo = db();
    } else {
        $config = app_config_for_snapshot();
        $db = $config['db'];
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $db['host'],
            $db['port'],
            $database,
            $db['charset']
        );
        $pdo = new PDO($dsn, (string) $db['username'], (string) $db['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    $path = $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.snapshot.sql';
    (new SchemaSnapshot())->write($pdo, $path);
    echo "Snapshot gravado em database/schema.snapshot.sql\n";
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage() . "\n");
    exit(1);
}

/**
 * @return array<string, mixed>
 */
function app_config_for_snapshot(): array
{
    $config = require dirname(__DIR__) . '/config/config.php';
    if (!is_array($config)) {
        throw new RuntimeException('config.php não retornou array');
    }

    return $config;
}
