<?php

declare(strict_types=1);

/**
 * Migrations: banco novo, banco existente, down e idempotência.
 *
 * Usa um database isolado (prime_support_migtest). Não altera o database da aplicação.
 *
 * Usage:
 *   C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe tests/test_migrations.php
 */

$root = dirname(__DIR__);
require_once $root . '/app/Core/autoload.php';
require_once $root . '/config/database.php';

use App\Core\Migrator;
use App\Core\SchemaSnapshot;
use App\Core\Settings;
use App\Core\ValueSet;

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

function dataType(PDO $pdo, string $table, string $column): ?string
{
    $stmt = $pdo->prepare(
        'SELECT DATA_TYPE FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    $value = $stmt->fetchColumn();

    return $value === false ? null : strtolower((string) $value);
}

function tableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);

    return (int) $stmt->fetchColumn() > 0;
}

function showCreate(PDO $pdo, string $table): string
{
    $row = $pdo->query('SHOW CREATE TABLE `' . $table . '`')->fetch(PDO::FETCH_ASSOC);

    return (string) ($row['Create Table'] ?? '');
}

/**
 * @param array<string, mixed> $config
 */
function connectDatabase(array $config, string $database): PDO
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

function scalar(PDO $pdo, string $sql): string
{
    $value = $pdo->query($sql)->fetchColumn();

    return $value === false || $value === null ? '' : (string) $value;
}

echo "Prime Life Science Support — Migrations\n";
echo str_repeat('-', 48) . "\n";

$config = require $root . '/config/config.php';
$appDatabase = (string) $config['db']['database'];
$testDatabase = 'prime_support_migtest';

if ($testDatabase === $appDatabase) {
    fwrite(STDERR, "Recusa: o database de teste coincide com o da aplicação.\n");
    exit(1);
}

$server = dbConnectWithoutDatabase();
$pdo = null;

