<?php

declare(strict_types=1);

/**
 * Máquina de status, formatador de datas e migração de status.
 *
 * Usage:
 *   php tests/test_status_format.php
 */

$root = dirname(__DIR__);
require_once $root . '/app/Core/autoload.php';
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Core\Format;
use App\Core\Migrator;
use App\Modules\Tickets\Services\EventText;
use App\Modules\Tickets\Services\TicketStatus;
use App\Modules\Tickets\Services\TicketStatusMachine;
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

function assertSame(string $expected, string $actual, string $label): void
{
    assertTrue($expected === $actual, $label . " (esperado {$expected}, obtido {$actual})");
}

echo "Prime Life Science Support — Status, datas e migração\n";
echo str_repeat('-', 56) . "\n";

$machine = new TicketStatusMachine(new PDO('sqlite::memory:'));
assertTrue($machine->can('unverified', 'open'), 'unverified pode ir para open');
assertTrue(!$machine->can('unverified', 'closed'), 'unverified não pula para closed');
assertTrue(!$machine->can('unverified', 'in_progress'), 'unverified não pula para in_progress');
assertTrue($machine->can('open', 'in_review'), 'open pode ir para in_review');
assertTrue($machine->can('in_review', 'in_progress'), 'in_review pode ir para in_progress');
assertTrue($machine->can('in_progress', 'waiting_customer'), 'in_progress pode ir para waiting_customer');
assertTrue($machine->can('waiting_customer', 'in_progress'), 'waiting_customer volta para in_progress');
assertTrue($machine->can('waiting_customer', 'resolved'), 'waiting_customer pode ir para resolved');
assertTrue($machine->can('in_progress', 'resolved'), 'in_progress pode ir para resolved');
assertTrue($machine->can('resolved', 'closed'), 'resolved pode ir para closed');
assertTrue($machine->can('resolved', 'in_progress'), 'resolved reabre para in_progress');
assertTrue(!$machine->can('closed', 'unverified'), 'closed não volta para unverified');
assertTrue(!$machine->can('open', 'not-a-status'), 'código desconhecido é recusado');

assertSame('open', TicketStatus::fromLegacy('Aberto'), 'Aberto → open');
assertSame('in_review', TicketStatus::fromLegacy('Em Análise'), 'Em Análise → in_review');
assertSame('in_progress', TicketStatus::fromLegacy('Aguardando Envio RMA'), 'Aguardando Envio RMA → in_progress');
assertSame('in_progress', TicketStatus::fromLegacy('Aguardando Envio (RMA)'), 'Aguardando Envio (RMA) → in_progress');
assertSame('waiting_customer', TicketStatus::fromLegacy('Aguardando Informações'), 'Aguardando Informações → waiting_customer');
assertSame('closed', TicketStatus::fromLegacy('Concluído'), 'Concluído → closed');
assertSame('completed', (string) TicketStatus::reasonFromLegacy('Concluído'), 'Concluído grava close_reason completed');
assertSame('closed', TicketStatus::fromLegacy('Cancelado'), 'Cancelado → closed');
assertSame('cancelled', (string) TicketStatus::reasonFromLegacy('Cancelado'), 'Cancelado grava close_reason cancelled');
assertSame('Aberto', TicketStatus::legacyFromCode('open'), 'open continua legível como Aberto');
assertSame('Concluído', TicketStatus::legacyFromCode('closed', 'completed'), 'closed completed continua Concluído');
assertSame('Cancelado', TicketStatus::legacyFromCode('closed', 'cancelled'), 'closed cancelled continua Cancelado');
assertSame('open', TicketStatus::codeOf(['status' => 'Aberto', 'status_code' => '']), 'leitura cai na coluna antiga quando status_code está vazio');
assertSame('in_review', TicketStatus::codeOf(['status' => 'Aberto', 'status_code' => 'in_review']), 'status_code prevalece sobre a coluna antiga');

$events = new EventText();
$parsed = $events->parse('Ticket opened via prime — PLS-1');
assertSame('tickets.event.opened', (string) $parsed['key'], 'evento antigo de abertura é reconhecido');
assertSame('prime', $parsed['params']['channel'] ?? '', 'canal da abertura antiga é extraído');
$parsedRma = $events->parse('RMA 1002 issued');
assertSame('tickets.event.rma_issued', (string) $parsedRma['key'], 'evento antigo de RMA é reconhecido');
assertSame('1002', $parsedRma['params']['rma_number'] ?? '', 'número do RMA antigo é extraído');
$parsedFile = $events->parse('Attachment uploaded: foto.jpg');
assertSame('foto.jpg', $parsedFile['params']['file_name'] ?? '', 'nome do anexo antigo é extraído');
$parsedInvite = $events->parse('Access invite created for ana@example.com');
assertSame('ana@example.com', $parsedInvite['params']['email'] ?? '', 'e-mail do convite antigo é extraído');
assertTrue($events->parse('texto que não segue o padrão')['key'] === null, 'frase desconhecida não é reescrita');
assertSame(
    'texto que não segue o padrão',
    $events->render(['event_type' => 'custom', 'summary' => 'texto que não segue o padrão', 'meta_json' => null]),
    'evento não reconhecido permanece como foi gravado'
);

