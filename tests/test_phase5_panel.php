<?php

declare(strict_types=1);

/**
 * Support 2.0 — FASE 5: painel, filtros, indicadores e histórico
 *
 * Usage: php tests/test_phase5_panel.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\DashboardMetrics;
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

echo "Prime Life Science Support 2.0 — FASE 5 Panel & Metrics\n";
echo str_repeat('-', 56) . "\n";

section('Arquivos');

foreach ([
    'src/Helpers/DashboardMetrics.php',
    'src/Controllers/AdminController.php',
    'app/Modules/Dashboard/Views/dashboard.php',
    'app/Modules/Equipment/Views/equipment.php',
] as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

require_once $root . '/tests/support/project_files.php';
$index = app_route_blob($root);
assertTrue(str_contains($index, 'admin/equipment'), 'Rota admin/equipment');
assertTrue(str_contains($index, 'admin/export'), 'Rota admin/export');

$dash = (string) file_get_contents($root . '/app/Modules/Dashboard/Views/dashboard.php');
assertTrue(str_contains($dash, 'distributor_id'), 'Dashboard filtra distribuidor');
assertTrue(str_contains($dash, 'customer_org_id'), 'Dashboard filtra cliente final');
assertTrue(str_contains($dash, 'assigned_to'), 'Dashboard filtra técnico');
assertTrue(str_contains($dash, 'queue'), 'Dashboard tem filas');
assertTrue(str_contains($dash, 'admin/export'), 'Dashboard export CSV');
assertTrue(str_contains($dash, 'dashboard.queue.unassigned'), 'Indicador sem responsável');
assertTrue(str_contains($dash, 'dashboard.queue.duplicate'), 'Indicador de duplicados');
assertTrue(!str_contains($dash, 'admin.by_distributor'), 'Card por distribuidor removido');
assertTrue(!str_contains($dash, 'metric_criteria'), 'Acordeão de critérios removido');

$i18n = (string) file_get_contents($root . '/public/js/i18n.js');
assertTrue(str_contains($i18n, 'admin.metric.stale'), 'i18n indicador stale');
assertTrue(str_contains($i18n, 'admin.equipment'), 'i18n equipamento');

$metricsHelper = (string) file_get_contents($root . '/app/Modules/Dashboard/Services/DashboardMetrics.php');
assertTrue(str_contains($metricsHelper, 'Calculation criteria'), 'Critérios documentados no helper');

section('Seed e filtros');

$pdo = db();
$ticketModel = new Ticket($pdo);
$customerModel = new Customer($pdo);
$productModel = new Product($pdo);
$orgModel = new Organization($pdo);
$rmaModel = new Rma($pdo);
$itemModel = new RmaItem($pdo);
$sync = new TicketOrganizationSync($pdo);
$metrics = new DashboardMetrics($pdo);

$unique = bin2hex(random_bytes(3));
$nikon = $orgModel->findByNameAndType('Nikon', Organization::TYPE_DISTRIBUTOR);
assertTrue($nikon !== null, 'Nikon seed');

$pdo->beginTransaction();
try {
    $customerId = $customerModel->create([
        'company_name' => "Cliente Painel {$unique}",
        'account_number' => 'P5-' . $unique,
        'contact_person' => 'Paulo Painel',
        'email' => "painel.{$unique}@example.com",
        'phone' => '55110000',
        'address' => 'Rua Painel',
        'city' => 'Campinas',
        'state' => 'SP',
        'zip_code' => '13000-000',
        'fax' => null,
    ]);
    $serial = 'SN-P5-' . strtoupper($unique);
    $productId = $productModel->create([
        'customer_id' => $customerId,
        'product_name' => 'Equipamento Painel',
        'brand' => 'Nikon',
        'model' => 'P5',
        'item_number' => '7702',
        'serial_number' => $serial,
        'purchase_date' => '2025-03-01',
        'purchase_origin' => 'Nikon',
    ]);
    $protocol = $ticketModel->generateProtocol();
    $ticketId = $ticketModel->create([
        'protocol' => $protocol,
        'customer_id' => $customerId,
        'product_id' => $productId,
        'issue_description' => 'Chamado para validação do painel Fase 5 com indicadores.',
        'status' => 'Aberto',
        'opened_by_channel' => 'end_customer',
    ]);
    $sync->syncNewTicket($ticketId, $customerId, [
        'company_name' => "Cliente Painel {$unique}",
        'account_number' => 'P5-' . $unique,
        'contact_person' => 'Paulo Painel',
        'email' => "painel.{$unique}@example.com",
        'phone' => '55110000',
        'address' => 'Rua Painel',
        'city' => 'Campinas',
        'state' => 'SP',
        'zip_code' => '13000-000',
    ], 'Nikon', 'end_customer');
    $ticketModel->assignTo($ticketId, 'Kleber Campos');
    $ticketModel->addMessage($ticketId, 'AGENT', 'Kleber Campos', 'Primeira resposta do painel Fase 5.', false);

    // Force stale updated_at
    $pdo->prepare('UPDATE tickets SET updated_at = DATE_SUB(NOW(), INTERVAL 10 DAY) WHERE id = :id')
        ->execute(['id' => $ticketId]);

    $rmaNumber = $rmaModel->generateNumber();
    $rmaId = $rmaModel->create([
        'rma_number' => $rmaNumber,
        'ticket_id' => $ticketId,
        'snapshot' => ['company_name' => 'Nikon'],
        'date_issued' => date('Y-m-d'),
        'processed_by' => 'Kleber Campos',
        'quantity' => 1,
        'reason_code' => 5,
        'action_required' => 'Repair',
        'status' => 'issued',
    ]);
    $itemModel->create([
        'rma_id' => $rmaId,
        'line_number' => 1,
        'quantity' => 1,
        'description' => 'Equipamento Painel',
        'serial_number' => $serial,
        'reason_code' => 5,
        'action_required' => 'Repair',
    ]);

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

$byDist = $ticketModel->listFiltered(null, null, [
    'distributor_organization_id' => (int) $nikon['id'],
]);
$foundDist = false;
foreach ($byDist as $row) {
    if ((int) $row['id'] === $ticketId) {
        $foundDist = true;
        break;
    }
}
assertTrue($foundDist, 'Filtro por distribuidor encontra ticket');

$byAgent = $ticketModel->listFiltered(null, null, ['assigned_to' => 'Kleber Campos']);
$foundAgent = false;
foreach ($byAgent as $row) {
    if ((int) $row['id'] === $ticketId) {
        $foundAgent = true;
        break;
    }
}
assertTrue($foundAgent, 'Filtro por técnico encontra ticket');

$byProtocol = $ticketModel->listFiltered(null, $protocol);
assertTrue(count($byProtocol) === 1 && (int) $byProtocol[0]['id'] === $ticketId, 'Busca por protocolo');

$bySerial = $ticketModel->listFiltered(null, $serial);
assertTrue(count($bySerial) >= 1, 'Busca por número de série');

$byRma = $ticketModel->listFiltered(null, null, ['rma_number' => $rmaNumber]);
$foundRma = false;
foreach ($byRma as $row) {
    if ((int) $row['id'] === $ticketId) {
        $foundRma = true;
        break;
    }
}
assertTrue($foundRma, 'Busca/filtro por número de RMA');

$rmaQueue = $ticketModel->listFiltered(null, null, ['queue' => 'rma']);
$foundQueue = false;
foreach ($rmaQueue as $row) {
    if ((int) $row['id'] === $ticketId) {
        $foundQueue = true;
        break;
    }
}
assertTrue($foundQueue, 'Fila RMA inclui ticket com RMA');

$stale = $ticketModel->listFiltered(null, null, ['queue' => 'stale', 'stale_days' => 7]);
$foundStale = false;
foreach ($stale as $row) {
    if ((int) $row['id'] === $ticketId) {
        $foundStale = true;
        break;
    }
}
assertTrue($foundStale, 'Fila sem atualização inclui ticket stale');

$custOrgId = (int) ($ticket['end_customer_organization_id'] ?? 0);
if ($custOrgId > 0) {
    $byCust = $ticketModel->listFiltered(null, null, ['end_customer_organization_id' => $custOrgId]);
    $foundCust = false;
    foreach ($byCust as $row) {
        if ((int) $row['id'] === $ticketId) {
            $foundCust = true;
            break;
        }
    }
    assertTrue($foundCust, 'Filtro por cliente final');
} else {
    assertTrue(false, 'Ticket sem end_customer_organization_id');
}

section('Indicadores');

$summary = $metrics->summary(7);
assertTrue(isset($summary['criteria']['stale']), 'Critério stale documentado');
assertTrue(isset($summary['criteria']['first_response']), 'Critério first_response documentado');
assertTrue(isset($summary['criteria']['completion']), 'Critério completion documentado');
assertTrue((int) $summary['stale_count'] >= 1, 'Indicador stale >= 1');
assertTrue((int) $summary['rma_queue_count'] >= 1, 'Indicador fila RMA >= 1');
assertTrue($summary['avg_first_response_hours'] === null || is_float($summary['avg_first_response_hours']), 'Média 1ª resposta calculável');
assertTrue(is_array($summary['by_distributor']), 'Indicador por distribuidor');
assertTrue(is_array($summary['by_end_customer']), 'Indicador por cliente');

$distHit = false;
foreach ($summary['by_distributor'] as $row) {
    if ((int) $row['organization_id'] === (int) $nikon['id'] && (int) $row['total'] >= 1) {
        $distHit = true;
        break;
    }
}
assertTrue($distHit, 'Nikon aparece nos indicadores por distribuidor');

section('Histórico por equipamento');

$history = $ticketModel->historyBySerial($serial);
assertTrue($history['serial'] === $serial, 'Histórico serial');
assertTrue(count($history['tickets']) >= 1, 'Histórico lista chamado');
assertTrue(count($history['rmas']) >= 1, 'Histórico lista RMA');

section('Permissões de exportação (código)');

$adminCtrl = (string) file_get_contents($root . '/app/Modules/Tickets/Controllers/AdminController.php');
assertTrue(str_contains($adminCtrl, "requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT])"), 'Export/equipment restritos a Prime');
assertTrue(str_contains($adminCtrl, 'function export'), 'Método export existe');

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Protocolo: {$protocol}\n";
echo "Serial: {$serial}\n";
echo "RMA: {$rmaNumber}\n";

if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nFASE 5: FALHOU\n";
    exit(1);
}

echo "\nFASE 5: OK — filas, filtros, buscas, indicadores, histórico por série e exportação.\n";
exit(0);
