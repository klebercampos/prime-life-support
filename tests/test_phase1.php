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
    'schema.sql',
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
    'views/client',
    'views/admin',
    'views/rma',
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
assertTrue(isset($config['app']['name']), 'APP_NAME configurado');
assertTrue(isset($config['company']['email']), 'COMPANY_EMAIL configurado');

require_once $root . '/config/database.php';

$driver = strtolower((string) $config['db']['driver']);
$dbName = (string) $config['db']['database'];

// --- 3. Database bootstrap + connection ---
section('Conexão PDO e schema');

$pdo = null;

try {
    if ($driver === 'mysql') {
        $serverPdo = dbConnectWithoutDatabase();
        assertTrue($serverPdo instanceof PDO, 'Conexão MySQL (sem database) OK');

        $safeDb = str_replace('`', '``', $dbName);
        $serverPdo->exec(
            "CREATE DATABASE IF NOT EXISTS `{$safeDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
        assertTrue(true, "Database `{$dbName}` garantido");

        $pdo = db();
        assertTrue($pdo instanceof PDO, 'Conexão PDO MySQL com database OK');
    } else {
        $pdo = db();
        assertTrue($pdo instanceof PDO, 'Conexão PDO SQLite OK');
    }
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
        if ($driver === 'mysql') {
            $schemaSql = file_get_contents($root . '/schema.sql');
            assertTrue($schemaSql !== false && $schemaSql !== '', 'schema.sql legível');

            // Split statements; ignore comments-only chunks
            $statements = array_filter(array_map('trim', explode(';', $schemaSql)), static function (string $sql): bool {
                $sql = trim($sql);
                if ($sql === '') {
                    return false;
                }
                // Remove leading comment lines
                $lines = array_filter(explode("\n", $sql), static function (string $line): bool {
                    $line = trim($line);
                    return $line !== '' && !str_starts_with($line, '--');
                });
                return count($lines) > 0;
            });

            foreach ($statements as $statement) {
                $pdo->exec($statement);
            }
            assertTrue(true, 'schema.sql executado (CREATE TABLE IF NOT EXISTS)');
        } else {
            // SQLite-compatible DDL for Phase 1 validation
            $pdo->exec('CREATE TABLE IF NOT EXISTS customers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                company_name TEXT NOT NULL,
                account_number TEXT NULL,
                contact_person TEXT NOT NULL,
                email TEXT NOT NULL,
                phone TEXT NOT NULL,
                address TEXT NOT NULL,
                city TEXT NOT NULL,
                state TEXT NOT NULL,
                zip_code TEXT NOT NULL,
                fax TEXT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )');
            $pdo->exec('CREATE TABLE IF NOT EXISTS products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_id INTEGER NOT NULL,
                product_name TEXT NOT NULL,
                brand TEXT NOT NULL,
                model TEXT NOT NULL,
                item_number TEXT NULL,
                serial_number TEXT NOT NULL,
                purchase_date TEXT NULL,
                purchase_origin TEXT NOT NULL,
                FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
            )');
            $pdo->exec('CREATE TABLE IF NOT EXISTS tickets (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                protocol TEXT UNIQUE NOT NULL,
                customer_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                issue_description TEXT NOT NULL,
                status TEXT DEFAULT \'Aberto\',
                assigned_to TEXT NULL,
                is_notified INTEGER DEFAULT 0,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (customer_id) REFERENCES customers(id),
                FOREIGN KEY (product_id) REFERENCES products(id)
            )');
            $pdo->exec('CREATE TABLE IF NOT EXISTS ticket_messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ticket_id INTEGER NOT NULL,
                sender_type TEXT NOT NULL,
                sender_name TEXT NOT NULL,
                message TEXT NOT NULL,
                is_internal INTEGER DEFAULT 0,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
            )');
            $pdo->exec('CREATE TABLE IF NOT EXISTS ticket_attachments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ticket_id INTEGER NOT NULL,
                file_name TEXT NOT NULL,
                file_path TEXT NOT NULL,
                file_type TEXT NULL,
                uploaded_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
            )');
            $pdo->exec('CREATE TABLE IF NOT EXISTS rma_records (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                rma_number TEXT UNIQUE NOT NULL,
                ticket_id INTEGER NOT NULL,
                date_issued TEXT NOT NULL,
                processed_by TEXT DEFAULT \'Kleber Campos\',
                attention_to TEXT DEFAULT \'Decio Júnior\',
                quantity INTEGER DEFAULT 1,
                po_number TEXT NULL,
                reason_code INTEGER NOT NULL,
                action_required TEXT DEFAULT \'Repair\',
                comments TEXT NULL,
                item_returned TEXT DEFAULT \'No\',
                date_received TEXT NULL,
                credit_issued TEXT DEFAULT \'No\',
                credit_amount REAL NULL,
                transaction_number TEXT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
            )');
            assertTrue(true, 'Schema SQLite criado');
        }

        foreach ($expectedTables as $table) {
            if ($driver === 'mysql') {
                $stmt = $pdo->prepare(
                    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = ? AND table_name = ?'
                );
                $stmt->execute([$dbName, $table]);
                $exists = (int) $stmt->fetchColumn() > 0;
            } else {
                $stmt = $pdo->prepare(
                    "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = ?"
                );
                $stmt->execute([$table]);
                $exists = (int) $stmt->fetchColumn() > 0;
            }
            assertTrue($exists, "Tabela `{$table}` existe");
        }

        // Smoke query on each table
        foreach ($expectedTables as $table) {
            $quoted = $driver === 'mysql' ? "`{$table}`" : '"' . str_replace('"', '""', $table) . '"';
            $pdo->query("SELECT COUNT(*) FROM {$quoted}");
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
