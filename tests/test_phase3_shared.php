<?php

declare(strict_types=1);

/**
 * Support 2.0 — FASE 3: abertura e acompanhamento compartilhado
 *
 * Usage:
 *   php tests/test_phase3_shared.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\TicketOrganizationSync;
use App\Helpers\Visibility;
use App\Models\AccessToken;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\TicketParticipant;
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

echo "Prime Life Science Support 2.0 — FASE 3 Shared Opening/Tracking\n";
echo str_repeat('-', 60) . "\n";

section('Arquivos');

foreach ([
    'migrations/migrate_phase3.php',
    'src/Helpers/Visibility.php',
    'src/Models/TicketEvent.php',
    'src/Models/AccessToken.php',
    'src/Controllers/TicketController.php',
    'src/Controllers/AdminController.php',
    'src/Controllers/FileController.php',
] as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

$i18n = (string) file_get_contents($root . '/public/js/i18n.js');
assertTrue(str_contains($i18n, 'client.error.invite_invalid'), 'i18n convite inválido');
assertTrue(str_contains($i18n, 'visibility.DISTRIBUTOR'), 'i18n visibilidade');
assertTrue(str_contains($i18n, 'nav.distributor_portal'), 'i18n portal distribuidor');

require_once $root . '/tests/support/project_files.php';
$index = app_route_blob($root);
assertTrue(str_contains($index, 'admin/invite'), 'Router com rotas de convite');

section('Migração / estrutura');

$pdo = db();

foreach (['opened_by_channel'] as $col) {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute(['tickets', $col]);
    assertTrue((int) $stmt->fetchColumn() > 0, "Coluna tickets.{$col}");
}

$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
);
$stmt->execute(['ticket_messages', 'visibility']);
assertTrue((int) $stmt->fetchColumn() > 0, 'Coluna ticket_messages.visibility');

$stmt->execute(['access_tokens', 'viewer_role']);
assertTrue((int) $stmt->fetchColumn() > 0, 'Coluna access_tokens.viewer_role');

$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.tables
     WHERE table_schema = DATABASE() AND table_name = ?'
);
$stmt->execute(['ticket_events']);
assertTrue((int) $stmt->fetchColumn() > 0, 'Tabela ticket_events');

$ticketModel = new Ticket($pdo);
$customerModel = new Customer($pdo);
$productModel = new Product($pdo);
$orgModel = new Organization($pdo);
$eventModel = new TicketEvent($pdo);
$tokenModel = new AccessToken($pdo);
$userModel = new User($pdo);
$orgUserModel = new OrganizationUser($pdo);
$participantModel = new TicketParticipant($pdo);
$sync = new TicketOrganizationSync($pdo);

$unique = bin2hex(random_bytes(3));
$nikon = $orgModel->findByNameAndType('Nikon', Organization::TYPE_DISTRIBUTOR);
assertTrue($nikon !== null, 'Nikon seed disponível');

section('Protocolo aleatório não sequencial');

$p1 = $ticketModel->generateProtocol();
$p2 = $ticketModel->generateProtocol();
assertTrue(str_starts_with($p1, 'PLS-') && strlen($p1) === 14, "Protocolo formato aleatório ({$p1})");
assertTrue(!preg_match('/^PLS-\d{4}-\d+$/', $p1), 'Protocolo não é sequencial anual');
assertTrue($p1 !== $p2, 'Dois protocolos consecutivos distintos');

section('Abertura multi-canal + histórico');

$pdo->beginTransaction();
try {
    $customerId = $customerModel->create([
        'company_name' => "Cliente Shared {$unique}",
        'account_number' => 'SH-' . $unique,
        'contact_person' => 'Ana Shared',
        'email' => "shared.{$unique}@example.com",
        'phone' => '5511999990000',
        'address' => 'Rua Shared 1',
        'city' => 'São Paulo',
        'state' => 'SP',
        'zip_code' => '01000-000',
        'fax' => null,
    ]);
    $productId = $productModel->create([
        'customer_id' => $customerId,
        'product_name' => 'Microscópio Shared',
        'brand' => 'Nikon',
        'model' => 'SH-100',
        'item_number' => '7702',
        'serial_number' => 'SN-SH-' . strtoupper($unique),
        'purchase_date' => '2025-01-10',
        'purchase_origin' => 'Nikon',
    ]);
    $protocol = $ticketModel->generateProtocol();
    $ticketId = $ticketModel->create([
        'protocol' => $protocol,
        'customer_id' => $customerId,
        'product_id' => $productId,
        'issue_description' => 'Falha óptica reportada no teste da Fase 3 compartilhada.',
        'status' => 'Aberto',
        'opened_by_channel' => 'distributor',
    ]);
    $ticketModel->addMessage($ticketId, 'CLIENT', 'Ana Shared', 'Falha óptica reportada no teste da Fase 3 compartilhada.');
    $sync->syncNewTicket($ticketId, $customerId, [
        'company_name' => "Cliente Shared {$unique}",
        'account_number' => 'SH-' . $unique,
        'contact_person' => 'Ana Shared',
        'email' => "shared.{$unique}@example.com",
        'phone' => '5511999990000',
        'address' => 'Rua Shared 1',
        'city' => 'São Paulo',
        'state' => 'SP',
        'zip_code' => '01000-000',
        'fax' => null,
    ], 'Nikon', 'distributor');
    $eventModel->record($ticketId, 'opened', 'Opened for shared test', 'system', 'test', Visibility::ALL_PARTICIPANTS);

    $pdo->commit();
    assertTrue($ticketId > 0, "Ticket criado #{$ticketId} / {$protocol}");
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    assertTrue(false, 'Seed ticket: ' . $e->getMessage());
    echo "\nFASE 3 Shared: FALHOU\n";
    exit(1);
}

$ticket = $ticketModel->findById($ticketId);
assertTrue(($ticket['opened_by_channel'] ?? '') === 'distributor', 'opened_by_channel=distributor');
assertTrue((int) ($ticket['distributor_organization_id'] ?? 0) === (int) $nikon['id'], 'Distribuidor Nikon vinculado');

$roles = array_column($participantModel->listByTicket($ticketId), 'participant_role');
assertTrue(in_array('distributor', $roles, true) && in_array('end_customer', $roles, true), 'Participantes distributor + end_customer');

$events = $eventModel->listByTicket($ticketId);
assertTrue(count($events) >= 1, 'Histórico de eventos registrado');

section('Visibilidade de mensagens e anexos');

$publicId = $ticketModel->addMessage($ticketId, 'AGENT', 'Kleber Campos', 'Resposta pública a todos.', false, Visibility::ALL_PARTICIPANTS);
$distOnlyId = $ticketModel->addMessage($ticketId, 'AGENT', 'Kleber Campos', 'Nota só para distribuidor.', false, Visibility::DISTRIBUTOR);
$internalId = $ticketModel->addMessage($ticketId, 'AGENT', 'Kleber Campos', 'Nota interna Prime.', true, Visibility::PRIVATE_INTERNAL);

$endMsgs = $ticketModel->getMessages($ticketId, false, Visibility::allowedForViewer('end_customer'));
$distMsgs = $ticketModel->getMessages($ticketId, false, Visibility::allowedForViewer('distributor'));
$primeMsgs = $ticketModel->getMessages($ticketId, true, null);

$endIds = array_map(static fn($m) => (int) $m['id'], $endMsgs);
$distIds = array_map(static fn($m) => (int) $m['id'], $distMsgs);
$primeIds = array_map(static fn($m) => (int) $m['id'], $primeMsgs);

assertTrue(in_array($publicId, $endIds, true), 'Cliente vê mensagem ALL_PARTICIPANTS');
assertTrue(!in_array($distOnlyId, $endIds, true), 'Cliente NÃO vê mensagem DISTRIBUTOR');
assertTrue(!in_array($internalId, $endIds, true), 'Cliente NÃO vê PRIVATE_INTERNAL');
assertTrue(in_array($distOnlyId, $distIds, true), 'Distribuidor vê mensagem DISTRIBUTOR');
assertTrue(!in_array($internalId, $distIds, true), 'Distribuidor NÃO vê PRIVATE_INTERNAL');
assertTrue(in_array($internalId, $primeIds, true), 'Prime vê PRIVATE_INTERNAL');

$attPublic = $ticketModel->addAttachment($ticketId, 'public.txt', 'private/x', 'text/plain', 'x', null, Visibility::ALL_PARTICIPANTS);
$attDist = $ticketModel->addAttachment($ticketId, 'dist.txt', 'private/y', 'text/plain', 'y', null, Visibility::DISTRIBUTOR);
$attInternal = $ticketModel->addAttachment($ticketId, 'int.txt', 'private/z', 'text/plain', 'z', null, Visibility::PRIVATE_INTERNAL);

$endAtt = array_column($ticketModel->getAttachments($ticketId, Visibility::allowedForViewer('end_customer')), 'id');
$distAtt = array_column($ticketModel->getAttachments($ticketId, Visibility::allowedForViewer('distributor')), 'id');
assertTrue(in_array($attPublic, $endAtt, true) && !in_array($attDist, $endAtt, true), 'Anexo DISTRIBUTOR oculto ao cliente');
assertTrue(in_array($attDist, $distAtt, true) && !in_array($attInternal, $distAtt, true), 'Anexo INTERNAL oculto ao distribuidor');

section('Convites e revogação');

$invite = $tokenModel->create(
    AccessToken::PURPOSE_INVITE,
    $ticketId,
    null,
    "shared.{$unique}@example.com",
    null,
    3600,
    'end_customer'
);
assertTrue($invite['plain'] !== '' && $invite['id'] > 0, 'Convite criado (token em texto só na criação)');

$valid = $tokenModel->findValid($invite['plain'], AccessToken::PURPOSE_INVITE);
assertTrue($valid !== null && (int) $valid['ticket_id'] === $ticketId, 'Convite válido resolve ticket');

$tokenModel->revoke((int) $invite['id']);
$revoked = $tokenModel->findValid($invite['plain'], AccessToken::PURPOSE_INVITE);
assertTrue($revoked === null, 'Convite revogado perde acesso');

$distInvite = $tokenModel->create(
    AccessToken::PURPOSE_INVITE,
    $ticketId,
    null,
    "nikon.{$unique}@example.com",
    null,
    3600,
    'distributor'
);
$distValid = $tokenModel->findValid($distInvite['plain']);
assertTrue(($distValid['viewer_role'] ?? '') === 'distributor', 'Convite com viewer_role=distributor');

section('Conta de distribuidor só vê chamados autorizados');

$distUserId = $userModel->create(
    "Nikon User {$unique}",
    "nikon.user.{$unique}@example.com",
    'password123',
    'distributor',
    true
);
$orgUserModel->attach((int) $nikon['id'], $distUserId, 'member');

$otherDist = $orgModel->ensureNamed('BioLab Dist ' . $unique, Organization::TYPE_DISTRIBUTOR);
$otherUserId = $userModel->create(
    "BioLab User {$unique}",
    "biolab.user.{$unique}@example.com",
    'password123',
    'distributor',
    true
);
$orgUserModel->attach((int) $otherDist['id'], $otherUserId, 'member');

$nikonTickets = $ticketModel->listForDistributorOrganization((int) $nikon['id']);
$nikonIds = array_map(static fn($t) => (int) $t['id'], $nikonTickets);
assertTrue(in_array($ticketId, $nikonIds, true), 'Nikon lista o chamado autorizado');

$otherTickets = $ticketModel->listForDistributorOrganization((int) $otherDist['id']);
$otherIds = array_map(static fn($t) => (int) $t['id'], $otherTickets);
assertTrue(!in_array($ticketId, $otherIds, true), 'Outro distribuidor NÃO vê o chamado Nikon');

section('Cliente direto e legado');

$pdo->beginTransaction();
try {
    $c2 = $customerModel->create([
        'company_name' => "Direto {$unique}",
        'account_number' => null,
        'contact_person' => 'Carlos Direto',
        'email' => "direto.{$unique}@example.com",
        'phone' => '55118888',
        'address' => 'Av Direta',
        'city' => 'Curitiba',
        'state' => 'PR',
        'zip_code' => '80000-000',
        'fax' => null,
    ]);
    $pr2 = $productModel->create([
        'customer_id' => $c2,
        'product_name' => 'Produto Direto',
        'brand' => 'Prime',
        'model' => 'PD-1',
        'item_number' => null,
        'serial_number' => 'SN-DIR-' . strtoupper($unique),
        'purchase_date' => null,
        'purchase_origin' => 'Prime Life Science',
    ]);
    $proto2 = $ticketModel->generateProtocol();
    $t2 = $ticketModel->create([
        'protocol' => $proto2,
        'customer_id' => $c2,
        'product_id' => $pr2,
        'issue_description' => 'Chamado direto Prime para teste Fase 3.',
        'opened_by_channel' => 'end_customer',
    ]);
    $sync->syncNewTicket($t2, $c2, [
        'company_name' => "Direto {$unique}",
        'contact_person' => 'Carlos Direto',
        'email' => "direto.{$unique}@example.com",
        'phone' => '55118888',
        'address' => 'Av Direta',
        'city' => 'Curitiba',
        'state' => 'PR',
        'zip_code' => '80000-000',
    ], 'Prime Life Science', 'end_customer');
    $pdo->commit();

    $found = $ticketModel->findByProtocolAndEmail($proto2, "direto.{$unique}@example.com");
    assertTrue($found !== null, 'Cliente direto acompanha por protocolo+e-mail');
    assertTrue(empty($found['distributor_organization_id']), 'Cliente direto sem distributor_organization_id');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    assertTrue(false, 'Cliente direto: ' . $e->getMessage());
}

$legacy = $pdo->query("SELECT protocol FROM tickets WHERE protocol LIKE 'PLS-20%' ORDER BY id ASC LIMIT 1")->fetchColumn();
if (is_string($legacy) && $legacy !== '') {
    $legacyTicket = $ticketModel->findByProtocol($legacy);
    assertTrue($legacyTicket !== null, "Chamado legado consultável ({$legacy})");
} else {
    assertTrue(true, 'Sem protocolo legado sequencial no banco (ok)');
}

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Protocolo shared: {$protocol}\n";

if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nFASE 3 Shared: FALHOU\n";
    exit(1);
}

echo "\nFASE 3 Shared: OK — abertura multi-canal, protocolo aleatório, convites, visibilidade e portal distribuidor.\n";
exit(0);