Format::resetTestState();
Format::$localeOverride = 'pt-BR';
Format::$timezoneOverride = new DateTimeZone('America/Sao_Paulo');
assertSame('06/12/2026 12:00', Format::date('2026-12-06 15:00:00'), 'UTC 15:00 vira 12:00 em São Paulo, dd/mm/aaaa');
assertSame('06/12/2026', Format::date('2026-12-06', 'date'), 'data de calendário não muda de dia por causa do fuso');
Format::$now = new DateTimeImmutable('2026-12-06 15:00:00', new DateTimeZone('UTC'));
assertSame('há 2 h', Format::date('2026-12-06 13:00:00', 'relative'), 'data relativa em português');
Format::$localeOverride = 'en-US';
assertSame('12/06/2026 12:00 PM', Format::date('2026-12-06 15:00:00'), 'en-US usa MM/DD/YYYY hh:mm AM/PM');
assertSame('2 h ago', Format::date('2026-12-06 13:00:00', 'relative'), 'data relativa em inglês');
assertSame('+55 (11) 98888-7777', Format::phone('+55 11 988887777'), 'telefone com código do país');
assertSame('(346) 626-0672', Format::phone('346 6260672'), 'telefone sem código permanece nacional');
Format::resetTestState();

$config = require $root . '/config/config.php';
$appDatabase = (string) $config['db']['database'];
$testDatabase = 'prime_support_statustest';
if ($testDatabase === $appDatabase) {
    fwrite(STDERR, "Recusa: o database de teste coincide com o da aplicação.\n");
    exit(1);
}

