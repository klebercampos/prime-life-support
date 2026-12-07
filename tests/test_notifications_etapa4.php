<?php

declare(strict_types=1);

/**
 * Notificações — ETAPA 4: mensagens, anexos, status, transferência, encerramento.
 *
 * Usage: php tests/test_notifications_etapa4.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\TicketNotifier;
use App\Helpers\Visibility;
use App\Models\AccessToken;
use App\Models\Customer;
use App\Models\NotificationOutbox;
use App\Models\Product;
use App\Models\Rma;
use App\Models\Ticket;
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

echo "Prime Life Science — Notifications ETAPA 4\n";
echo str_repeat('-', 52) . "\n";

$config = app_config();
$pdo = db();

section('Arquivos');

foreach ([
    'migrations/migrate_notifications_etapa4.php',
    'src/Helpers/NotificationRecipients.php',
] as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

$adminSrc = (string) file_get_contents($root . '/app/Modules/Tickets/Controllers/AdminController.php');
assertTrue(str_contains($adminSrc, "'ticket.status_changed'"), 'Admin status publica evento');
assertTrue(str_contains($adminSrc, "'message.created'"), 'Admin reply publica evento');
assertTrue(str_contains($adminSrc, "'ticket.assigned'"), 'Atribuição publica evento');
assertTrue(!str_contains($adminSrc, 'function notifyByVisibility'), 'notifyByVisibility removido');
assertTrue(!str_contains($adminSrc, 'TicketNotifier'), 'Admin não importa Notifications');

$listener = (string) file_get_contents($root . '/app/Modules/Notifications/Listeners/DomainListener.php');
assertTrue(str_contains($listener, 'onStatusChanged'), 'Notificações escutam mudança de status');
assertTrue(str_contains($listener, 'onNewMessage'), 'Notificações escutam mensagem');
assertTrue(str_contains($listener, 'onResponsibilityTransferred'), 'Transferência notifica o responsável anterior');

$ticketSrc = (string) file_get_contents($root . '/app/Modules/Portal/Controllers/TicketController.php');
assertTrue(str_contains($ticketSrc, "'message.created'"), 'Cliente message publica evento');
assertTrue(str_contains($ticketSrc, "'attachment.added'"), 'Anexos publicam evento');

section('Migração');

require $root . '/migrations/migrate_notifications_etapa2.php';
require $root . '/migrations/migrate_notifications_etapa3.php';
require $root . '/migrations/migrate_notifications_etapa4.php';

assertTrue(in_array('Aguardando Informações', Ticket::STATUSES, true), 'Status Aguardando Informações');

$col = $pdo->query(
    "SELECT COUNT(*) FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tickets' AND COLUMN_NAME = 'closed_at'"
)->fetchColumn();
assertTrue((int) $col === 1, 'Coluna closed_at');

section('Fixtures');

$suffix = bin2hex(random_bytes(3));
$userModel = new User($pdo);
$agentEmail = "agent.e4.{$suffix}@example.com";
$agent2Email = "agent2.e4.{$suffix}@example.com";
$customerEmail = "cliente.e4.{$suffix}@example.com";
$distroEmail = "distro.e4.{$suffix}@example.com";
$agentId = $userModel->create("Agent E4 {$suffix}", $agentEmail, 'TestPass-2026!', 'agent', true);
$agent2Id = $userModel->create("Agent2 E4 {$suffix}", $agent2Email, 'TestPass-2026!', 'agent', true);

$customerModel = new Customer($pdo);
$productModel = new Product($pdo);
$ticketModel = new Ticket($pdo);

$customerId = $customerModel->create([
    'company_name' => 'Cliente E4 ' . $suffix,
    'account_number' => 'E4-' . $suffix,
    'contact_person' => 'Cliente Teste',
    'email' => $customerEmail,
    'phone' => '11988887777',
    'address' => 'Rua E4',
    'city' => 'Campinas',
    'state' => 'SP',
    'zip_code' => '13000-000',
    'fax' => '',
]);
$productId = $productModel->create([
    'customer_id' => $customerId,
    'product_name' => 'Scope E4',
    'brand' => 'Prime',
    'model' => 'E4',
    'item_number' => 'E4-1',
    'serial_number' => 'SN-E4-' . $suffix,
    'purchase_date' => '2025-06-01',
    'purchase_origin' => 'Nikon',
]);
$protocol = $ticketModel->generateProtocol();
$ticketId = $ticketModel->create([
    'protocol' => $protocol,
    'customer_id' => $customerId,
    'product_id' => $productId,
    'issue_description' => 'Problema etapa 4',
    'status' => 'Aberto',
    'is_notified' => false,
    'opened_by_channel' => 'end_customer',
]);
$ticketModel->assignToUser($ticketId, $agentId, "Agent E4 {$suffix}");

$tokenModel = new AccessToken($pdo);
$tokenModel->create(
    AccessToken::PURPOSE_INVITE,
    $ticketId,
    null,
    $distroEmail,
    null,
    86400,
    'distributor'
);

$ticket = $ticketModel->findById($ticketId);
assertTrue($ticket !== null, 'Ticket fixture OK');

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
$notifier = new TicketNotifier($pdo, $svcConfig);
$outbox = new NotificationOutbox($pdo);

section('Nova mensagem (visibilidade externa)');

$msgId = $ticketModel->addMessage($ticketId, 'AGENT', "Agent E4 {$suffix}", 'Precisamos validar o serial.', false, Visibility::ALL_PARTICIPANTS);
$msgResult = $notifier->onNewMessage($ticket, 'Precisamos validar o serial.', Visibility::ALL_PARTICIPANTS, 'pt-BR', $agentEmail, $msgId);
assertTrue(($msgResult['sent'] ?? 0) >= 1, 'Mensagem externa notifica >=1');

$hist = $outbox->listByTicket($ticketId, 300);
$toCustomer = false;
$toDistro = false;
$dupCheck = 0;
foreach ($hist as $row) {
    if (($row['template_key'] ?? '') !== 'ticket_message') {
        continue;
    }
    if (($row['recipient_email'] ?? '') === $customerEmail) {
        $toCustomer = true;
    }
    if (($row['recipient_email'] ?? '') === $distroEmail) {
        $toDistro = true;
    }
    if ((string) ($row['meta_json'] ?? '') !== '' && str_contains((string) $row['meta_json'], (string) $msgId)) {
        $dupCheck++;
    }
}
assertTrue($toCustomer, 'Cliente recebe nova mensagem');
assertTrue($toDistro, 'Distribuidor convidado recebe nova mensagem');

$msgDup = $notifier->onNewMessage($ticket, 'Precisamos validar o serial.', Visibility::ALL_PARTICIPANTS, 'pt-BR', $agentEmail, $msgId);
assertTrue(($msgDup['sent'] ?? 0) === 0, 'Mensagem duplicada não reenvia');

section('Nota interna NÃO vaza');

$internalId = $ticketModel->addMessage($ticketId, 'AGENT', "Agent E4 {$suffix}", 'Custo interno confidencial', true, Visibility::PRIVATE_INTERNAL);
$internalResult = $notifier->onNewMessage(
    $ticket,
    'Custo interno confidencial',
    Visibility::PRIVATE_INTERNAL,
    'pt-BR',
    $agentEmail,
    $internalId
);
assertTrue(($internalResult['sent'] ?? 0) === 0 && !empty($internalResult['skipped_internal']), 'Nota interna não gera e-mail');

$hist2 = $outbox->listByTicket($ticketId, 300);
$internalLeak = false;
$internalToStaff = false;
foreach ($hist2 as $row) {
    if (($row['template_key'] ?? '') !== 'ticket_message') {
        continue;
    }
    if (($row['visibility'] ?? '') !== Visibility::PRIVATE_INTERNAL) {
        continue;
    }
    $to = (string) ($row['recipient_email'] ?? '');
    if ($to === $customerEmail || $to === $distroEmail) {
        $internalLeak = true;
    }
    if ($to === $agent2Email) {
        $internalToStaff = true;
    }
}
assertTrue(!$internalLeak, 'Nota interna não enviada a cliente/distribuidor');
assertTrue(!$internalToStaff, 'Nota interna não chega a outro agente');

section('Anexo interno vs externo');

$attExt = $notifier->onAttachmentAdded($ticket, 'foto-externa.jpg', Visibility::ALL_PARTICIPANTS, 'pt-BR', $agentEmail, 900001);
$attInt = $notifier->onAttachmentAdded($ticket, 'nota-interna.pdf', Visibility::PRIVATE_INTERNAL, 'pt-BR', $agentEmail, 900002);
assertTrue(($attExt['sent'] ?? 0) >= 1, 'Anexo externo notifica');
assertTrue(!empty($attInt['skipped']), 'Anexo interno skipped para externos');
assertTrue(($attInt['sent'] ?? 0) === 0, 'Anexo interno sent=0');

$hist3 = $outbox->listByTicket($ticketId, 300);
$attLeak = false;
$attOk = false;
foreach ($hist3 as $row) {
    if (($row['template_key'] ?? '') !== 'ticket_attachment') {
        continue;
    }
    if (str_contains((string) ($row['body_html'] ?? ''), 'nota-interna.pdf')
        && in_array(($row['recipient_email'] ?? ''), [$customerEmail, $distroEmail], true)) {
        $attLeak = true;
    }
    if (str_contains((string) ($row['body_html'] ?? ''), 'foto-externa.jpg')
        && ($row['recipient_email'] ?? '') === $customerEmail) {
        $attOk = true;
    }
}
assertTrue($attOk, 'Cliente notificado do anexo externo');
assertTrue(!$attLeak, 'Anexo interno não vazou');

section('Status / solicitação / encerramento');

$ticketModel->updateStatus($ticketId, 'Aguardando Informações');
$tInfo = $ticketModel->findById($ticketId);
$infoRes = $notifier->onStatusChanged($tInfo, 'Aberto', 'Aguardando Informações', 'pt-BR', $agentEmail);
assertTrue(($infoRes['sent'] ?? 0) >= 1, 'Solicitação de info notifica');

$hasInfoTpl = false;
foreach ($outbox->listByTicket($ticketId, 300) as $row) {
    if (($row['template_key'] ?? '') === 'ticket_info_requested'
        && ($row['recipient_email'] ?? '') === $customerEmail) {
        $hasInfoTpl = true;
    }
}
assertTrue($hasInfoTpl, 'Template solicitação de informação ao cliente');

$ticketModel->updateStatus($ticketId, 'Em Análise');
$generic = $notifier->onStatusChanged(
    $ticketModel->findById($ticketId),
    'Aguardando Informações',
    'Em Análise',
    'pt-BR',
    $agentEmail
);
assertTrue(($generic['sent'] ?? 0) >= 1, 'Status genérico notifica');

// Create RMA and ensure closing ticket does not close RMA
$rmaModel = new Rma($pdo);
$rmaNumber = $rmaModel->generateNumber();
$rmaId = $rmaModel->create([
    'rma_number' => $rmaNumber,
    'ticket_id' => $ticketId,
    'date_issued' => date('Y-m-d'),
    'processed_by' => "Agent E4 {$suffix}",
    'attention_to' => 'Decio Júnior',
    'quantity' => 1,
    'reason_code' => 1,
    'action_required' => 'Repair',
    'status' => 'issued',
    'snapshot' => [
        'company_name' => 'Cliente E4 ' . $suffix,
        'email' => $customerEmail,
    ],
]);
$rmaBefore = $rmaModel->findById($rmaId);
$rmaStatusBefore = (string) ($rmaBefore['status'] ?? 'issued');

$ticketModel->updateStatus($ticketId, 'Concluído');
$ticketModel->markClosed($ticketId, $agentId, "Agent E4 {$suffix}");
$closed = $ticketModel->findById($ticketId);
assertTrue(!empty($closed['closed_at']), 'closed_at registrado');
assertTrue((int) ($closed['closed_by_user_id'] ?? 0) === $agentId, 'closed_by_user_id');
assertTrue(($closed['closed_by_name'] ?? '') === "Agent E4 {$suffix}", 'closed_by_name');

$closeRes = $notifier->onStatusChanged($closed, 'Em Análise', 'Concluído', 'pt-BR', $agentEmail);
assertTrue(($closeRes['sent'] ?? 0) >= 1, 'Encerramento notifica participantes');

$hasClosed = false;
$closedToAgent = false;
foreach ($outbox->listByTicket($ticketId, 300) as $row) {
    if (($row['template_key'] ?? '') === 'ticket_closed') {
        if (($row['recipient_email'] ?? '') === $customerEmail) {
            $hasClosed = true;
        }
        if (($row['recipient_email'] ?? '') === $agentEmail) {
            $closedToAgent = true;
        }
    }
}
assertTrue($hasClosed, 'Cliente notificado da conclusão');
assertTrue($closedToAgent, 'Responsável interno notificado da conclusão');

$rmaAfter = $rmaModel->findById($rmaId);
assertTrue((string) ($rmaAfter['status'] ?? '') === $rmaStatusBefore, 'RMA não alterado pelo encerramento');

$ticketModel->updateStatus($ticketId, 'Cancelado');
$ticketModel->markClosed($ticketId, $agentId, "Agent E4 {$suffix}");
$cancelled = $ticketModel->findById($ticketId);
$cancelRes = $notifier->onStatusChanged($cancelled, 'Concluído', 'Cancelado', 'pt-BR', $agentEmail);
assertTrue(($cancelRes['sent'] ?? 0) >= 1, 'Cancelamento notifica');

section('Transferência de responsável');

$ticketModel->assignToUser($ticketId, $agent2Id, "Agent2 E4 {$suffix}");
$transferred = $ticketModel->findById($ticketId);
$tr = $notifier->onResponsibilityTransferred(
    $transferred,
    ['id' => $agentId, 'name' => "Agent E4 {$suffix}", 'email' => $agentEmail],
    ['id' => $agent2Id, 'name' => "Agent2 E4 {$suffix}", 'email' => $agent2Email],
    'pt-BR'
);
assertTrue(!empty($tr['ok']), 'Transferência enfileirada');
$trRow = $outbox->findById((int) ($tr['id'] ?? 0));
assertTrue(($trRow['recipient_email'] ?? '') === $agentEmail, 'Transferência vai ao responsável anterior');
assertTrue(($trRow['visibility'] ?? '') === Visibility::PRIVATE_INTERNAL, 'Transferência é interna');
assertTrue(
    ($trRow['recipient_email'] ?? '') !== $customerEmail,
    'Transferência não notifica cliente'
);

echo "\n" . str_repeat('-', 52) . "\n";
echo "Passed: {$passed} | Failed: {$failed}\n";
if ($failed > 0) {
    echo "Failures:\n- " . implode("\n- ", $errors) . "\n";
    exit(1);
}
echo "ETAPA 4 OK\n";
exit(0);
