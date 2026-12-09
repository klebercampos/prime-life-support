<?php

declare(strict_types=1);

use App\Modules\Access\Repositories\EmailVerificationRepository;
use App\Modules\Access\Repositories\LoginTokenRepository;
use App\Modules\Access\Services\AccessConfig;
use App\Modules\Access\Services\TokenFactory;
use App\Modules\Organizations\Repositories\OrganizationUser;
use App\Modules\Organizations\Services\OrganizationsService;
use App\Modules\Rma\Repositories\Rma;
use App\Modules\Rma\Repositories\RmaItem;
use App\Modules\Tickets\Repositories\Ticket;
use App\Modules\Tickets\Services\TicketStatus;
use App\Modules\Users\Repositories\User;
use App\Modules\Users\Repositories\UserRole;
use Tests\Support\Fixtures;
use Tests\Support\TestDatabase;

/**
 * Idempotent fictitious mass for Playwright. No real people, e-mails or secrets.
 * Re-running replaces only rows tagged PLS-E2E / E2E equipment codes.
 *
 * waiting_rma is not a ticket status: the machine migrated that queue to
 * in_progress plus an issued RMA (see docs/ESPECIFICACAO.md §5).
 */

$root = dirname(__DIR__);

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';
putenv('DB_DATABASE=prime_support_test');
$_ENV['DB_DATABASE'] = 'prime_support_test';
$_SERVER['DB_DATABASE'] = 'prime_support_test';
putenv('MAIL_DRIVER=log');
$_ENV['MAIL_DRIVER'] = 'log';

require_once $root . '/app/Core/autoload.php';
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';
require_once $root . '/tests/Support/TestDatabase.php';
require_once $root . '/tests/Support/Fixtures.php';

const E2E_VERIFY_CODE = '482913';
const E2E_MAGIC_OPEN = 'e2e-magic-open-token-0001';
const E2E_MAGIC_REPLY = 'e2e-magic-reply-token-0002';
const E2E_VERIFY_TOKEN = 'e2e-verify-token-not-used-0001';
const E2E_SECRET_HISTORY = 'E2E-SECRET-HISTORY-MARKER';
const E2E_SECRET_OTHER = 'E2E-SECRET-OTHER-MARKER';
const E2E_PUBLIC_REPLY = 'E2E-PUBLIC-REPLY-MARKER';
const E2E_INTERNAL_NOTE = 'E2E-INTERNAL-NOTE-MARKER';
const E2E_FINANCE_ONLY_EMAIL = 'qa.finance.only@example.test';
const E2E_FINANCE_ONLY_PASSWORD = 'QaFinanceOnly-Pass-2026!';
const E2E_DISTRIBUTOR_EMAIL = 'qa.distributor.user@example.test';
const E2E_DISTRIBUTOR_PASSWORD = 'QaDistributor-Pass-2026!';

const E2E_EQUIPMENT = [
    'open' => ['code' => 'E2EOpenCode01', 'serial' => 'E2E-SERIAL-OPEN', 'revoked' => false],
    'clean' => ['code' => 'E2ECleanCode1', 'serial' => 'E2E-SERIAL-CLEAN', 'revoked' => false],
    'revoked' => ['code' => 'E2ERevoked001', 'serial' => 'E2E-SERIAL-REVOKED', 'revoked' => true],
];

TestDatabase::boot($root);
$pdo = TestDatabase::pdo();
$fixtures = new Fixtures($pdo);

purgeE2e($pdo);

$adminId = $fixtures->createStaff('QA Admin', Fixtures::ADMIN_EMAIL, Fixtures::ADMIN_PASSWORD, ['admin']);
$agentId = $fixtures->createStaff('QA Agent', Fixtures::AGENT_EMAIL, Fixtures::AGENT_PASSWORD, ['agent']);
$financeId = $fixtures->createStaff('QA Finance', Fixtures::FINANCE_EMAIL, Fixtures::FINANCE_PASSWORD, ['agent', 'finance']);
$financeOnlyId = $fixtures->createStaff('QA Finance Only', E2E_FINANCE_ONLY_EMAIL, E2E_FINANCE_ONLY_PASSWORD, ['finance']);
$distributorId = upsertDistributor($pdo, 'QA Distributor', E2E_DISTRIBUTOR_EMAIL, E2E_DISTRIBUTOR_PASSWORD);

