<?php

declare(strict_types=1);

/**
 * Notificações — ETAPA 3: abertura, atribuição e claim.
 *
 * Usage: php tests/test_notifications_etapa3.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\TicketNotifier;
use App\Helpers\TicketOrganizationSync;
use App\Models\Customer;
use App\Models\NotificationOutbox;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;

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

echo "Prime Life Science — Notifications ETAPA 3\n";
echo str_repeat('-', 52) . "\n";

$config = app_config();
$pdo = db();

section('Arquivos e rotas');

foreach ([
    'migrations/migrate_notifications_etapa3.php',
    'src/Helpers/NotificationTemplates.php',
    'src/Helpers/TicketNotifier.php',
] as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

require_once $root . '/tests/support/project_files.php';
$index = app_route_blob($root);
assertTrue(str_contains($index, "'admin/assign'"), 'Rota admin/assign');
assertTrue(str_contains($index, "'admin/claim'"), 'Rota admin/claim');

$detail = (string) file_get_contents($root . '/app/Modules/Tickets/Views/ticket_detail.php');
assertTrue(str_contains($detail, 'admin/assign'), 'UI formulário atribuição');
assertTrue(str_contains($detail, 'admin/claim'), 'UI assumir chamado');

$storeSrc = (string) file_get_contents($root . '/app/Modules/Portal/Controllers/TicketController.php');
assertTrue(str_contains($storeSrc, "'ticket.created'"), 'Abertura publica ticket.created');
assertTrue(!str_contains($storeSrc, 'TicketNotifier'), 'Abertura não importa Notifications');

section('Migração');

require $root . '/migrations/migrate_notifications_etapa2.php';
require $root . '/migrations/migrate_notifications_etapa3.php';

$col = $pdo->prepare(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tickets' AND COLUMN_NAME = 'assigned_to_user_id'"
);
$col->execute();
assertTrue((int) $col->fetchColumn() === 1, 'Coluna assigned_to_user_id');

$col2 = $pdo->prepare(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tickets' AND COLUMN_NAME = 'assigned_at'"
);
$col2->execute();
assertTrue((int) $col2->fetchColumn() === 1, 'Coluna assigned_at');

section('Seed staff de teste');

$userModel = new User($pdo);
$suffix = bin2hex(random_bytes(3));
$agentAEmail = "agent.a.{$suffix}@example.com";
$agentBEmail = "agent.b.{$suffix}@example.com";
$agentAId = $userModel->create("Agent A {$suffix}", $agentAEmail, 'TestPass-2026!', 'agent', true);
$agentBId = $userModel->create("Agent B {$suffix}", $agentBEmail, 'TestPass-2026!', 'agent', true);
assertTrue($agentAId > 0 && $agentBId > 0, 'Dois agentes de teste criados');

$staff = $userModel->listStaff(true);
$staffEmails = array_map(static fn ($u) => strtolower((string) $u['email']), $staff);
assertTrue(in_array($agentAEmail, $staffEmails, true), 'listStaff inclui Agent A');

section('Abertura → confirmação + internos');

$svcConfig = $config;
$svcConfig['mail'] = [
    'host' => '',
    'force_local_log' => true,
    'from_address' => 'support@primelifescience.com',
    'from_name' => 'Prime Life Science Support',
];
$svcConfig['notifications'] = [
    'enabled' => true,
    'max_attempts' => 5,
    'batch_size' => 50,
    'process_after_enqueue' => true,
    'homologation_mode' => false,
    'homologation_recipients' => '',
];

$customerModel = new Customer($pdo);
$productModel = new Product($pdo);
$ticketModel = new Ticket($pdo);
$eventModel = new TicketEvent($pdo);

$customerId = $customerModel->create([
    'company_name' => 'Distro Open Co ' . $suffix,
    'account_number' => 'ACC-' . $suffix,
    'contact_person' => 'Contato Distro',
    'email' => "distro.open.{$suffix}@example.com",
    'phone' => '11999990000',
    'address' => 'Rua Teste 1',
    'city' => 'São Paulo',
    'state' => 'SP',
    'zip_code' => '01000-000',
    'fax' => '',
]);
$productId = $productModel->create([
    'customer_id' => $customerId,
    'product_name' => 'Microscope X',
    'brand' => 'Prime',
    'model' => 'MX-1',
    'item_number' => 'IT-1',
    'serial_number' => 'SN-E3-' . $suffix,
    'purchase_date' => '2025-01-01',
    'purchase_origin' => 'Nikon',
]);
$protocol = $ticketModel->generateProtocol();
$ticketId = $ticketModel->create([
    'protocol' => $protocol,
    'customer_id' => $customerId,
    'product_id' => $productId,
    'issue_description' => 'Falha óptica durante calibração — etapa 3',
    'status' => 'Aberto',
    'is_notified' => false,
    'opened_by_channel' => 'distributor',
]);
(new TicketOrganizationSync($pdo))->syncNewTicket(
    $ticketId,
    $customerId,
    [
        'company_name' => 'Distro Open Co ' . $suffix,
        'account_number' => 'ACC-' . $suffix,
        'contact_person' => 'Contato Distro',
        'email' => "distro.open.{$suffix}@example.com",
        'phone' => '11999990000',
        'address' => 'Rua Teste 1',
        'city' => 'São Paulo',
        'state' => 'SP',
        'zip_code' => '01000-000',
        'fax' => '',
    ],
    'Nikon',
    'distributor'
);
$eventModel->record($ticketId, 'opened', 'Ticket opened via distributor', 'client', 'Contato Distro');

$ticket = $ticketModel->findById($ticketId);
assertTrue($ticket !== null, 'Ticket criado');
assertTrue(empty($ticket['assigned_to_user_id']), 'Sem responsável na abertura');
assertTrue((int) ($ticket['is_notified'] ?? 1) === 0, 'Na fila de novos (is_notified=0)');

$notifier = new TicketNotifier($pdo, $svcConfig);
$openResult = $notifier->onTicketOpened($ticket, 'invite-plain-' . $suffix, 'pt-BR');

assertTrue(!empty($openResult['confirmation']['ok']), 'Confirmação enfileirada');
assertTrue(($openResult['internal_count'] ?? 0) >= 1, 'Internos notificados (>=1)');

$outbox = new NotificationOutbox($pdo);
$hist = $outbox->listByTicket($ticketId, 200);
$hasConfirm = false;
$hasInternalA = false;
$hasInvite = false;
foreach ($hist as $row) {
    if (($row['template_key'] ?? '') === 'ticket_opened_confirmation'
        && ($row['recipient_email'] ?? '') === "distro.open.{$suffix}@example.com") {
        $hasConfirm = true;
        assertTrue(($row['status'] ?? '') === 'sent', 'Confirmação enviada (local_log)');
    }
    if (($row['template_key'] ?? '') === 'ticket_opened_internal'
        && ($row['recipient_email'] ?? '') === $agentAEmail) {
        $hasInternalA = true;
        assertTrue(str_contains((string) $row['subject'], $protocol), 'Interno contém protocolo');
        assertTrue(str_contains((string) $row['body_html'], 'admin/ticket'), 'Interno contém link');
        assertTrue(($row['visibility'] ?? '') === 'PRIVATE_INTERNAL', 'Interno PRIVATE_INTERNAL');
    }
    if (($row['template_key'] ?? '') === 'ticket_invite') {
        $hasInvite = true;
    }
}
assertTrue($hasConfirm, 'Histórico tem confirmação ao solicitante');
assertTrue($hasInternalA, 'Histórico tem notificação ao Agent A');
assertTrue($hasInvite, 'Histórico tem convite de acesso');

// Dedupe: second open notify should not duplicate confirmation
$openAgain = $notifier->onTicketOpened($ticket, null, 'pt-BR');
assertTrue(!empty($openAgain['confirmation']['duplicate']), 'Confirmação duplicada bloqueada');

section('Atribuição pelo administrador');

$okAssign = $ticketModel->assignToUser($ticketId, $agentAId, "Agent A {$suffix}");
assertTrue($okAssign, 'assignToUser Agent A');
$assigned = $ticketModel->findById($ticketId);
assertTrue((int) ($assigned['assigned_to_user_id'] ?? 0) === $agentAId, 'assigned_to_user_id = A');
assertTrue(($assigned['assigned_to'] ?? '') === "Agent A {$suffix}", 'assigned_to name sincronizado');
assertTrue(!empty($assigned['assigned_at']), 'assigned_at preenchido');

$eventModel->record(
    $ticketId,
    'assigned',
    'Assigned to Agent A',
    'agent',
    'Admin',
    'PRIVATE_INTERNAL',
    ['to_user_id' => $agentAId]
);

$assignMail = $notifier->onTicketAssigned(
    $assigned,
    ['id' => $agentAId, 'name' => "Agent A {$suffix}", 'email' => $agentAEmail],
    'pt-BR',
    false
);
assertTrue(!empty($assignMail['ok']), 'E-mail de atribuição enfileirado');

$hist2 = $outbox->listByTicket($ticketId, 200);
$foundAssign = false;
$externalAssignLeak = false;
foreach ($hist2 as $row) {
    if (($row['template_key'] ?? '') === 'ticket_assigned'
        && ($row['recipient_email'] ?? '') === $agentAEmail) {
        $foundAssign = true;
        assertTrue(($row['visibility'] ?? '') === 'PRIVATE_INTERNAL', 'Atribuição é interna');
    }
    if (($row['template_key'] ?? '') === 'ticket_assigned'
        && ($row['recipient_email'] ?? '') === "distro.open.{$suffix}@example.com") {
        $externalAssignLeak = true;
    }
}
assertTrue($foundAssign, 'Notificação de atribuição ao Agent A');
assertTrue(!$externalAssignLeak, 'Atribuição NÃO notifica solicitante externo');

section('Claim concorrente');

// Prepare unassigned ticket for claim race
$protocol2 = $ticketModel->generateProtocol();
$ticket2Id = $ticketModel->create([
    'protocol' => $protocol2,
    'customer_id' => $customerId,
    'product_id' => $productId,
    'issue_description' => 'Claim race ticket',
    'status' => 'Aberto',
    'is_notified' => false,
    'opened_by_channel' => 'end_customer',
]);

$claimA = $ticketModel->claimForUser($ticket2Id, $agentAId, "Agent A {$suffix}");
$claimB = $ticketModel->claimForUser($ticket2Id, $agentBId, "Agent B {$suffix}");
assertTrue($claimA === true, 'Primeiro claim (A) sucede');
assertTrue($claimB === false, 'Segundo claim (B) bloqueado');

$claimed = $ticketModel->findById($ticket2Id);
assertTrue((int) ($claimed['assigned_to_user_id'] ?? 0) === $agentAId, 'Vencedor do claim é Agent A');

$claimMail = $notifier->onTicketAssigned(
    $claimed,
    ['id' => $agentAId, 'name' => "Agent A {$suffix}", 'email' => $agentAEmail],
    'pt-BR',
    true
);
assertTrue(!empty($claimMail['ok']), 'E-mail de claim enfileirado');
$claimRow = $outbox->findById((int) ($claimMail['id'] ?? 0));
assertTrue(str_contains((string) ($claimRow['subject'] ?? ''), 'assumiu')
    || str_contains((string) ($claimRow['subject'] ?? ''), 'claimed')
    || str_contains((string) ($claimRow['subject'] ?? ''), 'Você'), 'Assunto de claim');

section('Reassign');

$ticketModel->assignToUser($ticketId, $agentBId, "Agent B {$suffix}");
$re = $ticketModel->findById($ticketId);
assertTrue((int) ($re['assigned_to_user_id'] ?? 0) === $agentBId, 'Reatribuído para B');
$reMail = $notifier->onTicketAssigned(
    $re,
    ['id' => $agentBId, 'name' => "Agent B {$suffix}", 'email' => $agentBEmail],
    'pt-BR',
    false
);
assertTrue(!empty($reMail['ok']) && empty($reMail['duplicate']), 'Reatribuição gera nova notificação');

echo "\n" . str_repeat('-', 52) . "\n";
echo "Passed: {$passed} | Failed: {$failed}\n";
if ($failed > 0) {
    echo "Failures:\n- " . implode("\n- ", $errors) . "\n";
    exit(1);
}
echo "ETAPA 3 OK\n";
exit(0);
