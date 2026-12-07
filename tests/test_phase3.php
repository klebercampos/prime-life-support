<?php

declare(strict_types=1);

/**
 * FASE 3 — Painel de Atendimento
 * Validates: listing, status filter, search (protocol/client/serial),
 * status change, cascade messages (reply + internal note), new badge.
 *
 * Usage:
 *   C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe tests/test_phase3.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Models\Customer;
use App\Models\Product;
use App\Models\Ticket;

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

echo "Prime Life Science Support — FASE 3 Test\n";
echo str_repeat('-', 48) . "\n";

section('Arquivos do painel');

$required = [
    'src/Controllers/AdminController.php',
    'app/Modules/Dashboard/Views/dashboard.php',
    'app/Modules/Tickets/Views/ticket_detail.php',
];

foreach ($required as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

require_once $root . '/tests/support/project_files.php';
$index = app_route_blob($root);
assertTrue(str_contains($index, 'admin'), 'Router contém rotas admin');
assertTrue(str_contains($index, 'AdminController'), 'Router usa AdminController');

$dashboard = (string) file_get_contents($root . '/app/Modules/Dashboard/Views/dashboard.php');
assertTrue(str_contains($dashboard, 'status.new_badge') || str_contains($dashboard, 'Novo'), 'Dashboard tem badge Novo');
assertTrue(str_contains($dashboard, 'name="status"'), 'Dashboard tem filtro de status');
assertTrue(str_contains($dashboard, 'name="q"'), 'Dashboard tem busca');

$detail = (string) file_get_contents($root . '/app/Modules/Tickets/Views/ticket_detail.php');
assertTrue(str_contains($detail, 'admin/status'), 'Detalhe permite alterar status');
assertTrue(str_contains($detail, 'admin/reply'), 'Detalhe permite responder');
assertTrue(str_contains($detail, 'admin/note'), 'Detalhe permite nota interna');
assertTrue(!str_contains($detail, 'name="is_internal"'), 'A resposta não tem seletor de nota interna');
assertTrue(!str_contains($detail, 'name="visibility"'), 'A resposta não escolhe visibilidade');
assertTrue(str_contains($detail, 'tickets.action.rma') || str_contains($detail, 'Gerar RMA'), 'Detalhe tem botão Gerar RMA');
assertTrue(str_contains($detail, 'attachments') || str_contains($detail, 'Anexos'), 'Detalhe exibe anexos');

$i18n = (string) file_get_contents($root . '/public/js/i18n.js');
assertTrue(str_contains($i18n, 'admin.filter_all'), 'i18n painel (filtro todos)');
assertTrue(str_contains($i18n, 'admin.success.status'), 'i18n painel (sucesso status)');
assertTrue(str_contains($i18n, 'serial'), 'i18n busca menciona serial');

section('Conexão');

try {
    $pdo = db();
    assertTrue($pdo instanceof PDO, 'PDO conectado');
} catch (Throwable $e) {
    assertTrue(false, 'PDO conectado: ' . $e->getMessage());
    echo "\nFASE 3: FALHOU (sem banco)\n";
    exit(1);
}

$customerModel = new Customer($pdo);
$productModel = new Product($pdo);
$ticketModel = new Ticket($pdo);

$unique = bin2hex(random_bytes(3));
$email = "fase3.{$unique}@example.com";
$serial = 'ADM-SN-' . strtoupper($unique);
$company = "Empresa Fase3 {$unique}";

section('Seed de ticket para o painel');

$pdo->beginTransaction();
try {
    $customerId = $customerModel->create([
        'company_name' => $company,
        'account_number' => 'A3-' . $unique,
        'contact_person' => 'Atendente Teste',
        'email' => $email,
        'phone' => '551188887777',
        'address' => 'Rua Admin 3',
        'city' => 'Campinas',
        'state' => 'SP',
        'zip_code' => '13000-000',
        'fax' => null,
    ]);

    $productId = $productModel->create([
        'customer_id' => $customerId,
        'product_name' => 'Analisador Fase 3',
        'brand' => 'Nikon',
        'model' => 'NK-300',
        'item_number' => '77029999',
        'serial_number' => $serial,
        'purchase_date' => '2024-11-01',
        'purchase_origin' => 'Nikon',
    ]);

    $protocol = $ticketModel->generateProtocol();
    $ticketId = $ticketModel->create([
        'protocol' => $protocol,
        'customer_id' => $customerId,
        'product_id' => $productId,
        'issue_description' => 'Falha reportada para validação do painel administrativo Fase 3.',
        'status' => 'Aberto',
        'is_notified' => false,
    ]);
    $ticketModel->addMessage($ticketId, 'CLIENT', 'Atendente Teste', 'Falha reportada para validação do painel administrativo Fase 3.');

    $uploadDir = $root . '/public/uploads/ticket_' . $ticketId;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }
    $rel = 'uploads/ticket_' . $ticketId . '/fase3_' . $unique . '.txt';
    file_put_contents($root . '/public/' . $rel, 'fase3 attachment');
    $ticketModel->addAttachment($ticketId, 'fase3_note.txt', $rel, 'text/plain');

    $pdo->commit();
    assertTrue($ticketId > 0, "Ticket seed #{$ticketId} / {$protocol}");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    assertTrue(false, 'Seed: ' . $e->getMessage());
    echo "\nFASE 3: FALHOU\n";
    exit(1);
}

section('Alertas de novos tickets');

$newBefore = $ticketModel->countNew();
assertTrue($newBefore >= 1, "Contador de novos >= 1 ({$newBefore})");

$listedNew = $ticketModel->listFiltered(null, $protocol);
assertTrue(count($listedNew) === 1, 'Ticket listado na busca por protocolo');
assertTrue(empty($listedNew[0]['is_notified']), 'Ticket aparece como não notificado (Novo)');

section('Filtro por status e busca');

$byStatus = $ticketModel->listFiltered('Aberto', null);
$foundInStatus = false;
foreach ($byStatus as $row) {
    if ((int) $row['id'] === $ticketId) {
        $foundInStatus = true;
        break;
    }
}
assertTrue($foundInStatus, 'Filtro status=Aberto encontra o ticket');

$byCompany = $ticketModel->listFiltered(null, $company);
assertTrue(count($byCompany) >= 1 && (int) $byCompany[0]['id'] === $ticketId, 'Busca por empresa/cliente');

$bySerial = $ticketModel->listFiltered(null, $serial);
assertTrue(count($bySerial) >= 1 && (int) $bySerial[0]['id'] === $ticketId, 'Busca por número de série');

$byEmail = $ticketModel->listFiltered(null, $email);
assertTrue(count($byEmail) >= 1, 'Busca por e-mail');

$wrongStatus = $ticketModel->listFiltered('Concluído', $protocol);
assertTrue(count($wrongStatus) === 0, 'Filtro Concluído não retorna ticket Aberto');

section('Atualização de status e atribuição');

$ticketModel->updateStatus($ticketId, 'Em Análise');
$ticketModel->assignTo($ticketId, 'Kleber Campos');
$updated = $ticketModel->findById($ticketId);
assertTrue(($updated['status'] ?? null) === 'Em Análise', 'Status alterado para Em Análise');
assertTrue(($updated['assigned_to'] ?? null) === 'Kleber Campos', 'Atendente atribuído');

$ticketModel->updateStatus($ticketId, 'Aguardando Envio RMA');
$updated2 = $ticketModel->findById($ticketId);
assertTrue(($updated2['status'] ?? null) === 'Aguardando Envio RMA', 'Status alterado para Aguardando Envio RMA');

$invalidOk = false;
try {
    $ticketModel->updateStatus($ticketId, 'Status Inexistente');
} catch (Throwable $e) {
    $invalidOk = true;
}
assertTrue($invalidOk, 'Status inválido é rejeitado');

section('Mensagens em cascata (resposta + nota interna)');

$before = $ticketModel->getMessages($ticketId, true);
$publicId = $ticketModel->addMessage($ticketId, 'AGENT', 'Kleber Campos', 'Recebemos o chamado e iniciaremos a análise técnica.', false);
$noteId = $ticketModel->addMessage($ticketId, 'AGENT', 'Decio Júnior', 'Verificar estoque de peça X antes de gerar RMA.', true);
assertTrue($publicId > 0, 'Resposta ao cliente registrada');
assertTrue($noteId > 0, 'Nota interna registrada');

$all = $ticketModel->getMessages($ticketId, true);
$publicOnly = $ticketModel->getMessages($ticketId, false);
assertTrue(count($all) === count($before) + 2, 'Timeline admin inclui resposta + nota');
assertTrue(count($publicOnly) === count($before) + 1, 'Timeline cliente oculta nota interna');

$hasInternal = false;
foreach ($all as $msg) {
    if ((int) $msg['id'] === $noteId && !empty($msg['is_internal'])) {
        $hasInternal = true;
    }
}
assertTrue($hasInternal, 'Nota interna marcada como is_internal');

$attachments = $ticketModel->getAttachments($ticketId);
assertTrue(count($attachments) >= 1, 'Anexos disponíveis no detalhe');
assertTrue(is_file($root . '/public/' . $attachments[0]['file_path']), 'Arquivo de anexo acessível');

section('Marcar como visto (remove Novo)');

$ticketModel->markNotified($ticketId);
$seen = $ticketModel->findById($ticketId);
assertTrue(!empty($seen['is_notified']), 'Ticket marcado como notificado/visto');
$newAfter = $ticketModel->countNew();
assertTrue($newAfter === $newBefore - 1 || $newAfter < $newBefore, "Contador de novos diminuiu ({$newBefore} → {$newAfter})");

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Protocolo: {$protocol}\n";
echo "Ticket ID: {$ticketId}\n";

if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nFASE 3: FALHOU\n";
    exit(1);
}

echo "\nFASE 3: OK — painel validado (listagem, filtros, busca, status, cascata e anexos).\n";
exit(0);