$orgs = new OrganizationsService($pdo);
$direct = $orgs->ensureNamed('E2E Cliente Direto Example', OrganizationsService::TYPE_END_CUSTOMER, [
    'email' => 'qa.e2e.direct@example.test',
    'phone' => '+15550100',
    'city' => 'Example City',
]);
$distributorOrg = $orgs->ensureNamed('E2E Distribuidor Example', OrganizationsService::TYPE_DISTRIBUTOR, [
    'email' => 'qa.e2e.dist@example.test',
    'phone' => '+15550101',
    'city' => 'Example City',
]);
(new OrganizationUser($pdo))->attach((int) $distributorOrg['id'], $distributorId, 'member');

$equipment = [];
foreach (E2E_EQUIPMENT as $key => $row) {
    $equipment[$key] = insertEquipment($pdo, $row, (int) $direct['id']);
}

$plans = [
    'unverified' => [TicketStatus::UNVERIFIED, 'qa.unverified@example.test', 'PLS-E2EUNVER1'],
    'unlisted' => [TicketStatus::UNVERIFIED, 'qa.unlisted@example.test', 'PLS-E2EUNVER2'],
    'open' => [TicketStatus::OPEN, Fixtures::CUSTOMER_EMAIL, 'PLS-E2EOPEN01'],
    'in_review' => [TicketStatus::IN_REVIEW, 'qa.review@example.test', 'PLS-E2EREVW01'],
    'in_progress' => [TicketStatus::IN_PROGRESS, 'qa.progress@example.test', 'PLS-E2EPROG01'],
    'waiting_customer' => [TicketStatus::WAITING_CUSTOMER, 'qa.waiting@example.test', 'PLS-E2EWAIT01'],
    'resolved' => [TicketStatus::RESOLVED, 'qa.resolved@example.test', 'PLS-E2ERESV01'],
    'closed' => [TicketStatus::CLOSED, 'qa.closed@example.test', 'PLS-E2ECLOS01'],
    'waiting_rma' => [TicketStatus::IN_PROGRESS, 'qa.waitingrma@example.test', 'PLS-E2EWRMA01'],
    'dup' => [TicketStatus::OPEN, 'qa.duplicate@example.test', 'PLS-E2EDUP001'],
    'claim' => [TicketStatus::OPEN, 'qa.claim@example.test', 'PLS-E2ECLAIM01'],
    'reply' => [TicketStatus::OPEN, 'qa.reply@example.test', 'PLS-E2EREPLY01'],
    'transfer' => [TicketStatus::OPEN, 'qa.transfer@example.test', 'PLS-E2EXFER01'],
    'status' => [TicketStatus::OPEN, 'qa.status@example.test', 'PLS-E2ESTAT01'],
    'merge_target' => [TicketStatus::OPEN, 'qa.merge.target@example.test', 'PLS-E2EMERGE1'],
    'merge_source' => [TicketStatus::OPEN, 'qa.merge.source@example.test', 'PLS-E2EMERGE2'],
    'history' => [TicketStatus::OPEN, 'qa.history@example.test', 'PLS-E2EHIST01'],
    'distributor' => [TicketStatus::OPEN, 'qa.dist.customer@example.test', 'PLS-E2EDIST01'],
    'other' => [TicketStatus::OPEN, 'qa.other@example.test', 'PLS-E2EOTHER1'],
    'rma_issue' => [TicketStatus::OPEN, 'qa.rma.issue@example.test', 'PLS-E2ERMAISS'],
    'rma_draft' => [TicketStatus::OPEN, 'qa.rma.draft@example.test', 'PLS-E2ERMADRF'],
    'rma_issued' => [TicketStatus::IN_PROGRESS, 'qa.rma.issued@example.test', 'PLS-E2ERMAISD'],
    'rma_transit' => [TicketStatus::IN_PROGRESS, 'qa.rma.transit@example.test', 'PLS-E2ERMATRN'],
    'rma_received' => [TicketStatus::IN_PROGRESS, 'qa.rma.received@example.test', 'PLS-E2ERMARCV'],
    'rma_completed' => [TicketStatus::RESOLVED, 'qa.rma.done@example.test', 'PLS-E2ERMADON'],
    'rma_cancelled' => [TicketStatus::OPEN, 'qa.rma.cancel@example.test', 'PLS-E2ERMACAN'],
];