try {
    section('Valor permitido e settings (catálogo)');
    $threw = false;
    try {
        ValueSet::assert('ticket_status', 'not-a-status');
    } catch (RuntimeException) {
        $threw = true;
    }
    assertTrue($threw, 'ValueSet rejeita status desconhecido');
    assertTrue(ValueSet::allows('user_role', 'admin'), 'ValueSet aceita papel admin');
    assertTrue(ValueSet::values('yes_no') === ['Yes', 'No'], 'ValueSet yes/no');

    section('Banco novo');
    $server->exec('DROP DATABASE IF EXISTS `' . $testDatabase . '`');
    $server->exec(
        'CREATE DATABASE `' . $testDatabase . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
    );
    $pdo = connectDatabase($config, $testDatabase);
    Settings::setConnection($pdo);

    $expectedMigrations = count(glob($root . '/database/migrations/*.php') ?: [])
        + count(glob($root . '/app/Modules/*/migrations/*.php') ?: []);

    $pretend = new Migrator($pdo, $root);
    $preview = $pretend->up(true);
    assertTrue(count($preview) === $expectedMigrations, 'Pretend lista as ' . $expectedMigrations . ' migrations');
    assertTrue($preview[0]['action'] === 'pretend', 'Pretend executaria a baseline em banco vazio');
    assertTrue(!tableExists($pdo, 'customers'), 'Pretend não cria tabelas');
    assertTrue(!tableExists($pdo, 'schema_migrations'), 'Pretend não cria schema_migrations');
    $previewSql = implode("\n", $pretend->lines());
    assertTrue(str_contains($previewSql, 'CREATE TABLE IF NOT EXISTS `customers`'), 'Pretend imprime o CREATE da baseline');
    assertTrue(str_contains($previewSql, 'CREATE TABLE IF NOT EXISTS settings'), 'Pretend imprime settings');
    assertTrue(str_contains($previewSql, 'ALTER TABLE `tickets` MODIFY `status` VARCHAR(64)'), 'Pretend imprime o expand de status');
    assertTrue(str_contains($previewSql, 'rate_limits') || str_contains($previewSql, 'audit_log'), 'Pretend imprime security hardening');

    $migrator = new Migrator($pdo, $root);
    $applied = $migrator->up();
    assertTrue(count($applied) === $expectedMigrations, 'up em banco novo aplica ' . $expectedMigrations . ' migrations');
    assertTrue($applied[0]['action'] === 'executed' && $applied[0]['batch'] === 1, 'Baseline executada no lote 1');
    assertTrue(
        $applied[1]['batch'] === 2 && $applied[2]['batch'] === 2 && $applied[3]['batch'] === 2 && $applied[4]['batch'] === 2,
        'Settings, expand, security e status compartilham o lote 2'
    );
    assertTrue(tableExists($pdo, 'tickets') && tableExists($pdo, 'settings') && tableExists($pdo, 'schema_migrations'), 'up cria o schema, settings e o controle');
    assertTrue(tableExists($pdo, 'rate_limits') && tableExists($pdo, 'audit_log'), 'up cria rate_limits e audit_log');
    assertTrue(dataType($pdo, 'tickets', 'status') === 'varchar', 'status do ticket virou VARCHAR');
    assertTrue(dataType($pdo, 'users', 'role') === 'varchar', 'papel do usuário virou VARCHAR');
    assertTrue(dataType($pdo, 'customers', 'company_name') === 'varchar', 'Coluna que já era VARCHAR permanece');

    $snapshotPath = $root . '/database/schema.snapshot.sql';
    (new SchemaSnapshot())->write($pdo, $snapshotPath);
    $snapshot = (string) file_get_contents($snapshotPath);
    assertTrue(str_contains($snapshot, 'Read-only snapshot'), 'Snapshot declara que é somente leitura');
    assertTrue(str_contains($snapshot, 'CREATE TABLE `settings`'), 'Snapshot inclui settings');
    assertTrue(!str_contains($snapshot, 'enum('), 'Snapshot não contém ENUM');

    $again = $migrator->up();
    assertTrue($again === [], 'Segundo up é idempotente');
    assertTrue(
        (int) scalar($pdo, 'SELECT COUNT(*) FROM schema_migrations') === $expectedMigrations,
        'Idempotência não duplica schema_migrations'
    );

    $pdo->exec(
        "INSERT INTO customers (company_name, contact_person, email, phone, address, city, state, zip_code)
         VALUES ('Baseline Co', 'Ana', 'ana@example.com', '555', 'Rua 1', 'Cidade', 'ST', '00000')"
    );
    $customerId = (int) $pdo->lastInsertId();
    $pdo->exec(
        "INSERT INTO products (customer_id, product_name, brand, model, serial_number, purchase_origin)
         VALUES ({$customerId}, 'Kit', 'Prime', 'M1', 'SN-1', 'direct')"
    );
    $productId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        'INSERT INTO users (name, email, password_hash, role) VALUES (:name, :email, :hash, :role)'
    )->execute([
        'name' => 'Mig Test',
        'email' => 'mig-test@example.com',
        'hash' => 'not-a-real-hash',
        'role' => 'admin',
    ]);
    $pdo->prepare(
        'INSERT INTO tickets (protocol, customer_id, product_id, issue_description, status)
         VALUES (:protocol, :customer, :product, :issue, :status)'
    )->execute([
        'protocol' => 'MIG-KEEP-1',
        'customer' => $customerId,
        'product' => $productId,
        'issue' => 'Falha no ciclo',
        'status' => 'Em Análise',
    ]);
    Settings::set('module.rma.enabled', '1');
    assertTrue(Settings::get('module.rma.enabled') === '1', 'Settings::set/get grava a flag');
    assertTrue(Settings::get('feature.missing', 'off') === 'off', 'Settings::get devolve o padrão');

    $pdo->exec("UPDATE users SET role = 'not-a-role' WHERE email = 'mig-test@example.com'");
    $refused = false;
    try {
        $migrator->down();
    } catch (RuntimeException $e) {
        $refused = str_contains($e->getMessage(), 'Nenhum dado foi apagado');
    }
    assertTrue($refused, 'down recusa estreitar ENUM quando há valor fora da lista');
    assertTrue(scalar($pdo, "SELECT role FROM users WHERE email = 'mig-test@example.com'") === 'not-a-role', 'O valor fora da lista foi preservado');
    assertTrue(dataType($pdo, 'users', 'role') === 'varchar', 'A coluna não foi alterada depois da recusa');
    assertTrue(tableExists($pdo, 'settings'), 'A recusa não desfaz o restante do lote');
    assertTrue(dataType($pdo, 'tickets', 'status_code') === null, 'A migration de status já foi revertida antes da recusa do expand');
    assertTrue(scalar($pdo, "SELECT company_name FROM customers WHERE id = {$customerId}") === 'Baseline Co', 'Dados da baseline permanecem após a recusa');

    $pdo->exec("UPDATE users SET role = 'admin' WHERE email = 'mig-test@example.com'");
    $reverted = $migrator->down();
    assertTrue(count($reverted) === 2, 'O down seguinte desfaz expand e settings, que restaram no lote');
    assertTrue(
        $reverted[0]['action'] === 'reverted' && $reverted[1]['action'] === 'reverted',
        'down reverte expand e settings'
    );
    assertTrue(!tableExists($pdo, 'settings'), 'down remove a tabela settings criada no lote');
    assertTrue(dataType($pdo, 'users', 'role') === 'enum', 'down restaura o ENUM do papel');
    assertTrue(dataType($pdo, 'tickets', 'status') === 'enum', 'down restaura o ENUM do status');
    assertTrue(scalar($pdo, "SELECT status FROM tickets WHERE protocol = 'MIG-KEEP-1'") === 'Em Análise', 'O status acentuado sobrevive ao down');
    assertTrue(scalar($pdo, "SELECT company_name FROM customers WHERE id = {$customerId}") === 'Baseline Co', 'down não apaga dados da baseline');
    assertTrue((int) scalar($pdo, 'SELECT COUNT(*) FROM schema_migrations') === 1, 'A baseline continua registrada');

    $secondDown = $migrator->down();
    assertTrue(($secondDown[0]['action'] ?? '') === 'skipped-irreversible', 'down da baseline não é reversível');
    assertTrue(tableExists($pdo, 'customers') && tableExists($pdo, 'tickets'), 'down da baseline não remove tabelas');
    assertTrue(scalar($pdo, "SELECT company_name FROM customers WHERE id = {$customerId}") === 'Baseline Co', 'Dados da baseline seguem após o segundo down');

    $reapplied = $migrator->up();
    assertTrue(
        count($reapplied) === ($expectedMigrations - 1) && $reapplied[0]['batch'] === 2,
        'Novo up reaplica só o lote posterior à baseline'
    );
    assertTrue(dataType($pdo, 'tickets', 'status') === 'varchar', 'Reaplicar volta o status para VARCHAR');
    assertTrue(scalar($pdo, "SELECT status FROM tickets WHERE protocol = 'MIG-KEEP-1'") === 'Em Análise', 'Reaplicar não perde o status');
    assertTrue(Settings::get('module.rma.enabled', '0') === '0', 'A flag removida no down não volta sozinha');

    $third = $migrator->up();
    assertTrue($third === [], 'up depois de reaplicar continua idempotente');

    section('Banco existente');
    $pdo = null;
    Settings::setConnection(null);
    $server->exec('DROP DATABASE IF EXISTS `' . $testDatabase . '`');
    $server->exec(
        'CREATE DATABASE `' . $testDatabase . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
    );
    $pdo = connectDatabase($config, $testDatabase);
    Settings::setConnection($pdo);

    $baseline = require $root . '/database/migrations/202612062000_baseline.php';
    $baseline->up($pdo);
    $pdo->exec(
        "INSERT INTO customers (company_name, contact_person, email, phone, address, city, state, zip_code)
         VALUES ('Keep Me', 'Lia', 'lia@example.com', '555', 'Rua 2', 'Cidade', 'ST', '00000')"
    );
    $keepId = (int) $pdo->lastInsertId();
    $pdo->exec(
        "INSERT INTO products (customer_id, product_name, brand, model, serial_number, purchase_origin)
         VALUES ({$keepId}, 'Kit', 'Prime', 'M1', 'SN-KEEP', 'direct')"
    );
    $keepProduct = (int) $pdo->lastInsertId();
    $pdo->prepare(
        'INSERT INTO tickets (protocol, customer_id, product_id, issue_description, status, sales_channel, opened_by_channel)
         VALUES (:protocol, :customer, :product, :issue, :status, :sales, :opened)'
    )->execute([
        'protocol' => 'MIG-EXISTING',
        'customer' => $keepId,
        'product' => $keepProduct,
        'issue' => 'Já existia',
        'status' => 'Em Análise',
        'sales' => 'distributor',
        'opened' => 'prime',
    ]);
    $pdo->exec("INSERT INTO organizations (name, type) VALUES ('Dist Keep', 'distributor')");
    $pdo->exec('ALTER TABLE customers ADD COLUMN probe_keep VARCHAR(10) NULL');
    $beforeCustomers = showCreate($pdo, 'customers');
    $beforeTicketCount = (int) scalar($pdo, 'SELECT COUNT(*) FROM tickets');

    $existing = new Migrator($pdo, $root);
    $existingApplied = $existing->up();
    assertTrue(($existingApplied[0]['action'] ?? '') === 'stamped', 'Baseline em banco existente é apenas carimbada');
    assertTrue(($existingApplied[0]['migration'] ?? '') === '202612062000_baseline', 'A migration carimbada é a baseline');
    $afterCustomers = showCreate($pdo, 'customers');
    // Later migrations may add indexes (e.g. dashboard), but must not drop/rebuild the table.
    assertTrue(
        str_contains($beforeCustomers, 'probe_keep')
        && str_contains($afterCustomers, 'probe_keep')
        && str_contains($afterCustomers, '`company_name`'),
        'A tabela customers não foi recriada nem alterada'
    );
    assertTrue(str_contains($afterCustomers, 'probe_keep'), 'Coluna extra do banco existente permanece');
    assertTrue((int) scalar($pdo, 'SELECT COUNT(*) FROM tickets') === $beforeTicketCount, 'Nenhuma linha de ticket foi removida');
    assertTrue(scalar($pdo, "SELECT company_name FROM customers WHERE id = {$keepId}") === 'Keep Me', 'O cliente existente permanece');
    assertTrue(scalar($pdo, "SELECT status FROM tickets WHERE protocol = 'MIG-EXISTING'") === 'Em Análise', 'O status existente permanece após o expand');
    assertTrue(scalar($pdo, "SELECT status_code FROM tickets WHERE protocol = 'MIG-EXISTING'") === 'in_review', 'Em Análise é copiado para status_code in_review');
    assertTrue(dataType($pdo, 'tickets', 'status') === 'varchar', 'A coluna status antiga não foi removida');
    assertTrue(scalar($pdo, "SELECT type FROM organizations WHERE name = 'Dist Keep'") === 'distributor', 'O tipo da organização permanece');
    assertTrue(dataType($pdo, 'tickets', 'status') === 'varchar', 'O expand altera o tipo sem apagar a coluna');
    assertTrue(dataType($pdo, 'organizations', 'type') === 'varchar', 'type da organização virou VARCHAR');
    assertTrue(tableExists($pdo, 'settings'), 'settings é criada no banco existente');
    $registered = $pdo->query(
        "SELECT batch FROM schema_migrations WHERE migration = '202612062000_baseline'"
    )->fetchColumn();
    assertTrue((int) $registered === 1, 'Baseline fica registrada no lote 1');

    $existingAgain = $existing->up();
    assertTrue($existingAgain === [], 'up no banco existente também é idempotente');
    assertTrue(scalar($pdo, "SELECT company_name FROM customers WHERE id = {$keepId}") === 'Keep Me', 'A segunda execução não mexe nos dados');
} catch (Throwable $e) {
    assertTrue(false, 'Exceção: ' . $e->getMessage());
} finally {
    Settings::setConnection(null);
    $pdo = null;
    try {
        $server->exec('DROP DATABASE IF EXISTS `' . $testDatabase . '`');
    } catch (Throwable $e) {
        fwrite(STDERR, 'Aviso: não foi possível remover o database de teste: ' . $e->getMessage() . "\n");
    }
}

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nMIGRATIONS: FALHOU\n";
    exit(1);
}

echo "\nMIGRATIONS: OK\n";
exit(0);
