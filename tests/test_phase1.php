<?php

declare(strict_types=1);

/**
 * FASE 1 — Validation script
 * Checks: .env/config load, PDO connection, schema tables, i18n assets.
 *
 * Usage (Laragon):
 *   C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe tests/test_phase1.php
 */

$root = dirname(__DIR__);
$passed = 0;
$failed = 0;
$errors = [];

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed, $errors;
    if ($condition) {
        echo "[PASS] {$label}\n";
        $passed++;
    } else {
        echo "[FAIL] {$label}\n";
        $failed++;
        $errors[] = $label;
    }
}

function section(string $title): void
{
    echo "\n=== {$title} ===\n";
}

echo "Prime Life Science Support — FASE 1 Test\n";
echo str_repeat('-', 48) . "\n";

// --- 1. Structure ---
section('Estrutura de pastas e arquivos');

$requiredPaths = [
    'config/config.php',
    'config/database.php',
    'scripts/migrate.php',
    'app/Core/Migrator.php',
    'database/schema.snapshot.sql',
    '.env.example',
    '.env',
    'public/index.php',
    'public/js/i18n.js',
    'public/css/app.css',
    'public/uploads',
    'views/layout/header.php',
    'views/layout/footer.php',
    'src/Controllers',
    'src/Models',
    'src/Helpers',
    'app/Modules/Portal/Views',
    'app/Modules/Tickets/Views',
    'app/Modules/Rma/Views',
    'tests',
    'storage',
];

foreach ($requiredPaths as $rel) {
    $full = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    assertTrue(file_exists($full), "Existe: {$rel}");
}

// --- 2. Config ---
section('Configuração');

$config = require $root . '/config/config.php';
assertTrue(is_array($config), 'config.php retorna array');
assertTrue(isset($config['db']['driver']), 'DB_DRIVER configurado');
assertTrue(strtolower((string) $config['db']['driver']) === 'mysql', 'DB_DRIVER é mysql');
assertTrue(!isset($config['db']['sqlite_path']), 'Configuração não declara SQLite');
assertTrue(isset($config['app']['name']), 'APP_NAME configurado');
assertTrue(isset($config['company']['email']), 'COMPANY_EMAIL configurado');

require_once $root . '/config/database.php';

$driver = strtolower((string) $config['db']['driver']);
$dbName = (string) $config['db']['database'];

// --- 3. Database bootstrap + connection ---
section('Conexão PDO e schema');

$pdo = null;

try {
    if ($driver !== 'mysql') {
        throw new RuntimeException('Apenas MySQL 8 é suportado');
    }
    $serverPdo = dbConnectWithoutDatabase();
    assertTrue($serverPdo instanceof PDO, 'Conexão MySQL (sem database) OK');

    $safeDb = str_replace('`', '``', $dbName);
    $serverPdo->exec(
        "CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    );
    assertTrue(true, "Database `{$dbName}` garantido");

    $pdo = db();
    assertTrue($pdo instanceof PDO, 'Conexão PDO MySQL com database OK');
} catch (Throwable $e) {
    assertTrue(false, 'Conexão PDO: ' . $e->getMessage());
}

$expectedTables = [
    'customers',
    'products',
    'tickets',
    'ticket_messages',
    'ticket_attachments',
    'rma_records',
];

if ($pdo instanceof PDO) {
    try {
        $snapshot = file_get_contents($root . '/database/schema.snapshot.sql');
        assertTrue(is_string($snapshot) && str_contains($snapshot, 'CREATE TABLE'), 'schema.snapshot.sql é um snapshot gerado');
        assertTrue(!str_contains((string) file_get_contents($root . '/schema.sql'), 'CREATE TABLE'), 'schema.sql não é mais a fonte de verdade');

        foreach ($expectedTables as $table) {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_name = ?'
            );
            $stmt->execute([$dbName, $table]);
            $exists = (int) $stmt->fetchColumn() > 0;
            assertTrue($exists, "Tabela `{$table}` existe");
        }

        foreach ($expectedTables as $table) {
            $pdo->query('SELECT COUNT(*) FROM `' . str_replace('`', '``', $table) . '`');
            assertTrue(true, "SELECT em `{$table}` OK");
        }
    } catch (Throwable $e) {
        assertTrue(false, 'Criação/validação de tabelas: ' . $e->getMessage());
    }
}

// --- 4. i18n ---
section('i18n (pt-BR / en-US)');

$i18nPath = $root . '/public/js/i18n.js';
$i18n = is_file($i18nPath) ? (string) file_get_contents($i18nPath) : '';
assertTrue(str_contains($i18n, "'pt-BR'"), 'i18n.js contém dicionário pt-BR');
assertTrue(str_contains($i18n, "'en-US'"), 'i18n.js contém dicionário en-US');
assertTrue(str_contains($i18n, 'localStorage'), 'i18n.js persiste em localStorage');
assertTrue(str_contains($i18n, 'pls_lang') || str_contains($i18n, 'document.cookie'), 'i18n.js persiste em cookie');
assertTrue(str_contains($i18n, 'data-i18n') || str_contains($i18n, 'applyTranslations'), 'i18n.js aplica traduções');

$header = (string) file_get_contents($root . '/views/layout/header.php');
$footer = (string) file_get_contents($root . '/views/layout/footer.php');
assertTrue(str_contains($header, 'data-set-lang="pt-BR"'), 'header.php tem seletor pt-BR');
assertTrue(str_contains($header, 'data-set-lang="en-US"'), 'header.php tem seletor en-US');
assertTrue(str_contains($header, 'i18n.js'), 'header.php carrega i18n.js');
assertTrue(str_contains($footer, 'data-i18n="footer.rights"'), 'footer.php usa data-i18n');

// --- Summary ---
section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";

if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nFASE 1: FALHOU\n";
    exit(1);
}

echo "\nFASE 1: OK — estrutura, banco e i18n validados.\n";
exit(0);