$tickets = [];
foreach ($plans as $key => [$status, $email, $protocol]) {
    $description = 'Synthetic QA issue for ' . $protocol;
    if ($key === 'history') {
        $description = E2E_SECRET_HISTORY;
    } elseif ($key === 'other') {
        $description = E2E_SECRET_OTHER;
    }
    $created = $fixtures->createTicket($email, $status, $protocol);
    $pdo->prepare('UPDATE tickets SET issue_description = :description WHERE id = :id')
        ->execute(['description' => $description, 'id' => $created['id']]);
    $created['email'] = strtolower($email);
    $tickets[$key] = $created;
    $participantStatus = in_array($key, ['unverified', 'unlisted'], true) ? 'pending' : 'active';
    $fixtures->addParticipant($created['id'], $email, $participantStatus, 'requester', 'QA Participant');
}

$ticketModel = new Ticket($pdo);
$ticketModel->assignToUser($tickets['in_progress']['id'], $agentId, 'QA Agent');
$pdo->prepare(
    'UPDATE tickets
     SET status = :status,
         status_code = :code,
         close_reason = NULL,
         assigned_to_user_id = NULL,
         assigned_to = NULL,
         assigned_at = NULL
     WHERE id = :id'
)->execute([
    'status' => TicketStatus::legacyFromCode(TicketStatus::OPEN),
    'code' => TicketStatus::OPEN,
    'id' => $tickets['claim']['id'],
]);

linkTicket($pdo, $tickets['history']['id'], $equipment['open'], (int) $direct['id'], null);
linkTicket($pdo, $tickets['open']['id'], null, (int) $direct['id'], null);
linkTicket($pdo, $tickets['distributor']['id'], null, (int) $direct['id'], (int) $distributorOrg['id']);
linkTicket($pdo, $tickets['waiting_rma']['id'], null, (int) $direct['id'], (int) $distributorOrg['id']);

$pdo->prepare('UPDATE tickets SET possible_duplicate_of = :openId WHERE id = :dupId')
    ->execute([
        'openId' => $tickets['open']['id'],
        'dupId' => $tickets['dup']['id'],
    ]);

$verifyParticipant = participantId($pdo, $tickets['unverified']['id'], 'qa.unverified@example.test');
insertVerification($pdo, $tickets['unverified']['id'], $verifyParticipant);

$tokens = new LoginTokenRepository($pdo);
insertMagic($pdo, $tokens, E2E_MAGIC_OPEN, Fixtures::CUSTOMER_EMAIL, $tickets['open']['id']);
insertMagic($pdo, $tokens, E2E_MAGIC_REPLY, 'qa.reply@example.test', $tickets['reply']['id']);

$rmaPlan = [
    'draft' => ['ticket' => 'rma_draft', 'status' => 'draft', 'number' => 'E2E-RMA-DRAFT'],
    'issued' => ['ticket' => 'rma_issued', 'status' => 'issued', 'number' => 'E2E-RMA-ISSUED'],
    'in_transit' => ['ticket' => 'rma_transit', 'status' => 'in_transit', 'number' => 'E2E-RMA-TRANSIT'],
    'received' => ['ticket' => 'rma_received', 'status' => 'received', 'number' => 'E2E-RMA-RECEIVED'],
    'completed' => ['ticket' => 'rma_completed', 'status' => 'completed', 'number' => 'E2E-RMA-DONE'],
    'cancelled' => ['ticket' => 'rma_cancelled', 'status' => 'cancelled', 'number' => 'E2E-RMA-CANCEL'],
    'waiting' => ['ticket' => 'waiting_rma', 'status' => 'issued', 'number' => 'E2E-RMA-WAITING'],
];
$rmas = [];
foreach ($rmaPlan as $key => $row) {
    $rmas[$key] = insertRma(
        $pdo,
        $row['number'],
        $tickets[$row['ticket']]['id'],
        (int) $direct['id'],
        $row['status']
    );
}

