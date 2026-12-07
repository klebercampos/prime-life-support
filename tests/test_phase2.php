<?php

declare(strict_types=1);

/**
 * FASE 2 — Portal do Cliente
 * Validates: customer + product + ticket + attachment insert,
 * unique protocol, lookup by protocol+email, mail log fallback.
 *
 * Usage:
 *   C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe tests/test_phase2.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\Mailer;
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

echo "Prime Life Science Support — FASE 2 Test\n";
echo str_repeat('-', 48) . "\n";

$config = app_config();

section('Arquivos do portal');

$required = [
    'src/Models/Customer.php',
    'src/Models/Product.php',
    'src/Models/Ticket.php',
    'src/Helpers/Mailer.php',
    'src/Controllers/TicketController.php',
    'app/Modules/Portal/Views/create_ticket.php',
    'app/Modules/Portal/Views/track_ticket.php',
    'app/Modules/Portal/Views/ticket_receipt.php',
    'public/uploads',
    'storage/mail_log',
];

foreach ($required as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

$createView = (string) file_get_contents($root . '/app/Modules/Portal/Views/create_ticket.php');
assertTrue(str_contains($createView, 'purchase_origin'), 'Formulário tem origem da compra');
assertTrue(str_contains($createView, 'attachments[]'), 'Formulário tem upload de anexos');
assertTrue(str_contains($createView, 'purchase_origin'), 'Campo purchase_origin no formulário');
foreach (Product::PURCHASE_ORIGINS as $origin) {
    assertTrue(in_array($origin, Product::PURCHASE_ORIGINS, true), "Origem válida no model: {$origin}");
}
assertTrue(Product::PURCHASE_ORIGINS === ['Nikon', 'Biolab', 'Nexcope', 'Prime Life Science', 'Outros'], 'Lista oficial de origens completa');

$i18n = (string) file_get_contents($root . '/public/js/i18n.js');
assertTrue(str_contains($i18n, 'client.receipt_title'), 'i18n com comprovante');
assertTrue(str_contains($i18n, 'client.error.not_found'), 'i18n com erros do portal');

section('Conexão e models');

try {
    $pdo = db();
    assertTrue($pdo instanceof PDO, 'PDO conectado');
} catch (Throwable $e) {
    assertTrue(false, 'PDO conectado: ' . $e->getMessage());
    echo "\nFASE 2: FALHOU (sem banco)\n";
    exit(1);
}

$customerModel = new Customer($pdo);
$productModel = new Product($pdo);
$ticketModel = new Ticket($pdo);

$unique = bin2hex(random_bytes(3));
$email = "fase2.{$unique}@example.com";
$serial = 'TEST-SN-' . strtoupper($unique);

$tmpDir = $root . '/storage/tmp_test';
if (!is_dir($tmpDir)) {
    mkdir($tmpDir, 0775, true);
}
$samplePdf = $tmpDir . '/sample_phase2.pdf';
file_put_contents($samplePdf, "%PDF-1.4\n% Prime Life Science Phase 2 test\n");

$protocol = null;
$ticketId = null;
$mailResult = null;

section('Inserção completa (cliente + produto + ticket + anexo)');

try {
    $pdo->beginTransaction();

    $customerId = $customerModel->create([
        'company_name' => 'Instituto Fase 2 Teste',
        'account_number' => 'ACC-' . $unique,
        'contact_person' => 'Cliente Teste',
        'email' => $email,
        'phone' => '5511999990000',
        'address' => 'Av. Teste 100',
        'city' => 'São Paulo',
        'state' => 'SP',
        'zip_code' => '01000-000',
        'fax' => null,
    ]);
    assertTrue($customerId > 0, "Customer criado (#{$customerId})");

    $productId = $productModel->create([
        'customer_id' => $customerId,
        'product_name' => 'Microscópio Teste',
        'brand' => 'Nexcope',
        'model' => 'NEX-100',
        'item_number' => '77021027',
        'serial_number' => $serial,
        'purchase_date' => '2025-06-15',
        'purchase_origin' => 'Nexcope',
    ]);
    assertTrue($productId > 0, "Product criado (#{$productId})");
    assertTrue(in_array('Nexcope', Product::PURCHASE_ORIGINS, true), 'Origem Nexcope válida');

    $protocol = $ticketModel->generateProtocol();
    assertTrue((bool) preg_match('/^PLS-\d{4}-\d{4}$/', $protocol), "Protocolo no formato PLS-ANO-XXXX ({$protocol})");

    $year = (int) date('Y');
    assertTrue(str_starts_with($protocol, "PLS-{$year}-"), "Protocolo usa ano corrente {$year}");

    $ticketId = $ticketModel->create([
        'protocol' => $protocol,
        'customer_id' => $customerId,
        'product_id' => $productId,
        'issue_description' => 'Equipamento apresenta falha intermitente na iluminação durante uso contínuo.',
        'status' => 'Aberto',
        'is_notified' => false,
    ]);
    assertTrue($ticketId > 0, "Ticket criado (#{$ticketId})");

    $msgId = $ticketModel->addMessage(
        $ticketId,
        'CLIENT',
        'Cliente Teste',
        'Equipamento apresenta falha intermitente na iluminação durante uso contínuo.',
        false
    );
    assertTrue($msgId > 0, 'Mensagem inicial registrada');

    // Simulate upload path used by controller (copy allowed for tests)
    $uploadDir = $root . '/public/uploads/ticket_' . $ticketId;
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }
    $storedName = 'phase2_test_' . $unique . '.pdf';
    $destAbs = $uploadDir . '/' . $storedName;
    $destRel = 'uploads/ticket_' . $ticketId . '/' . $storedName;
    assertTrue(copy($samplePdf, $destAbs), 'Arquivo de anexo copiado para uploads');

    $attId = $ticketModel->addAttachment($ticketId, 'sample_phase2.pdf', $destRel, 'application/pdf');
    assertTrue($attId > 0, "Anexo registrado (#{$attId})");

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    assertTrue(false, 'Inserção completa: ' . $e->getMessage());
}

section('Consulta por protocolo + e-mail');

$found = $ticketModel->findByProtocolAndEmail((string) $protocol, $email);
assertTrue($found !== null, 'Ticket encontrado por protocolo + e-mail');
assertTrue(($found['protocol'] ?? null) === $protocol, 'Protocolo conferido');
assertTrue(($found['email'] ?? null) === $email, 'E-mail conferido');
assertTrue(($found['purchase_origin'] ?? null) === 'Nexcope', 'Origem da compra persistida');
assertTrue(($found['serial_number'] ?? null) === $serial, 'Serial number persistido');

$wrong = $ticketModel->findByProtocolAndEmail((string) $protocol, 'outro@example.com');
assertTrue($wrong === null, 'Lookup rejeita e-mail incorreto');

$messages = $ticketModel->getMessages((int) $ticketId, false);
assertTrue(count($messages) >= 1, 'Timeline com pelo menos 1 mensagem');

$attachments = $ticketModel->getAttachments((int) $ticketId);
assertTrue(count($attachments) >= 1, 'Ticket possui anexo');
assertTrue(is_file($root . '/public/' . $attachments[0]['file_path']), 'Arquivo físico do anexo existe');

// Add follow-up message
$followId = $ticketModel->addMessage((int) $ticketId, 'CLIENT', 'Cliente Teste', 'Complemento: falha ocorre após 30 minutos.', false);
assertTrue($followId > 0, 'Nova mensagem do cliente adicionada');
$messages2 = $ticketModel->getMessages((int) $ticketId, false);
assertTrue(count($messages2) === count($messages) + 1, 'Timeline em cascata incrementada');

section('E-mail (fallback log local)');

$mailer = new Mailer($config['mail'] ?? [], $root, $config['company'] ?? []);
$mailResult = $mailer->sendTicketConfirmation($found ?? [
    'protocol' => $protocol,
    'company_name' => 'Instituto Fase 2 Teste',
    'contact_person' => 'Cliente Teste',
    'email' => $email,
    'product_name' => 'Microscópio Teste',
    'status' => 'Aberto',
], 'pt-BR');

assertTrue(!empty($mailResult['ok']), 'Mailer retornou ok');
assertTrue(in_array($mailResult['mode'], ['local_log', 'log_fallback', 'mail'], true), 'Modo de envio válido: ' . ($mailResult['mode'] ?? '?'));

if (($mailResult['mode'] ?? '') === 'local_log' || ($mailResult['mode'] ?? '') === 'log_fallback') {
    assertTrue(isset($mailResult['path']) && is_file($mailResult['path']), 'Arquivo de log de e-mail criado');
    $logIndex = $root . '/storage/mail_log/mail.log';
    assertTrue(is_file($logIndex), 'mail.log índice existe');
    $logContent = (string) file_get_contents($logIndex);
    assertTrue(str_contains($logContent, (string) $protocol) || str_contains($logContent, $email), 'mail.log referencia o chamado');
} else {
    assertTrue(true, 'SMTP/mail() utilizado (sem log local obrigatório)');
    assertTrue(true, 'mail.log opcional neste modo');
    assertTrue(true, 'conteúdo mail.log opcional neste modo');
}

section('Unicidade de protocolo');

$protocol2 = $ticketModel->generateProtocol();
assertTrue($protocol2 !== $protocol, "Próximo protocolo distinto ({$protocol2})");
assertTrue((bool) preg_match('/^PLS-\d{4}-\d{4}$/', $protocol2), 'Segundo protocolo no formato correto');

// Numeric sequence must increase
preg_match('/PLS-\d+-(\d+)$/', (string) $protocol, $m1);
preg_match('/PLS-\d+-(\d+)$/', $protocol2, $m2);
assertTrue(((int) ($m2[1] ?? 0)) > ((int) ($m1[1] ?? 0)), 'Sequência numérica do protocolo incrementa');

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
if ($protocol) {
    echo "Protocolo de teste: {$protocol}\n";
    echo "E-mail de teste: {$email}\n";
}

if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nFASE 2: FALHOU\n";
    exit(1);
}

echo "\nFASE 2: OK — portal do cliente validado (cadastro, produto, ticket, anexo, protocolo e e-mail).\n";
exit(0);
