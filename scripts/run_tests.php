<?php

declare(strict_types=1);

/**
 * Single entry point for the automated suite.
 *
 * Usage:
 *   php scripts/run_tests.php
 *   php scripts/run_tests.php --php-only
 *   php scripts/run_tests.php --e2e-only
 */

$root = dirname(__DIR__);
$phpOnly = in_array('--php-only', $argv, true);
$e2eOnly = in_array('--e2e-only', $argv, true);

$phpBinary = PHP_BINARY;
$composerPhpunit = $root . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'phpunit';
if (PHP_OS_FAMILY === 'Windows') {
    $composerPhpunit .= '.bat';
}

function run_cmd(string $command, string $cwd, ?array $env = null): int
{
    echo "\n> {$command}\n";
    $descriptors = [
        0 => STDIN,
        1 => STDOUT,
        2 => STDERR,
    ];
    $proc = proc_open($command, $descriptors, $pipes, $cwd, $env);
    if (!is_resource($proc)) {
        fwrite(STDERR, "Falha ao iniciar: {$command}\n");
        return 1;
    }

    return proc_close($proc);
}

function which_node(string $root): ?string
{
    $candidates = [
        'C:\\laragon\\bin\\nodejs\\node-v22\\node.exe',
        'C:\\laragon\\bin\\nodejs\\node.exe',
        'node',
    ];
    foreach ($candidates as $bin) {
        if ($bin === 'node') {
            $out = [];
            $code = 0;
            exec('node -v 2>&1', $out, $code);
            if ($code === 0) {
                return 'node';
            }
            continue;
        }
        if (is_file($bin)) {
            return $bin;
        }
    }

    return null;
}

$exit = 0;

if (!$e2eOnly) {
    if (!is_file($root . '/vendor/autoload.php')) {
        $composerPhar = 'C:\\laragon\\bin\\composer\\composer.phar';
        if (is_file($composerPhar) && !extension_loaded('zip')) {
            $tmpIni = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'php-composer-zip.ini';
            $extDir = ini_get('extension_dir') ?: '';
            file_put_contents(
                $tmpIni,
                "extension_dir={$extDir}\nextension=zip\nextension=openssl\nextension=mbstring\n"
            );
            $exit = run_cmd(
                escapeshellarg($phpBinary) . ' -c ' . escapeshellarg($tmpIni)
                . ' ' . escapeshellarg($composerPhar) . ' install --no-interaction --prefer-dist',
                $root
            );
        } else {
            $composer = is_file('C:\\laragon\\bin\\composer\\composer.bat')
                ? 'C:\\laragon\\bin\\composer\\composer.bat'
                : 'composer';
            $exit = run_cmd(escapeshellarg($composer) . ' install --no-interaction', $root);
        }
        if ($exit !== 0) {
            exit($exit);
        }
    }

    $phpunit = is_file($composerPhpunit)
        ? escapeshellarg($composerPhpunit)
        : escapeshellarg($phpBinary) . ' ' . escapeshellarg($root . '/vendor/phpunit/phpunit/phpunit');
    $exit = run_cmd($phpunit, $root);
    if ($exit !== 0) {
        fwrite(STDERR, "\nPHPUnit falhou.\n");
        exit($exit);
    }
}

if (!$phpOnly) {
    $node = which_node($root);
    if ($node === null) {
        if ($e2eOnly) {
            fwrite(STDERR, "Node.js não encontrado para Playwright.\n");
            exit(1);
        }
        echo "\n[aviso] Node.js ausente — E2E Playwright ignorado. Instale Node e rode: php scripts/run_tests.php --e2e-only\n";
        exit(0);
    }

    if (!is_dir($root . '/node_modules')) {
        $npm = $node === 'node' ? 'npm' : (dirname($node) . DIRECTORY_SEPARATOR . 'npm.cmd');
        $exit = run_cmd(escapeshellarg($npm) . ' install --no-fund --no-audit', $root);
        if ($exit !== 0) {
            exit($exit);
        }
        $npx = $node === 'node' ? 'npx' : (dirname($node) . DIRECTORY_SEPARATOR . 'npx.cmd');
        $exit = run_cmd(escapeshellarg($npx) . ' playwright install chromium', $root);
        if ($exit !== 0) {
            exit($exit);
        }
    }

    // Seed fixtures into the test database used by the local/CI server.
    $exit = run_cmd(
        escapeshellarg($phpBinary) . ' ' . escapeshellarg($root . '/scripts/seed_e2e.php'),
        $root
    );
    if ($exit !== 0) {
        exit($exit);
    }

    $host = getenv('E2E_HOST') ?: '127.0.0.1';
    $port = getenv('E2E_PORT') ?: '8765';
    $baseUrl = getenv('E2E_BASE_URL') ?: ('http://' . $host . ':' . $port);

    $serverCmd = escapeshellarg($phpBinary)
        . ' -S ' . escapeshellarg($host . ':' . $port)
        . ' -t ' . escapeshellarg($root . '/public');

    $env = $_ENV;
    $env['DB_DATABASE'] = 'prime_support_test';
    $env['APP_ENV'] = 'testing';
    $env['MAIL_DRIVER'] = 'log';
    $env['NOTIFICATIONS_PROCESS_AFTER_ENQUEUE'] = 'false';

    $logDir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0770, true);
    }

    $fullEnv = array_merge(getenv() ?: [], $env);
    echo "\n> {$serverCmd}\n";
    $server = proc_open($serverCmd, [
        0 => ['pipe', 'r'],
        1 => ['file', $logDir . DIRECTORY_SEPARATOR . 'e2e-server.out.log', 'w'],
        2 => ['file', $logDir . DIRECTORY_SEPARATOR . 'e2e-server.err.log', 'w'],
    ], $pipes, $root, $fullEnv);

    if (!is_resource($server)) {
        fwrite(STDERR, "Não foi possível subir o servidor embutido.\n");
        exit(1);
    }

    usleep(500_000);
    $npx = $node === 'node' ? 'npx' : (dirname($node) . DIRECTORY_SEPARATOR . 'npx.cmd');
    $playEnv = $env;
    $playEnv['E2E_BASE_URL'] = $baseUrl;
    $exit = run_cmd(escapeshellarg($npx) . ' playwright test', $root, $playEnv);

    proc_terminate($server);
    proc_close($server);

    if ($exit !== 0) {
        fwrite(STDERR, "\nPlaywright falhou.\n");
        exit($exit);
    }
}

echo "\nTodos os testes passaram.\n";
exit(0);