if (!is_dir($root . '/storage')) {
    mkdir($root . '/storage', 0770, true);
}

$publicTickets = [];
foreach ($tickets as $key => $row) {
    $publicTickets[$key] = [
        'id' => $row['id'],
        'protocol' => $row['protocol'],
        'email' => $row['email'],
    ];
}
$publicTickets['waiting_rma']['status_code'] = TicketStatus::IN_PROGRESS;
$publicTickets['waiting_rma']['rma_status'] = 'issued';

$payload = [
    'admin_email' => Fixtures::ADMIN_EMAIL,
    'admin_password' => Fixtures::ADMIN_PASSWORD,
    'admin_id' => $adminId,
    'agent_email' => Fixtures::AGENT_EMAIL,
    'agent_password' => Fixtures::AGENT_PASSWORD,
    'agent_id' => $agentId,
    'finance_email' => Fixtures::FINANCE_EMAIL,
    'finance_password' => Fixtures::FINANCE_PASSWORD,
    'finance_id' => $financeId,
    'finance_only_email' => E2E_FINANCE_ONLY_EMAIL,
    'finance_only_password' => E2E_FINANCE_ONLY_PASSWORD,
    'finance_only_id' => $financeOnlyId,
    'distributor_email' => E2E_DISTRIBUTOR_EMAIL,
    'distributor_password' => E2E_DISTRIBUTOR_PASSWORD,
    'distributor_id' => $distributorId,
    'customer_email' => Fixtures::CUSTOMER_EMAIL,
    'colleague_email' => 'qa.colleague@example.test',
    'open_protocol' => $tickets['open']['protocol'],
    'open_ticket_id' => $tickets['open']['id'],
    'dup_protocol' => $tickets['dup']['protocol'],
    'dup_ticket_id' => $tickets['dup']['id'],
    'verify' => [
        'email' => 'qa.unverified@example.test',
        'code' => E2E_VERIFY_CODE,
        'protocol' => $tickets['unverified']['protocol'],
        'ticket_id' => $tickets['unverified']['id'],
    ],
    'magic_open' => [
        'token' => E2E_MAGIC_OPEN,
        'email' => Fixtures::CUSTOMER_EMAIL,
        'protocol' => $tickets['open']['protocol'],
        'ticket_id' => $tickets['open']['id'],
    ],
    'magic_reply' => [
        'token' => E2E_MAGIC_REPLY,
        'email' => 'qa.reply@example.test',
        'protocol' => $tickets['reply']['protocol'],
        'ticket_id' => $tickets['reply']['id'],
    ],
    'equipment' => [
        'open_code' => E2E_EQUIPMENT['open']['code'],
        'open_serial' => E2E_EQUIPMENT['open']['serial'],
        'open_id' => $equipment['open'],
        'clean_code' => E2E_EQUIPMENT['clean']['code'],
        'clean_serial' => E2E_EQUIPMENT['clean']['serial'],
        'clean_id' => $equipment['clean'],
        'revoked_code' => E2E_EQUIPMENT['revoked']['code'],
        'label_id' => $equipment['clean'],
        'secret_protocol' => $tickets['history']['protocol'],
        'secret_text' => E2E_SECRET_HISTORY,
        'product_name' => 'E2E Analyzer',
    ],
    'orgs' => [
        'direct_id' => (int) $direct['id'],
        'direct_name' => 'E2E Cliente Direto Example',
        'distributor_id' => (int) $distributorOrg['id'],
        'distributor_name' => 'E2E Distribuidor Example',
    ],
    'tickets' => $publicTickets,
    'rma' => $rmas,
    'public_reply' => E2E_PUBLIC_REPLY,
    'internal_note' => E2E_INTERNAL_NOTE,
    'other_secret' => E2E_SECRET_OTHER,
];

