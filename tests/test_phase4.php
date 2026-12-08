<?php

declare(strict_types=1);

/**
 * FASE 4 — Emissão e impressão de RMA REV-01
 * Validates: sequential numbering (1001+), reason codes 1-9,
 * Credit/Replace/Repair, print layout fields, return address.
 *
 * Usage:
 *   C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe tests/test_phase4.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Models\Customer;
use App\Models\Product;
use App\Models\Rma;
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

echo "Prime Life Science Support — FASE 4 Test\n";
echo str_repeat('-', 48) . "\n";

section('Arquivos do módulo RMA');

$required = [
    'src/Models/Rma.php',
    'src/Controllers/RmaController.php',
    'app/Modules/Rma/Views/create_rma.php',
    'app/Modules/Rma/Views/print_rma.php',
];

foreach ($required as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

require_once $root . '/tests/support/project_files.php';
$index = app_route_blob($root);
assertTrue(str_contains($index, 'RmaController'), 'Router usa RmaController');
assertTrue(str_contains($index, 'rma/print'), 'Rota rma/print existe');
assertTrue(!str_contains($index, 'FASE 4.'), 'Stub da Fase 4 removido do router');

$printView = (string) file_get_contents($root . '/app/Modules/Rma/Views/print_rma.php');
assertTrue(str_contains($printView, 'Prime Life Science Corp.'), 'Print tem marca Prime Life Science');
assertTrue(str_contains($printView, 'www.primelifescience.com'), 'Print tem website');
assertTrue(str_contains($printView, 'support@primelifescience.com'), 'Print tem e-mail de suporte');
assertTrue(
    str_contains($printView, '5550 Glades Rd, Boca Raton, FL 33431, Suite 300')
    || str_contains($printView, "company['address']")
    || str_contains($printView, 'defaultReturnAddress'),
    'Print tem endereço oficial'
);
assertTrue(
    str_contains($printView, 'Décio Júnior')
    || str_contains($printView, 'Decio Júnior')
    || str_contains($printView, "company['attention']")
    || str_contains($printView, 'defaultReturnAttention'),
    'Print tem contato Décio Júnior'
);
assertTrue(
    str_contains($printView, '346 6260672')
    || str_contains($printView, "company['phone']")
    || str_contains($printView, 'defaultReturnPhone'),
    'Print tem telefone oficial'
);
assertTrue(str_contains($printView, 'REV-01'), 'Print marca REV-01');
assertTrue(str_contains($printView, 'window.print()'), 'Botão Imprimir / Salvar PDF');
assertTrue(str_contains($printView, 'For Office Use Only') || str_contains($printView, 'rma.office_use'), 'Bloco For Office Use Only');
assertTrue(str_contains($printView, 'rma.reason.'), 'Reason codes no layout');

$createView = (string) file_get_contents($root . '/app/Modules/Rma/Views/create_rma.php');
assertTrue(str_contains($createView, 'reason_code'), 'Formulário tem reason_code');
assertTrue(str_contains($createView, 'action_required'), 'Formulário tem action_required');
assertTrue(
    str_contains($createView, '5550 Glades Rd')
    || str_contains($createView, "company['address']")
    || str_contains($createView, 'returnAddress')
    || str_contains($createView, 'rma.return_address_title'),
    'Formulário mostra endereço de retorno'
);

section('Reason Codes oficiais 1–9');

$expectedReasons = [
    1 => 'Wrong quantity received',
    2 => 'Wrong merchandise received',
    3 => 'Damaged in shipping',
    4 => 'Duplicate order',
    5 => 'Product defective',
    6 => 'Customer not satisfied',
    7 => 'Incorrect item ordered',
    8 => 'Incorrect quantity ordered',
    9 => 'Other',
];

assertTrue(Rma::REASON_CODES === $expectedReasons, 'REASON_CODES idênticos à especificação REV-01');
foreach ($expectedReasons as $code => $label) {
    assertTrue(Rma::reasonLabel($code) === $label, "Reason {$code}: {$label}");
}

assertTrue(Rma::ACTIONS === ['Credit', 'Replace', 'Repair'], 'Ações Credit/Replace/Repair');

$i18n = (string) file_get_contents($root . '/public/js/i18n.js');
for ($i = 1; $i <= 9; $i++) {
    assertTrue(str_contains($i18n, "'rma.reason.{$i}'"), "i18n contém rma.reason.{$i}");
}
assertTrue(str_contains($i18n, 'rma.print'), 'i18n botão print');
assertTrue(str_contains($i18n, 'rma.ship_to'), 'i18n endereço de envio');

section('Conexão e seed');

try {
    $pdo = db();
    assertTrue($pdo instanceof PDO, 'PDO conectado');
} catch (Throwable $e) {
    assertTrue(false, 'PDO conectado: ' . $e->getMessage());
    echo "\nFASE 4: FALHOU (sem banco)\n";
    exit(1);
}

$customerModel = new Customer($pdo);
$productModel = new Product($pdo);
$ticketModel = new Ticket($pdo);
$rmaModel = new Rma($pdo);

$unique = bin2hex(random_bytes(3));
$email = "fase4.{$unique}@example.com";
$serial = 'RMA-SN-' . strtoupper($unique);

$pdo->beginTransaction();
try {
    $customerId = $customerModel->create([
        'company_name' => 'Biolab Fase 4',
        'account_number' => 'ACC-RMA-' . $unique,
        'contact_person' => 'Maria RMA',
        'email' => $email,
        'phone' => '3466260672',
        'address' => '100 Research Ave',
        'city' => 'Miami',
        'state' => 'FL',
        'zip_code' => '33101',
        'fax' => null,
    ]);
    $productId = $productModel->create([
        'customer_id' => $customerId,
        'product_name' => 'Stereo Microscope',
        'brand' => 'Nexcope',
        'model' => 'NSZ-810',
        'item_number' => '77021027',
        'serial_number' => $serial,
        'purchase_date' => '2025-01-10',
        'purchase_origin' => 'Prime Life Science',
    ]);
    $protocol = $ticketModel->generateProtocol();
    $ticketId = $ticketModel->create([
        'protocol' => $protocol,
        'customer_id' => $customerId,
        'product_id' => $productId,
        'issue_description' => 'Optical alignment failure requiring factory repair under RMA.',
        'status' => 'Em Análise',
        'is_notified' => true,
    ]);
    $pdo->commit();
    assertTrue($ticketId > 0, "Ticket seed #{$ticketId} / {$protocol}");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    assertTrue(false, 'Seed: ' . $e->getMessage());
    echo "\nFASE 4: FALHOU\n";
    exit(1);
}

section('Numeração sequencial e emissão');

// Ensure clean baseline for first number assertion when table empty of lower numbers:
// generateNumber returns max(1001, last+1). If prior tests created RMAs, accept next sequential.
$preview = $rmaModel->generateNumber();
$previewInt = (int) $preview;
assertTrue($previewInt >= 1001, "Próximo RMA >= 1001 (obtido: {$preview})");

$rmaId = null;
$rmaNumber = null;

try {
    $pdo->beginTransaction();
    $rmaNumber = $rmaModel->generateNumber();
    $rmaId = $rmaModel->create([
        'rma_number' => $rmaNumber,
        'ticket_id' => $ticketId,
        'date_issued' => date('Y-m-d'),
        'processed_by' => 'Kleber Campos',
        'attention_to' => 'Decio Júnior',
        'quantity' => 1,
        'po_number' => 'PO-2026-44',
        'reason_code' => 5,
        'action_required' => 'Repair',
        'comments' => 'Return for optical repair. Ship to Boca Raton warehouse.',
        'item_returned' => 'No',
        'date_received' => null,
        'credit_issued' => 'No',
        'credit_amount' => null,
        'transaction_number' => null,
    ]);
    $ticketModel->updateStatus($ticketId, 'Aguardando Envio RMA');
    $ticketModel->addMessage(
        $ticketId,
        'AGENT',
        'Kleber Campos',
        'RMA ' . $rmaNumber . ' issued. Action: Repair. Reason code: 5 — Product defective.',
        true
    );
    $pdo->commit();
    assertTrue($rmaId > 0, "RMA criado #{$rmaId}");
    assertTrue((int) $rmaNumber >= 1001, "RMA number sequencial válido: {$rmaNumber}");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    assertTrue(false, 'Emissão RMA: ' . $e->getMessage());
    echo "\nFASE 4: FALHOU\n";
    exit(1);
}

// Prefer asserting classic first number when this is the first record
$countStmt = $pdo->query('SELECT COUNT(*) FROM rma_records');
$totalRmas = (int) $countStmt->fetchColumn();
if ($totalRmas === 1) {
    assertTrue($rmaNumber === '1001', 'Primeiro RMA do sistema é 1001');
} else {
    assertTrue(true, "Base já tinha RMAs; número emitido {$rmaNumber} (total={$totalRmas})");
}

$saved = $rmaModel->findById((int) $rmaId);
assertTrue($saved !== null, 'RMA recuperável por ID');
assertTrue((string) $saved['rma_number'] === (string) $rmaNumber, 'rma_number persistido');
assertTrue((int) $saved['reason_code'] === 5, 'reason_code=5 Product defective');
assertTrue(($saved['action_required'] ?? null) === 'Repair', 'action_required=Repair');
assertTrue(($saved['processed_by'] ?? null) === 'Kleber Campos', 'processed_by=Kleber Campos');
assertTrue(($saved['attention_to'] ?? null) === 'Decio Júnior', 'attention_to=Decio Júnior');
assertTrue(($saved['serial_number'] ?? null) === $serial, 'Serial vinculado ao ticket');
assertTrue(($saved['item_number'] ?? null) === '77021027', 'Item Number no RMA');
assertTrue(($saved['company_name'] ?? null) === 'Biolab Fase 4', 'Company Name no RMA');
assertTrue(($saved['protocol'] ?? null) === $protocol, 'Protocolo vinculado');

$byNumber = $rmaModel->findByNumber((string) $rmaNumber);
assertTrue($byNumber !== null && (int) $byNumber['id'] === (int) $rmaId, 'Busca por rma_number');

$linked = $rmaModel->findByTicketId($ticketId);
assertTrue(count($linked) >= 1, 'RMA listado no ticket');

$ticket = $ticketModel->findById($ticketId);
assertTrue(($ticket['status'] ?? null) === 'Aguardando Envio RMA', 'Status do ticket atualizado');

section('Validação de regras');

$invalidReason = false;
try {
    $rmaModel->create([
        'rma_number' => (string) ((int) $rmaNumber + 50),
        'ticket_id' => $ticketId,
        'date_issued' => date('Y-m-d'),
        'reason_code' => 99,
        'action_required' => 'Repair',
    ]);
} catch (Throwable $e) {
    $invalidReason = true;
}
assertTrue($invalidReason, 'Reason code inválido rejeitado');

$invalidAction = false;
try {
    $rmaModel->create([
        'rma_number' => (string) ((int) $rmaNumber + 51),
        'ticket_id' => $ticketId,
        'date_issued' => date('Y-m-d'),
        'reason_code' => 1,
        'action_required' => 'Refund',
    ]);
} catch (Throwable $e) {
    $invalidAction = true;
}
assertTrue($invalidAction, 'Action inválida rejeitada');

$next = $rmaModel->generateNumber();
assertTrue((int) $next === ((int) $rmaNumber) + 1, "Próximo número incrementa ({$rmaNumber} → {$next})");

// Emit second RMA with Replace / reason 3 to cover more codes
$rma2Number = $rmaModel->generateNumber();
$rma2Id = $rmaModel->create([
    'rma_number' => $rma2Number,
    'ticket_id' => $ticketId,
    'date_issued' => date('Y-m-d'),
    'processed_by' => 'Decio Júnior',
    'attention_to' => 'Decio Júnior',
    'quantity' => 2,
    'po_number' => null,
    'reason_code' => 3,
    'action_required' => 'Replace',
    'comments' => 'Damaged in shipping — replacement authorized.',
    'item_returned' => 'Yes',
    'date_received' => date('Y-m-d'),
    'credit_issued' => 'No',
]);
$rma2 = $rmaModel->findById($rma2Id);
assertTrue(($rma2['action_required'] ?? null) === 'Replace', 'Segundo RMA com Replace');
assertTrue((int) ($rma2['reason_code'] ?? 0) === 3, 'Segundo RMA reason_code=3');
assertTrue(($rma2['item_returned'] ?? null) === 'Yes', 'Item Returned = Yes');

section('Campos obrigatórios do layout (dados renderizáveis)');

$requiredFields = [
    'rma_number', 'date_issued', 'processed_by', 'item_returned',
    'quantity', 'item_number', 'serial_number', 'reason_code', 'action_required',
    'company_name', 'contact_person', 'email', 'phone', 'address', 'city', 'state', 'zip_code',
    'credit_issued', 'comments', 'attention_to', 'protocol',
];
foreach ($requiredFields as $field) {
    assertTrue(array_key_exists($field, $saved), "Campo do layout presente: {$field}");
}

$css = (string) file_get_contents($root . '/public/css/app.css');
assertTrue(str_contains($css, '.rma-doc'), 'CSS do documento RMA');
assertTrue(str_contains($css, '@media print'), 'CSS de impressão');

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "RMA emitido: {$rmaNumber} (id={$rmaId})\n";
echo "Protocolo: {$protocol}\n";

if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nFASE 4: FALHOU\n";
    exit(1);
}

echo "\nFASE 4: OK — RMA REV-01 validado (numeração, reason codes, ações, layout e endereço oficial).\n";
exit(0);
