<?php

declare(strict_types=1);

/**
 * Apply FASE 2 organizations/contacts/participants migration + data backfill.
 *
 * Usage:
 *   php migrations/migrate_phase2.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Models\Contact;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Ticket;
use App\Models\TicketParticipant;
use App\Models\User;

$pdo = db();

function columnExists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function tableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

echo "Applying FASE 2 migration...\n";

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS organizations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        type ENUM('prime', 'distributor', 'end_customer') NOT NULL,
        account_number VARCHAR(50) NULL,
        email VARCHAR(255) NULL,
        phone VARCHAR(50) NULL,
        address TEXT NULL,
        city VARCHAR(100) NULL,
        state VARCHAR(50) NULL,
        zip_code VARCHAR(20) NULL,
        fax VARCHAR(50) NULL,
        notes TEXT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        legacy_customer_id INT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_org_legacy_customer (legacy_customer_id),
        INDEX idx_org_type_name (type, name)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
echo "- organizations OK\n";

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS contacts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        organization_id INT NOT NULL,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NULL,
        phone VARCHAR(50) NULL,
        job_title VARCHAR(150) NULL,
        is_primary TINYINT(1) NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_contacts_org (organization_id),
        INDEX idx_contacts_email (email),
        CONSTRAINT fk_contacts_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
echo "- contacts OK\n";

if (!tableExists($pdo, 'organization_users')) {
    $pdo->exec(
        "CREATE TABLE organization_users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            organization_id INT NOT NULL,
            user_id INT NOT NULL,
            member_role VARCHAR(50) NOT NULL DEFAULT 'member',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_org_user (organization_id, user_id),
            CONSTRAINT fk_org_users_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE CASCADE,
            CONSTRAINT fk_org_users_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}
echo "- organization_users OK\n";

if (!tableExists($pdo, 'ticket_participants')) {
    $pdo->exec(
        "CREATE TABLE ticket_participants (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NOT NULL,
            organization_id INT NULL,
            contact_id INT NULL,
            user_id INT NULL,
            participant_role ENUM('requester', 'distributor', 'end_customer', 'prime_agent', 'observer') NOT NULL,
            can_view TINYINT(1) NOT NULL DEFAULT 1,
            can_message TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_tp_ticket (ticket_id),
            CONSTRAINT fk_tp_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
            CONSTRAINT fk_tp_org FOREIGN KEY (organization_id) REFERENCES organizations(id) ON DELETE SET NULL,
            CONSTRAINT fk_tp_contact FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE SET NULL,
            CONSTRAINT fk_tp_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}
echo "- ticket_participants OK\n";

$ticketCols = [
    'requester_contact_id' => 'INT NULL',
    'requester_organization_id' => 'INT NULL',
    'end_customer_organization_id' => 'INT NULL',
    'distributor_organization_id' => 'INT NULL',
    'sales_channel' => "ENUM('direct_prime','distributor','unknown') NOT NULL DEFAULT 'unknown'",
];
foreach ($ticketCols as $col => $def) {
    if (!columnExists($pdo, 'tickets', $col)) {
        $pdo->exec("ALTER TABLE tickets ADD COLUMN {$col} {$def}");
        echo "- tickets.{$col} added\n";
    }
}

$orgModel = new Organization($pdo);
$contactModel = new Contact($pdo);
$ticketModel = new Ticket($pdo);
$participantModel = new TicketParticipant($pdo);
$orgUserModel = new OrganizationUser($pdo);
$userModel = new User($pdo);

// Seed Prime + Nikon (Nikon is first distributor, not hardcoded in app logic beyond seed)
$prime = $orgModel->ensureNamed('Prime Life Science Corp.', Organization::TYPE_PRIME, [
    'email' => 'support@primelifescience.com',
    'phone' => '346 6260672',
    'address' => '5550 Glades Rd, Suite 300',
    'city' => 'Boca Raton',
    'state' => 'FL',
    'zip_code' => '33431',
]);
$nikon = $orgModel->ensureNamed('Nikon', Organization::TYPE_DISTRIBUTOR, [
    'notes' => 'Primeiro distribuidor cadastrado (seed Fase 2).',
]);
// Additional known commercial origins as optional distributors (inactive until needed? keep active for mapping)
foreach (['Biolab', 'Nexcope'] as $distName) {
    $orgModel->ensureNamed($distName, Organization::TYPE_DISTRIBUTOR, [
        'notes' => 'Distribuidor criado a partir de origem comercial legada.',
    ]);
}
echo "- seeded Prime + Nikon (+ legacy distributors)\n";

$admin = $userModel->findByEmail(strtolower((string) env('ADMIN_SEED_EMAIL', 'admin@primelifescience.com')));
if ($admin !== null) {
    $orgUserModel->attach((int) $prime['id'], (int) $admin['id'], 'admin');
    echo "- linked admin user to Prime organization\n";
}

// Migrate customers -> end_customer orgs + contacts
$customers = $pdo->query('SELECT * FROM customers ORDER BY id ASC')->fetchAll();
$migratedCustomers = 0;
foreach ($customers as $customer) {
    $existingOrg = $orgModel->findByLegacyCustomerId((int) $customer['id']);
    if ($existingOrg === null) {
        $orgId = $orgModel->create([
            'name' => $customer['company_name'],
            'type' => Organization::TYPE_END_CUSTOMER,
            'account_number' => $customer['account_number'],
            'email' => $customer['email'],
            'phone' => $customer['phone'],
            'address' => $customer['address'],
            'city' => $customer['city'],
            'state' => $customer['state'],
            'zip_code' => $customer['zip_code'],
            'fax' => $customer['fax'],
            'is_active' => true,
            'legacy_customer_id' => (int) $customer['id'],
        ]);
        $org = $orgModel->findById($orgId);
    } else {
        $org = $existingOrg;
        $orgId = (int) $org['id'];
    }

    $contact = null;
    if (!empty($customer['email'])) {
        $contact = $contactModel->findByOrgEmail($orgId, (string) $customer['email']);
    }
    if ($contact === null) {
        $contactId = $contactModel->create([
            'organization_id' => $orgId,
            'name' => $customer['contact_person'],
            'email' => $customer['email'],
            'phone' => $customer['phone'],
            'is_primary' => true,
            'is_active' => true,
        ]);
        $contact = $contactModel->findById($contactId);
    }

    $migratedCustomers++;
}
echo "- migrated customers: {$migratedCustomers}\n";

// Backfill tickets
$tickets = $pdo->query(
    'SELECT t.*, p.purchase_origin
     FROM tickets t
     INNER JOIN products p ON p.id = t.product_id
     ORDER BY t.id ASC'
)->fetchAll();

$backfilled = 0;
foreach ($tickets as $ticket) {
    $org = $orgModel->findByLegacyCustomerId((int) $ticket['customer_id']);
    if ($org === null) {
        continue;
    }
    $orgId = (int) $org['id'];
    $contacts = $contactModel->listByOrganization($orgId);
    $contactId = $contacts[0]['id'] ?? null;

    $origin = trim((string) ($ticket['purchase_origin'] ?? ''));
    $distributorId = null;
    $channel = 'unknown';
    if ($origin === 'Prime Life Science') {
        $channel = 'direct_prime';
        $distributorId = null;
    } elseif ($origin !== '' && $origin !== 'Outros') {
        $dist = $orgModel->findByNameAndType($origin, Organization::TYPE_DISTRIBUTOR);
        if ($dist === null) {
            $dist = $orgModel->ensureNamed($origin, Organization::TYPE_DISTRIBUTOR);
        }
        $distributorId = (int) $dist['id'];
        $channel = 'distributor';
    }

    $ticketModel->updateOrganizationLinks((int) $ticket['id'], [
        'requester_contact_id' => $contactId ? (int) $contactId : null,
        'requester_organization_id' => $orgId,
        'end_customer_organization_id' => $orgId,
        'distributor_organization_id' => $distributorId,
        'sales_channel' => $channel,
    ]);

    $participantModel->add([
        'ticket_id' => (int) $ticket['id'],
        'organization_id' => $orgId,
        'contact_id' => $contactId ? (int) $contactId : null,
        'participant_role' => 'requester',
    ]);
    $participantModel->add([
        'ticket_id' => (int) $ticket['id'],
        'organization_id' => $orgId,
        'contact_id' => $contactId ? (int) $contactId : null,
        'participant_role' => 'end_customer',
    ]);
    if ($distributorId) {
        $participantModel->add([
            'ticket_id' => (int) $ticket['id'],
            'organization_id' => $distributorId,
            'participant_role' => 'distributor',
        ]);
    }
    $participantModel->add([
        'ticket_id' => (int) $ticket['id'],
        'organization_id' => (int) $prime['id'],
        'participant_role' => 'prime_agent',
        'user_id' => $admin['id'] ?? null,
    ]);

    $backfilled++;
}
echo "- tickets backfilled: {$backfilled}\n";
echo "FASE 2 migration complete.\n";