file_put_contents(
    $root . '/storage/e2e-credentials.json',
    json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
);

echo "E2E fixtures ok\n";

function purgeE2e(PDO $pdo): void
{
    $codes = array_column(E2E_EQUIPMENT, 'code');
    $codeHolders = placeholders('c', count($codes));
    $equipmentIds = column(
        $pdo,
        "SELECT id FROM equipment WHERE public_code IN ({$codeHolders}) OR serial_number LIKE 'E2E-%'",
        named('c', $codes)
    );
    $eqHolders = placeholders('e', count($equipmentIds));
    $ticketSql = "SELECT id FROM tickets WHERE protocol LIKE 'PLS-E2E%'";
    $params = [];
    if ($equipmentIds !== []) {
        $ticketSql .= " OR equipment_id IN ({$eqHolders})";
        $params = named('e', $equipmentIds);
    }
    $ticketIds = column($pdo, $ticketSql, $params);
    if ($ticketIds !== []) {
        $in = placeholders('t', count($ticketIds));
        $once = named('t', $ticketIds);
        $pdo->prepare("UPDATE tickets SET merged_into_ticket_id = NULL WHERE merged_into_ticket_id IN ({$in})")->execute($once);
        $pdo->prepare("UPDATE tickets SET possible_duplicate_of = NULL WHERE possible_duplicate_of IN ({$in})")->execute($once);
        $pdo->prepare("UPDATE tickets SET merged_into_ticket_id = NULL, possible_duplicate_of = NULL WHERE id IN ({$in})")->execute($once);

        $rmaIds = column(
            $pdo,
            "SELECT id FROM rma_records WHERE ticket_id IN ({$in}) OR rma_number LIKE 'E2E-RMA-%'",
            $once
        );
        if ($rmaIds !== []) {
            $rin = placeholders('r', count($rmaIds));
            $pdo->prepare("DELETE FROM rma_items WHERE rma_id IN ({$rin})")->execute(named('r', $rmaIds));
        }
        $pdo->prepare("DELETE FROM rma_records WHERE ticket_id IN ({$in}) OR rma_number LIKE 'E2E-RMA-%'")->execute($once);
        foreach (['ticket_messages', 'ticket_events', 'ticket_attachments', 'ticket_participants', 'email_verifications', 'access_tokens'] as $table) {
            if (!tableExists($pdo, $table)) {
                continue;
            }
            $pdo->prepare("DELETE FROM {$table} WHERE ticket_id IN ({$in})")->execute($once);
            if ($table === 'ticket_messages' && columnExists($pdo, $table, 'origin_ticket_id')) {
                $pdo->prepare("DELETE FROM ticket_messages WHERE origin_ticket_id IN ({$in})")->execute($once);
            }
        }
        $pdo->prepare("DELETE FROM tickets WHERE id IN ({$in})")->execute($once);
    } else {
        $leftover = column($pdo, "SELECT id FROM rma_records WHERE rma_number LIKE 'E2E-RMA-%'");
        if ($leftover !== []) {
            $rin = placeholders('r', count($leftover));
            $pdo->prepare("DELETE FROM rma_items WHERE rma_id IN ({$rin})")->execute(named('r', $leftover));
            $pdo->prepare("DELETE FROM rma_records WHERE id IN ({$rin})")->execute(named('r', $leftover));
        }
    }

    if (tableExists($pdo, 'rate_limits')) {
        $pdo->exec("DELETE FROM rate_limits WHERE rate_key LIKE 'portal:%' OR rate_key LIKE 'access:%'");
    }

    foreach ([E2E_MAGIC_OPEN, E2E_MAGIC_REPLY, E2E_VERIFY_TOKEN] as $plain) {
        $pdo->prepare('DELETE FROM access_tokens WHERE token_hash = :hash')->execute(['hash' => TokenFactory::hash($plain)]);
        if (tableExists($pdo, 'email_verifications')) {
            $pdo->prepare('DELETE FROM email_verifications WHERE token_hash = :hash')->execute(['hash' => TokenFactory::hash($plain)]);
        }
    }

    if ($equipmentIds !== []) {
        $eqIn = placeholders('e', count($equipmentIds));
        $eqBind = named('e', $equipmentIds);
        $pdo->prepare("UPDATE tickets SET equipment_id = NULL WHERE equipment_id IN ({$eqIn})")->execute($eqBind);
        if (columnExists($pdo, 'products', 'equipment_id')) {
            $pdo->prepare("UPDATE products SET equipment_id = NULL WHERE equipment_id IN ({$eqIn})")->execute($eqBind);
        }
        if (columnExists($pdo, 'rma_records', 'equipment_id')) {
            $pdo->prepare("UPDATE rma_records SET equipment_id = NULL WHERE equipment_id IN ({$eqIn})")->execute($eqBind);
        }
        $pdo->prepare("DELETE FROM equipment WHERE id IN ({$eqIn})")->execute($eqBind);
    }
}