$server = dbConnectWithoutDatabase();
$pdo = null;
try {
    $server->exec('DROP DATABASE IF EXISTS `' . $testDatabase . '`');
    $server->exec('CREATE DATABASE `' . $testDatabase . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $config['db']['host'],
        (int) $config['db']['port'],
        $testDatabase,
        $config['db']['charset']
    );
    $pdo = new PDO($dsn, (string) $config['db']['username'], (string) $config['db']['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+00:00'");

    $migrator = new Migrator($pdo, $root);
    $migrator->up();

    $pdo->exec(
        "INSERT INTO customers (company_name, contact_person, email, phone, address, city, state, zip_code)
         VALUES ('Status Co', 'Ana', 'ana-status@example.com', '11988887777', 'Rua 1', 'Cidade', 'SP', '00000')"
    );
    $customerId = (int) $pdo->lastInsertId();
    $pdo->exec(
        "INSERT INTO products (customer_id, product_name, brand, model, serial_number, purchase_origin)
         VALUES ({$customerId}, 'Kit', 'Prime', 'M1', 'SN-STATUS', 'direct')"
    );
    $productId = (int) $pdo->lastInsertId();
    $insert = $pdo->prepare(
        'INSERT INTO tickets (protocol, customer_id, product_id, issue_description, status)
         VALUES (:protocol, :customer, :product, :issue, :status)'
    );
    $samples = [
        'ST-ABERTO' => 'Aberto',
        'ST-ANALISE' => 'Em Análise',
        'ST-RMA' => 'Aguardando Envio RMA',
        'ST-RMA-PAREN' => 'Aguardando Envio (RMA)',
        'ST-DONE' => 'Concluído',
        'ST-CANCEL' => 'Cancelado',
    ];
    foreach ($samples as $protocol => $status) {
        $insert->execute([
            'protocol' => $protocol,
            'customer' => $customerId,
            'product' => $productId,
            'issue' => 'migração',
            'status' => $status,
        ]);
    }
    $ticketId = (int) $pdo->lastInsertId();
    $pdo->exec(
        "INSERT INTO ticket_messages (ticket_id, sender_type, sender_name, message, visibility)
         VALUES ({$ticketId}, 'AGENT', 'Ana', 'oi', 'ALL_PARTICIPANTS'),
                ({$ticketId}, 'AGENT', 'Ana', 'nota', 'PRIVATE_INTERNAL')"
    );
    $pdo->exec(
        "INSERT INTO ticket_events (ticket_id, event_type, summary, visibility)
         VALUES ({$ticketId}, 'opened', 'Ticket opened via prime — PLS-1', 'ALL_PARTICIPANTS'),
                ({$ticketId}, 'rma_issued', 'RMA 1002 issued', 'ALL_PARTICIPANTS'),
                ({$ticketId}, 'note', 'frase livre que fica', 'ALL_PARTICIPANTS')"
    );

    $statusMigration = require $root . '/database/migrations/202612062300_ticket_status_and_visibility.php';
    $statusMigration->up($pdo);

    $row = static function (PDO $pdo, string $protocol): array {
        $stmt = $pdo->prepare('SELECT status, status_code, close_reason FROM tickets WHERE protocol = :protocol');
        $stmt->execute(['protocol' => $protocol]);
        $found = $stmt->fetch();

        return is_array($found) ? $found : [];
    };

    $aberto = $row($pdo, 'ST-ABERTO');
    assertSame('Aberto', (string) $aberto['status'], 'a coluna antiga Aberto não é apagada');
    assertSame('open', (string) $aberto['status_code'], 'migração grava open');
    $analise = $row($pdo, 'ST-ANALISE');
    assertSame('in_review', (string) $analise['status_code'], 'migração grava in_review');
    $rma = $row($pdo, 'ST-RMA');
    assertSame('in_progress', (string) $rma['status_code'], 'Aguardando Envio RMA vira in_progress');
    $paren = $row($pdo, 'ST-RMA-PAREN');
    assertSame('in_progress', (string) $paren['status_code'], 'variante com parênteses vira in_progress');
    $done = $row($pdo, 'ST-DONE');
    assertSame('closed', (string) $done['status_code'], 'Concluído vira closed');
    assertSame('completed', (string) $done['close_reason'], 'Concluído recebe close_reason completed');
    assertSame('Concluído', (string) $done['status'], 'Concluído permanece na coluna antiga');
    $cancel = $row($pdo, 'ST-CANCEL');
    assertSame('cancelled', (string) $cancel['close_reason'], 'Cancelado recebe close_reason cancelled');

    $vis = $pdo->query(
        "SELECT visibility FROM ticket_messages WHERE ticket_id = {$ticketId} ORDER BY id ASC"
    )->fetchAll(PDO::FETCH_COLUMN);
    assertSame('all', (string) ($vis[0] ?? ''), 'ALL_PARTICIPANTS vira all');
    assertSame('internal', (string) ($vis[1] ?? ''), 'PRIVATE_INTERNAL vira internal');

    $eventRows = $pdo->query(
        "SELECT event_type, summary, meta_json FROM ticket_events WHERE ticket_id = {$ticketId} ORDER BY id ASC"
    )->fetchAll();
    assertSame('opened', (string) $eventRows[0]['summary'], 'abertura antiga deixa de guardar a frase');
    $meta0 = json_decode((string) $eventRows[0]['meta_json'], true);
    assertTrue(is_array($meta0) && ($meta0['channel'] ?? '') === 'prime', 'abertura guarda o canal em meta_json');
    assertSame('rma_issued', (string) $eventRows[1]['summary'], 'RMA antigo deixa de guardar a frase issued');
    $meta1 = json_decode((string) $eventRows[1]['meta_json'], true);
    assertSame('1002', (string) ($meta1['rma_number'] ?? ''), 'RMA antigo guarda o número');
    assertSame('frase livre que fica', (string) $eventRows[2]['summary'], 'frase não reconhecida permanece');

    $openId = (int) $pdo->query("SELECT id FROM tickets WHERE protocol = 'ST-ABERTO'")->fetchColumn();
    $live = new TicketStatusMachine($pdo);
    $live->transition(
        ['id' => $openId, 'status' => 'Aberto', 'status_code' => 'open'],
        'in_review',
        null,
        'agent',
        'Tester'
    );
    $changed = $pdo->query(
        "SELECT summary, meta_json FROM ticket_events
         WHERE ticket_id = {$openId} AND event_type = 'status_changed'
         ORDER BY id DESC LIMIT 1"
    )->fetch();
    assertSame('status_changed', (string) ($changed['summary'] ?? ''), 'transição grava o código do evento, não a frase');
    $changedMeta = json_decode((string) ($changed['meta_json'] ?? ''), true);
    assertSame('open', (string) ($changedMeta['from'] ?? ''), 'evento da transição guarda o status de origem');
    assertSame('in_review', (string) ($changedMeta['to'] ?? ''), 'evento da transição guarda o status de destino');
    $after = $pdo->query("SELECT status, status_code FROM tickets WHERE id = {$openId}")->fetch();
    assertSame('Em Análise', (string) ($after['status'] ?? ''), 'transição mantém a coluna antiga sincronizada');
    assertSame('in_review', (string) ($after['status_code'] ?? ''), 'transição grava status_code');

    $threw = false;
    try {
        $live->transition(
            ['id' => $openId, 'status' => 'Em Análise', 'status_code' => 'in_review'],
            'unverified'
        );
    } catch (RuntimeException) {
        $threw = true;
    }
    assertTrue($threw, 'a máquina recusa voltar para unverified');
} catch (Throwable $e) {
    assertTrue(false, 'Exceção: ' . $e->getMessage());
} finally {
    $pdo = null;
    try {
        $server->exec('DROP DATABASE IF EXISTS `' . $testDatabase . '`');
    } catch (Throwable $e) {
        fwrite(STDERR, 'Aviso: não foi possível remover o database de teste: ' . $e->getMessage() . "\n");
    }
}

echo "\nPassed: {$passed}\n";
echo "Failed: {$failed}\n";
if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nSTATUS: FALHOU\n";
    exit(1);
}

echo "\nSTATUS: OK\n";
exit(0);
