<?php

declare(strict_types=1);

/**
 * Support 2.0 — FASE 4: RMA REV-01 (snapshot, multi-item, versões, ciclo)
 *
 * Usage: php tests/test_phase4_rev01.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\TicketOrganizationSync;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Product;
use App\Models\Rma;
use App\Models\RmaItem;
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

echo "Prime Life Science Support 2.0 — FASE 4 RMA REV-01\n";
echo str_repeat('-', 56) . "\n";

section('Arquivos');

foreach ([
    'migrations/migrate_phase4.php',
    'src/Models/Rma.php',
    'src/Models/RmaItem.php',
    'src/Controllers/RmaController.php',
    'app/Modules/Rma/Views/create_rma.php',
    'app/Modules/Rma/Views/print_rma.php',
] as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

require_once $root . '/tests/support/project_files.php';
$index = app_route_blob($root);
assertTrue(str_contains($index, 'rma/lifecycle'), 'Rota rma/lifecycle');
assertTrue(str_contains($index, 'rma/revise'), 'Rota rma/revise');

$css = (string) file_get_contents($root . '/public/css/app.css');
assertTrue(str_contains($css, '.site-header'), 'Print CSS mira .site-header (não header genérico)');
assertTrue(!preg_match('/@media print\s*\{[^}]*^\s*header\s*,/m', $css), 'Print CSS não esconde header genérico do RMA');

$create = (string) file_get_contents($root . '/app/Modules/Rma/Views/create_rma.php');
assertTrue(str_contains($create, 'company_organization_id'), 'Form tem Company Name selecionável');
assertTrue(str_contains($create, 'item_quantity[]'), 'Form tem múltiplos itens');
assertTrue(str_contains($create, 'special_comments'), 'Form separa special comments');
assertTrue(str_contains($create, 'financial_comments'), 'Form separa financial comments');

$print = (string) file_get_contents($root . '/app/Modules/Rma/Views/print_rma.php');
assertTrue(str_contains($print, 'rma-doc__header'), 'Print mantém cabeçalho do documento');
assertTrue(str_contains($print, 'REV-01'), 'Print REV-01');
assertTrue(str_contains($print, 'replacement_serial'), 'Print replacement serial');

section('Estrutura DB');

$pdo = db();
foreach (['snapshot_json', 'company_organization_id', 'special_comments', 'financial_comments', 'status', 'version', 'parent_rma_id'] as $col) {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute(['rma_records', $col]);
    assertTrue((int) $stmt->fetchColumn() > 0, "Coluna rma_records.{$col}");
}
$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
);
$stmt->execute(['rma_items']);
assertTrue((int) $stmt->fetchColumn() > 0, 'Tabela rma_items');

$customerModel = new Customer($pdo);
$productModel = new Product($pdo);
$ticketModel = new Ticket($pdo);
$rmaModel = new Rma($pdo);
$itemModel = new RmaItem($pdo);
$orgModel = new Organization($pdo);
$sync = new TicketOrganizationSync($pdo);

$unique = bin2hex(random_bytes(3));
$nikon = $orgModel->findByNameAndType('Nikon', Organization::TYPE_DISTRIBUTOR);
assertTrue($nikon !== null, 'Nikon disponível para Company Name');

section('Seed ticket');

$pdo->beginTransaction();
try {
    $customerId = $customerModel->create([
        'company_name' => "Cliente RMA {$unique}",
        'account_number' => 'ACC-' . $unique,
        'contact_person' => 'Ana RMA',
        'email' => "rma.{$unique}@example.com",
        'phone' => '55119999',
        'address' => 'Rua RMA 10',
        'city' => 'São Paulo',
        'state' => 'SP',
        'zip_code' => '01000-000',
        'fax' => null,
    ]);
    $productId = $productModel->create([
        'customer_id' => $customerId,
        'product_name' => 'Microscope A',
        'brand' => 'Nikon',
        'model' => 'MA-1',
        'item_number' => '77021027',
        'serial_number' => 'SN-A-' . strtoupper($unique),
        'purchase_date' => '2025-02-01',
        'purchase_origin' => 'Nikon',
    ]);
    $protocol = $ticketModel->generateProtocol();
    $ticketId = $ticketModel->create([
        'protocol' => $protocol,
        'customer_id' => $customerId,
        'product_id' => $productId,
        'issue_description' => 'Defeito óptico exigindo RMA multi-item Fase 4.',
        'status' => 'Em Análise',
        'opened_by_channel' => 'end_customer',
    ]);
    $sync->syncNewTicket($ticketId, $customerId, [
        'company_name' => "Cliente RMA {$unique}",
        'account_number' => 'ACC-' . $unique,
        'contact_person' => 'Ana RMA',
        'email' => "rma.{$unique}@example.com",
        'phone' => '55119999',
        'address' => 'Rua RMA 10',
        'city' => 'São Paulo',
        'state' => 'SP',
        'zip_code' => '01000-000',
    ], 'Nikon', 'end_customer');
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    assertTrue(false, 'Seed: ' . $e->getMessage());
    exit(1);
}

$ticket = $ticketModel->findById($ticketId);
assertTrue($ticket !== null, "Ticket #{$ticketId}");

section('RMA 1 item + Company Name diferente do cliente');

$snapshot = Rma::buildSnapshot($nikon, $ticket, []);
assertTrue($snapshot['company_name'] === 'Nikon', 'Snapshot sugere Nikon');

$rmaNumber = $rmaModel->generateNumber();
$rmaId = $rmaModel->create([
    'rma_number' => $rmaNumber,
    'ticket_id' => $ticketId,
    'company_organization_id' => (int) $nikon['id'],
    'snapshot' => $snapshot,
    'date_issued' => date('Y-m-d'),
    'processed_by' => 'Kleber Campos',
    'attention_to' => 'Decio Júnior',
    'quantity' => 1,
    'po_number' => 'PO-1',
    'reason_code' => 5,
    'action_required' => 'Repair',
    'special_comments' => 'Special instructions for repair.',
    'financial_comments' => 'No credit yet.',
    'status' => 'issued',
]);
$itemModel->create([
    'rma_id' => $rmaId,
    'line_number' => 1,
    'quantity' => 1,
    'item_number' => '77021027',
    'description' => 'Microscope A (Nikon MA-1)',
    'po_number' => 'PO-1',
    'serial_number' => 'SN-A-' . strtoupper($unique),
    'reason_code' => 5,
    'action_required' => 'Repair',
]);

$saved = $rmaModel->findById($rmaId);
assertTrue($saved !== null && $saved['company_name'] === 'Nikon', 'Company Name impresso = Nikon (não cliente final)');
assertTrue(($saved['special_comments'] ?? '') === 'Special instructions for repair.', 'Special comments');
assertTrue(($saved['financial_comments'] ?? '') === 'No credit yet.', 'Financial comments');
$items = $itemModel->listByRma($rmaId);
assertTrue(count($items) === 1, 'RMA com 1 item');

$ticketAfter = $ticketModel->findById($ticketId);
assertTrue(($ticketAfter['status'] ?? '') !== 'Concluído', 'Chamado não encerrado ao emitir RMA');

section('RMA multi-item (Replace + Credit)');

$rma2Number = $rmaModel->generateNumber();
$rma2Id = $rmaModel->create([
    'rma_number' => $rma2Number,
    'ticket_id' => $ticketId,
    'company_organization_id' => (int) ($ticket['end_customer_organization_id'] ?? 0) ?: null,
    'snapshot' => Rma::buildSnapshot(null, $ticket, []),
    'date_issued' => date('Y-m-d'),
    'processed_by' => 'Decio Júnior',
    'quantity' => 2,
    'reason_code' => 3,
    'action_required' => 'Replace',
    'special_comments' => 'Multi-item shipment.',
    'status' => 'issued',
]);
$itemModel->create([
    'rma_id' => $rma2Id,
    'line_number' => 1,
    'quantity' => 1,
    'item_number' => '77021027',
    'description' => 'Microscope A',
    'serial_number' => 'SN-A-' . strtoupper($unique),
    'reason_code' => 3,
    'action_required' => 'Replace',
]);
$itemModel->create([
    'rma_id' => $rma2Id,
    'line_number' => 2,
    'quantity' => 1,
    'item_number' => '77029999',
    'description' => 'Accessory kit',
    'serial_number' => 'SN-B-' . strtoupper($unique),
    'reason_code' => 1,
    'action_required' => 'Credit',
]);
$multi = $itemModel->listByRma($rma2Id);
assertTrue(count($multi) === 2, 'RMA com vários itens');
$actions = array_column($multi, 'action_required');
assertTrue(in_array('Replace', $actions, true) && in_array('Credit', $actions, true), 'Troca + Crédito no mesmo RMA');

section('Ciclo: trânsito, recebimento, avaliação, substituição');

$rmaModel->updateLifecycle($rma2Id, [
    'status' => 'in_transit',
    'shipping_carrier' => 'FedEx',
    'tracking_number' => 'TRK-' . $unique,
    'shipped_at' => date('Y-m-d H:i:s'),
]);
$rmaModel->updateLifecycle($rma2Id, [
    'status' => 'received',
    'item_returned' => 'Yes',
    'date_received' => date('Y-m-d'),
]);
$rmaModel->updateLifecycle($rma2Id, [
    'status' => 'under_evaluation',
    'evaluated_at' => date('Y-m-d H:i:s'),
    'evaluation_notes' => 'Optics damaged; replacement approved.',
]);
$firstItemId = (int) $multi[0]['id'];
$itemModel->updateReplacementSerial($firstItemId, 'SN-REPL-' . strtoupper($unique));
$rmaModel->updateLifecycle($rma2Id, [
    'status' => 'replacement_approved',
]);
$rmaModel->updateLifecycle($rma2Id, [
    'status' => 'credit_approved',
    'credit_issued' => 'Yes',
    'credit_amount' => '150.00',
    'credit_date_issued' => date('Y-m-d'),
    'credit_issued_by' => 'Kleber Campos',
    'financial_comments' => 'Credit for accessory.',
]);

$cycled = $rmaModel->findById($rma2Id);
assertTrue(($cycled['status'] ?? '') === 'credit_approved', 'Status ciclo crédito');
assertTrue(($cycled['tracking_number'] ?? '') === 'TRK-' . $unique, 'Tracking registrado');
assertTrue(($cycled['item_returned'] ?? '') === 'Yes', 'Recebimento registrado');
assertTrue((float) ($cycled['credit_amount'] ?? 0) === 150.0, 'Crédito registrado');
$repl = $itemModel->listByRma($rma2Id)[0];
assertTrue(($repl['replacement_serial_number'] ?? '') === 'SN-REPL-' . strtoupper($unique), 'Série substituta');

$ticketStillOpen = $ticketModel->findById($ticketId);
assertTrue(($ticketStillOpen['status'] ?? '') !== 'Concluído', 'Chamado permanece aberto após ciclo RMA');

section('Revisão preserva versão anterior');

$parentRoot = $rmaId;
$revNumber = $rmaNumber . '-v2';
$revId = $rmaModel->create([
    'rma_number' => $revNumber,
    'ticket_id' => $ticketId,
    'company_organization_id' => (int) $nikon['id'],
    'snapshot' => $snapshot,
    'date_issued' => date('Y-m-d'),
    'processed_by' => 'Kleber Campos',
    'quantity' => 1,
    'reason_code' => 5,
    'action_required' => 'Repair',
    'special_comments' => 'Revised special comments.',
    'status' => 'issued',
    'version' => 2,
    'parent_rma_id' => $parentRoot,
    'revision_reason' => 'Corrected ship-to address',
]);
$itemModel->create([
    'rma_id' => $revId,
    'line_number' => 1,
    'quantity' => 1,
    'description' => 'Microscope A (Nikon MA-1)',
    'serial_number' => 'SN-A-' . strtoupper($unique),
    'reason_code' => 5,
    'action_required' => 'Repair',
]);

$original = $rmaModel->findById($rmaId);
$revised = $rmaModel->findById($revId);
assertTrue(($original['special_comments'] ?? '') === 'Special instructions for repair.', 'Versão anterior preservada');
assertTrue(($revised['version'] ?? 0) === 2, 'Nova versão = 2');
assertTrue(($revised['revision_reason'] ?? '') === 'Corrected ship-to address', 'Justificativa da revisão');
$versions = $rmaModel->listVersions($revId);
assertTrue(count($versions) >= 2, 'Histórico de versões com 2+ entradas');

$linked = $rmaModel->findByTicketId($ticketId);
assertTrue(count($linked) >= 3, 'Vários RMAs vinculados ao chamado');

section('Legado consultável');

$legacy = $pdo->query('SELECT id FROM rma_records ORDER BY id ASC LIMIT 1')->fetch();
if ($legacy) {
    $legacyRma = $rmaModel->findById((int) $legacy['id']);
    assertTrue($legacyRma !== null && !empty($legacyRma['company_name']), 'RMA histórico consultável');
    $legacyItems = $itemModel->listByRma((int) $legacy['id']);
    assertTrue(count($legacyItems) >= 1, 'RMA histórico tem item backfill');
} else {
    assertTrue(true, 'Sem RMA legado prévio');
}

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";

if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nFASE 4 REV-01: FALHOU\n";
    exit(1);
}

echo "\nFASE 4 REV-01: OK — snapshot Company Name, multi-item, ciclo troca/crédito, versões e legado.\n";
exit(0);