function upsertDistributor(PDO $pdo, string $name, string $email, string $password): int
{
    $users = new User($pdo);
    $roles = new UserRole($pdo);
    $existing = $users->findByEmail($email);
    if ($existing === null) {
        return $users->create($name, $email, $password, 'distributor', true);
    }
    $id = (int) $existing['id'];
    $roles->add($id, 'distributor');
    foreach (['admin', 'agent', 'finance'] as $role) {
        if ($roles->has($id, $role)) {
            $roles->remove($id, $role);
        }
    }
    $users->update($id, $name, $email, 'distributor', true, $password);
    $roles->add($id, 'distributor');

    return $id;
}

/**
 * @param array{code: string, serial: string, revoked: bool} $row
 */
function insertEquipment(PDO $pdo, array $row, int $organizationId): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO equipment
        (serial_number, model, item_number, product_name, brand, purchase_date, purchase_origin, organization_id, public_code, public_code_revoked_at)
        VALUES
        (:serial, :model, :item, :product, :brand, :purchased, :origin, :org, :code, :revoked)'
    );
    $stmt->execute([
        'serial' => $row['serial'],
        'model' => 'E2E-100',
        'item' => 'E2E-ITEM',
        'product' => 'E2E Analyzer',
        'brand' => 'Prime',
        'purchased' => '2026-01-15',
        'origin' => 'Outros',
        'org' => $organizationId,
        'code' => $row['code'],
        'revoked' => $row['revoked'] ? date('Y-m-d H:i:s') : null,
    ]);

    return (int) $pdo->lastInsertId();
}

function linkTicket(PDO $pdo, int $ticketId, ?int $equipmentId, ?int $customerOrgId, ?int $distributorOrgId): void
{
    $pdo->prepare(
        'UPDATE tickets
         SET equipment_id = :equipment,
             end_customer_organization_id = :customer_org,
             distributor_organization_id = :distributor_org,
             urgency = :urgency,
             category = :category
         WHERE id = :id'
    )->execute([
        'equipment' => $equipmentId,
        'customer_org' => $customerOrgId,
        'distributor_org' => $distributorOrgId,
        'urgency' => 'normal',
        'category' => 'operation',
        'id' => $ticketId,
    ]);
}

function insertVerification(PDO $pdo, int $ticketId, int $participantId): void
{
    $tokenHash = TokenFactory::hash(E2E_VERIFY_TOKEN);
    $codeHash = TokenFactory::hash(E2E_VERIFY_CODE);
    $pdo->prepare('DELETE FROM email_verifications WHERE token_hash = :hash')->execute(['hash' => $tokenHash]);
    $pdo->prepare(
        'UPDATE email_verifications
         SET used_at = UTC_TIMESTAMP()
         WHERE used_at IS NULL AND (participant_id = :participant OR ticket_id = :ticket)'
    )->execute([
        'participant' => $participantId,
        'ticket' => $ticketId,
    ]);
    $expires = gmdate('Y-m-d H:i:s', time() + (new AccessConfig())->verifyTtl());
    (new EmailVerificationRepository($pdo))->insert($ticketId, $participantId, $tokenHash, $codeHash, $expires);
}

