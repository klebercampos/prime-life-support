<?php

declare(strict_types=1);

/**
 * FASE 2 (Support 2.0) — Organizações, contatos e participantes
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\TicketOrganizationSync;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Product;
use App\Models\Ticket;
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

echo "Prime Life Science Support 2.0 — FASE 2 Organizations Test\n";
echo str_repeat('-', 56) . "\n";

$pdo = db();
$orgModel = new Organization($pdo);
$contactModel = new Contact($pdo);
$ticketModel = new Ticket($pdo);
$participantModel = new TicketParticipant($pdo);
$orgUserModel = new OrganizationUser($pdo);
$userModel = new User($pdo);
$customerModel = new Customer($pdo);
$productModel = new Product($pdo);

section('Estrutura');

foreach ([
    'migrations/002_phase2_organizations.sql',
    'migrations/migrate_phase2.php',
    'src/Models/Organization.php',
    'src/Models/Contact.php',
    'src/Models/OrganizationUser.php',
    'src/Models/TicketParticipant.php',
    'src/Helpers/TicketOrganizationSync.php',
    'src/Controllers/OrganizationController.php',
    'app/Modules/Organizations/Views/organizations.php',
    'app/Modules/Organizations/Views/organization_detail.php',
] as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

foreach (['organizations', 'contacts', 'organization_users', 'ticket_participants'] as $table) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    assertTrue((int) $stmt->fetchColumn() > 0, "Tabela {$table}");
}

foreach (['requester_contact_id', 'end_customer_organization_id', 'distributor_organization_id', 'sales_channel'] as $col) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute(['tickets', $col]);
    assertTrue((int) $stmt->fetchColumn() > 0, "Coluna tickets.{$col}");
}

section('Seeds e migração legada');

$prime = $orgModel->findByNameAndType('Prime Life Science Corp.', Organization::TYPE_PRIME);
$nikon = $orgModel->findByNameAndType('Nikon', Organization::TYPE_DISTRIBUTOR);
assertTrue($prime !== null, 'Prime organization seed');
assertTrue($nikon !== null, 'Nikon distributor seed (não hardcoded no fluxo)');

$legacyOrgs = (int) $pdo->query('SELECT COUNT(*) FROM organizations WHERE legacy_customer_id IS NOT NULL')->fetchColumn();
assertTrue($legacyOrgs > 0, "Clientes legados migrados ({$legacyOrgs})");

$linkedTickets = (int) $pdo->query('SELECT COUNT(*) FROM tickets WHERE end_customer_organization_id IS NOT NULL')->fetchColumn();
assertTrue($linkedTickets > 0, "Tickets legados vinculados ({$linkedTickets})");

section('Cenários de negócio');

$unique = bin2hex(random_bytes(3));

// 1) Nikon opens for end customer
$custNikon = $customerModel->create([
    'company_name' => "Lab Nikon {$unique}",
    'account_number' => null,
    'contact_person' => 'Contato Nikon',
    'email' => "nikon.{$unique}@example.com",
    'phone' => '111',
    'address' => 'Addr 1',
    'city' => 'Miami',
    'state' => 'FL',
    'zip_code' => '33101',
    'fax' => null,
]);
$prodNikon = $productModel->create([
    'customer_id' => $custNikon,
    'product_name' => 'Scope N',
    'brand' => 'Nikon',
    'model' => 'N1',
    'item_number' => null,
    'serial_number' => 'SN-N-' . $unique,
    'purchase_date' => null,
    'purchase_origin' => 'Nikon',
]);
$tNikon = $ticketModel->create([
    'protocol' => $ticketModel->generateProtocol(),
    'customer_id' => $custNikon,
    'product_id' => $prodNikon,
    'issue_description' => 'Chamado via distribuidor Nikon para cliente final.',
]);
(new TicketOrganizationSync($pdo))->syncNewTicket($tNikon, $custNikon, [
    'company_name' => "Lab Nikon {$unique}",
    'contact_person' => 'Contato Nikon',
    'email' => "nikon.{$unique}@example.com",
    'phone' => '111',
    'address' => 'Addr 1',
    'city' => 'Miami',
    'state' => 'FL',
    'zip_code' => '33101',
], 'Nikon');
$ticketNikon = $ticketModel->findById($tNikon);
assertTrue(($ticketNikon['sales_channel'] ?? '') === 'distributor', 'Nikon → canal distributor');
assertTrue((int) ($ticketNikon['distributor_organization_id'] ?? 0) === (int) $nikon['id'], 'Nikon → distributor_organization_id');
$partsNikon = $participantModel->listByTicket($tNikon);
$rolesNikon = array_column($partsNikon, 'participant_role');
assertTrue(in_array('distributor', $rolesNikon, true) && in_array('end_customer', $rolesNikon, true), 'Nikon: participantes distributor + end_customer');

// 2) Another distributor opens for customer
$biolab = $orgModel->ensureNamed('Biolab Partner ' . $unique, Organization::TYPE_DISTRIBUTOR);
$custBio = $customerModel->create([
    'company_name' => "Clinic Bio {$unique}",
    'account_number' => null,
    'contact_person' => 'Contato Bio',
    'email' => "bio.{$unique}@example.com",
    'phone' => '222',
    'address' => 'Addr 2',
    'city' => 'Orlando',
    'state' => 'FL',
    'zip_code' => '32801',
    'fax' => null,
]);
$prodBio = $productModel->create([
    'customer_id' => $custBio,
    'product_name' => 'Scope B',
    'brand' => 'Biolab',
    'model' => 'B1',
    'serial_number' => 'SN-B-' . $unique,
    'purchase_origin' => 'Biolab Partner ' . $unique,
    'item_number' => null,
    'purchase_date' => null,
]);
$tBio = $ticketModel->create([
    'protocol' => $ticketModel->generateProtocol(),
    'customer_id' => $custBio,
    'product_id' => $prodBio,
    'issue_description' => 'Chamado via outro distribuidor.',
]);
(new TicketOrganizationSync($pdo))->syncNewTicket($tBio, $custBio, [
    'company_name' => "Clinic Bio {$unique}",
    'contact_person' => 'Contato Bio',
    'email' => "bio.{$unique}@example.com",
    'phone' => '222',
    'address' => 'Addr 2',
    'city' => 'Orlando',
    'state' => 'FL',
    'zip_code' => '32801',
], 'Biolab Partner ' . $unique);
$ticketBio = $ticketModel->findById($tBio);
assertTrue((int) ($ticketBio['distributor_organization_id'] ?? 0) === (int) $biolab['id'], 'Outro distribuidor vinculado');

// 3) Direct Prime customer
$custDirect = $customerModel->create([
    'company_name' => "Hospital Direct {$unique}",
    'account_number' => null,
    'contact_person' => 'Contato Direct',
    'email' => "direct.{$unique}@example.com",
    'phone' => '333',
    'address' => 'Addr 3',
    'city' => 'Tampa',
    'state' => 'FL',
    'zip_code' => '33601',
    'fax' => null,
]);
$prodDirect = $productModel->create([
    'customer_id' => $custDirect,
    'product_name' => 'Scope D',
    'brand' => 'Prime',
    'model' => 'P1',
    'serial_number' => 'SN-D-' . $unique,
    'purchase_origin' => 'Prime Life Science',
    'item_number' => null,
    'purchase_date' => null,
]);
$tDirect = $ticketModel->create([
    'protocol' => $ticketModel->generateProtocol(),
    'customer_id' => $custDirect,
    'product_id' => $prodDirect,
    'issue_description' => 'Cliente direto da Prime.',
]);
(new TicketOrganizationSync($pdo))->syncNewTicket($tDirect, $custDirect, [
    'company_name' => "Hospital Direct {$unique}",
    'contact_person' => 'Contato Direct',
    'email' => "direct.{$unique}@example.com",
    'phone' => '333',
    'address' => 'Addr 3',
    'city' => 'Tampa',
    'state' => 'FL',
    'zip_code' => '33601',
], 'Prime Life Science');
$ticketDirect = $ticketModel->findById($tDirect);
assertTrue(($ticketDirect['sales_channel'] ?? '') === 'direct_prime', 'Cliente direto → direct_prime');
assertTrue(empty($ticketDirect['distributor_organization_id']), 'Cliente direto sem distributor_id');

// 4) Distributor with multiple contacts
$c1 = $contactModel->create(['organization_id' => (int) $biolab['id'], 'name' => 'Bio Contato A', 'email' => "a.{$unique}@biolab.test", 'is_primary' => true]);
$c2 = $contactModel->create(['organization_id' => (int) $biolab['id'], 'name' => 'Bio Contato B', 'email' => "b.{$unique}@biolab.test"]);
$bioContacts = $contactModel->listByOrganization((int) $biolab['id']);
assertTrue(count($bioContacts) >= 2, 'Distribuidor com vários contatos');

// 5) End customer with multiple contacts
$endOrg = $orgModel->findByLegacyCustomerId($custDirect);
$c3 = $contactModel->create(['organization_id' => (int) $endOrg['id'], 'name' => 'Extra Contact', 'email' => "extra.{$unique}@example.com"]);
assertTrue(count($contactModel->listByOrganization((int) $endOrg['id'])) >= 2, 'Cliente com vários contatos');

// 6) Ticket without end customer (distributor-only participant set)
$tNoEnd = $ticketModel->create([
    'protocol' => $ticketModel->generateProtocol(),
    'customer_id' => $custNikon,
    'product_id' => $prodNikon,
    'issue_description' => 'Chamado sem cliente final explícito (só distribuidor).',
]);
$ticketModel->updateOrganizationLinks($tNoEnd, [
    'requester_organization_id' => (int) $nikon['id'],
    'end_customer_organization_id' => null,
    'distributor_organization_id' => (int) $nikon['id'],
    'sales_channel' => 'distributor',
]);
$participantModel->add([
    'ticket_id' => $tNoEnd,
    'organization_id' => (int) $nikon['id'],
    'participant_role' => 'distributor',
]);
$participantModel->add([
    'ticket_id' => $tNoEnd,
    'organization_id' => (int) $prime['id'],
    'participant_role' => 'prime_agent',
]);
$tNoEndRow = $ticketModel->findById($tNoEnd);
assertTrue($tNoEndRow['end_customer_organization_id'] === null, 'Chamado sem cliente final permitido');

section('Permissões / vínculos de usuário');

$agentEmail = "agent.org.{$unique}@example.com";
$agentId = $userModel->create('Agent Org', $agentEmail, 'AgentOrg-2026!', 'agent', true);
$orgUserModel->attach((int) $nikon['id'], $agentId, 'member');
assertTrue($orgUserModel->userBelongsTo($agentId, (int) $nikon['id']), 'Usuário vinculado à organização');
assertTrue(!$orgUserModel->userBelongsTo($agentId, (int) $biolab['id']), 'Usuário sem permissão em outra org');

// customer_id still present (compatibility)
assertTrue(isset($ticketNikon['protocol']) && $ticketNikon !== null, 'Compatibilidade: ticket legado/novo consultável');
$custStill = $pdo->prepare('SELECT COUNT(*) FROM customers WHERE id = ?');
$custStill->execute([$custNikon]);
assertTrue((int) $custStill->fetchColumn() === 1, 'customer_id/legacy customers preservados');

section('Tema');
require_once $root . '/tests/support/project_files.php';
$header = (string) file_get_contents($root . '/views/layout/header.php');
$ui = app_ui_blob($root);
assertTrue(str_contains($header, 'brand.css') && str_contains($ui, 'nav.organizations'), 'Nav organizações no tema atual');

section('Resultado');
echo "Passed: {$passed}\nFailed: {$failed}\n";
if ($failed > 0) {
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nFASE 2: FALHOU\n";
    exit(1);
}
echo "\nFASE 2: OK — organizações, contatos, participantes e migração validados.\n";
exit(0);
