<?php

declare(strict_types=1);

/**
 * Versioned MySQL migrations.
 *
 * Usage:
 *   php scripts/migrate.php [up|down|status] [--pretend] [--batch=N]
 *
 * up is the default (used by scripts/deploy.sh).
 * --pretend prints SQL and does not execute it.
 * down rolls back the latest batch. --batch=N must be that latest batch.
 * The baseline migration is not reversible and never drops existing data.
 */

$root = dirname(__DIR__);
require_once $root . '/app/Core/autoload.php';
require_once $root . '/config/database.php';

use App\Core\Migrator;

/**
 * @return array{command: string, pretend: bool, batch: ?int}
 */
function migrate_parse_args(array $argv): array
{
    $command = 'up';
    $pretend = false;
    $batch = null;

    $args = array_slice($argv, 1);
    for ($i = 0, $count = count($args); $i < $count; $i++) {
        $arg = $args[$i];
        if ($arg === '--pretend') {
            $pretend = true;
            continue;
        }
        if ($arg === '--batch') {
            $next = $args[++$i] ?? null;
            if ($next === null || !preg_match('/^\d+$/', $next)) {
                fwrite(STDERR, "ERRO: --batch requer um número inteiro.\n");
                exit(1);
            }
            $batch = (int) $next;
            continue;
        }
        if (preg_match('/^--batch=(\d+)$/', $arg, $match)) {
            $batch = (int) $match[1];
            continue;
        }
        if (str_starts_with($arg, '-')) {
            fwrite(STDERR, "ERRO: opção desconhecida: {$arg}\n");
            exit(1);
        }
        if (!in_array($arg, ['up', 'down', 'status'], true)) {
            fwrite(STDERR, "ERRO: comando desconhecido: {$arg}\n");
            fwrite(STDERR, "Uso: php scripts/migrate.php [up|down|status] [--pretend] [--batch=N]\n");
            exit(1);
        }
        $command = $arg;
    }

    return ['command' => $command, 'pretend' => $pretend, 'batch' => $batch];
}

try {
    $parsed = migrate_parse_args($argv);
    $pdo = db();
    $migrator = new Migrator($pdo, $root);

    if ($parsed['command'] === 'status') {
        $migrator->status();
        exit(0);
    }

    if ($parsed['command'] === 'down') {
        $migrator->down($parsed['batch'], $parsed['pretend']);
        exit(0);
    }

    $migrator->up($parsed['pretend']);
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage() . "\n");
    exit(1);
}