function insertMagic(PDO $pdo, LoginTokenRepository $tokens, string $plain, string $email, int $ticketId): void
{
    $hash = TokenFactory::hash($plain);
    $ttl = (new AccessConfig())->magicTtl();
    $pdo->prepare('DELETE FROM access_tokens WHERE token_hash = :hash')->execute(['hash' => $hash]);
    $tokens->insert('login', $email, $hash, $ticketId, $ttl, null);
    $pdo->prepare(
        'UPDATE access_tokens
         SET purpose = :purpose,
             expires_at = :expires,
             used_at = NULL,
             revoked_at = NULL
         WHERE token_hash = :hash'
    )->execute([
        'purpose' => 'login',
        'expires' => gmdate('Y-m-d H:i:s', time() + $ttl),
        'hash' => $hash,
    ]);
}

/**
 * @return array{id: int, number: string, ticket_id: int, status: string}
 */
function insertRma(PDO $pdo, string $number, int $ticketId, int $organizationId, string $status): array
{
    $rma = new Rma($pdo);
    $id = $rma->create([
        'rma_number' => $number,
        'ticket_id' => $ticketId,
        'company_organization_id' => $organizationId,
        'snapshot' => [
            'company_name' => 'E2E Cliente Direto Example',
            'email' => 'qa.e2e.direct@example.test',
        ],
        'date_issued' => gmdate('Y-m-d'),
        'processed_by' => 'QA Agent',
        'attention_to' => 'QA Attention',
        'quantity' => 1,
        'reason_code' => 5,
        'action_required' => 'Repair',
        'special_comments' => 'Synthetic E2E RMA ' . $number,
        'status' => $status,
    ]);
    (new RmaItem($pdo))->create([
        'rma_id' => $id,
        'line_number' => 1,
        'quantity' => 1,
        'item_number' => 'E2E-ITEM',
        'description' => 'E2E Analyzer',
        'serial_number' => 'E2E-SERIAL-OPEN',
        'reason_code' => 5,
        'action_required' => 'Repair',
    ]);

    return [
        'id' => $id,
        'number' => $number,
        'ticket_id' => $ticketId,
        'status' => $status,
    ];
}

function participantId(PDO $pdo, int $ticketId, string $email): int
{
    $stmt = $pdo->prepare(
        'SELECT id FROM ticket_participants WHERE ticket_id = :ticket AND email = :email ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute(['ticket' => $ticketId, 'email' => strtolower($email)]);
    $id = $stmt->fetchColumn();
    if ($id === false) {
        throw new RuntimeException('Participante E2E ausente para ' . $email);
    }

    return (int) $id;
}

/**
 * @param list<int|string> $values
 * @return list<int>
 */
function column(PDO $pdo, string $sql, array $values = []): array
{
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * @param list<int|string> $values
 * @return array<string, int|string>
 */
function named(string $prefix, array $values): array
{
    $out = [];
    foreach (array_values($values) as $i => $value) {
        $out[$prefix . $i] = $value;
    }

    return $out;
}

function placeholders(string $prefix, int $count): string
{
    if ($count < 1) {
        return 'NULL';
    }
    $parts = [];
    for ($i = 0; $i < $count; $i++) {
        $parts[] = ':' . $prefix . $i;
    }

    return implode(', ', $parts);
}

function tableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table'
    );
    $stmt->execute(['table' => $table]);

    return (int) $stmt->fetchColumn() > 0;
}

function columnExists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
    );
    $stmt->execute(['table' => $table, 'column' => $column]);

    return (int) $stmt->fetchColumn() > 0;
}
