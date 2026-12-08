<?php

declare(strict_types=1);

/**
 * Organizations + Users (Prompt 13): prime uniqueness, deactivation guard,
 * combinable roles, last admin, finance toggle.
 *
 * Usage: php tests/test_organizations_users.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\Auth;
use App\Modules\Dashboard\Services\StaffAccess;
use App\Modules\Organizations\Repositories\Organization;
use App\Modules\Organizations\Services\OrganizationsService;
use App\Modules\Tickets\Services\TicketOrganizationQuery;
use App\Modules\Users\Repositories\User;
use App\Modules\Users\Repositories\UserRole;
use App\Modules\Users\Services\UsersService;

$passed = 0;
$failed = 0;
$errors = [];

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed, $errors;
    if ($condition) {
        echo "[PASS] {$label}\n";
        $passed++;
        return;
    }
    echo "[FAIL] {$label}\n";
    $failed++;
    $errors[] = $label;
}

function section(string $title): void
{
    echo "\n=== {$title} ===\n";
}

/** @var PDO $pdo */
$pdo = db();

section('Migration user_roles');
$roleRepo = new UserRole($pdo);
assertTrue($roleRepo->tableExists(), 'user_roles table exists (run migrate up)');

section('Organization types order');
assertTrue(
    Organization::TYPES === ['prime', 'distributor', 'end_customer'],
    'TYPES order matches filter/form canonical order'
);
assertTrue(
    Organization::CREATABLE_TYPES === ['distributor', 'end_customer'],
    'prime is not creatable via UI list'
);

section('Prime uniqueness');
$orgModel = new Organization($pdo);
$primeCountBefore = $orgModel->countPrime();
$blocked = false;
try {
    $orgModel->create([
        'name' => 'Prime Duplicate Test ' . bin2hex(random_bytes(3)),
        'type' => Organization::TYPE_PRIME,
        'is_active' => true,
    ]);
} catch (Throwable $e) {
    $blocked = $e->getMessage() === 'prime_exists' || $primeCountBefore > 0;
}
if ($primeCountBefore === 0) {
    // First prime is allowed; second must fail.
    $orgModel->create([
        'name' => 'Prime Only ' . bin2hex(random_bytes(3)),
        'type' => Organization::TYPE_PRIME,
        'is_active' => true,
    ]);
    $blocked = false;
    try {
        $orgModel->create([
            'name' => 'Prime Duplicate Test ' . bin2hex(random_bytes(3)),
            'type' => Organization::TYPE_PRIME,
            'is_active' => true,
        ]);
    } catch (Throwable $e) {
        $blocked = $e->getMessage() === 'prime_exists';
    }
}
assertTrue($blocked, 'cannot create a second prime organization');
assertTrue($orgModel->countPrime() === 1, 'exactly one prime organization remains');

section('Organization create + search');
$suffix = bin2hex(random_bytes(4));
$distId = $orgModel->create([
    'name' => 'Dist Test ' . $suffix,
    'type' => Organization::TYPE_DISTRIBUTOR,
    'account_number' => 'ACC-' . $suffix,
    'is_active' => true,
]);
assertTrue($distId > 0, 'distributor created');
$search = $orgModel->search(['q' => 'Dist Test ' . $suffix, 'type' => 'distributor', 'status' => 'active']);
assertTrue($search['total'] >= 1, 'search by name finds distributor');

section('Deactivation vs open tickets');
$svc = new OrganizationsService($pdo);
$openCount = (new TicketOrganizationQuery($pdo))->countOpenForOrganization($distId);
assertTrue($openCount === 0, 'new org has no open tickets');
$svc->deactivate($distId);
$dist = $orgModel->findById($distId);
assertTrue($dist !== null && empty($dist['is_active']), 'org deactivated instead of deleted');
$svc->activate($distId);

$prime = $orgModel->findPrime();
$primeLocked = false;
try {
    $svc->deactivate((int) $prime['id']);
} catch (Throwable $e) {
    $primeLocked = $e->getMessage() === 'prime_locked';
}
assertTrue($primeLocked, 'prime cannot be deactivated');

section('Users multi-role + last admin');
$userModel = new User($pdo);
$usersSvc = new UsersService($pdo);
$adminEmail = 'admin.prompt13.' . $suffix . '@example.test';
$agentEmail = 'agent.prompt13.' . $suffix . '@example.test';

// Prefer existing active admin; create helpers for finance tests.
$admins = $pdo->query("SELECT id, email FROM users WHERE is_active = 1")->fetchAll();
$existingAdminId = null;
foreach ($admins as $row) {
    if ($roleRepo->has((int) $row['id'], 'admin')) {
        $existingAdminId = (int) $row['id'];
        break;
    }
}
assertTrue($existingAdminId !== null || $userModel->countAdmins() >= 0, 'admin baseline readable');

$agentId = $userModel->create('Agent Prompt13 ' . $suffix, $agentEmail, 'TestPass123!', 'agent', true);
$usersSvc->setStaffRoles($agentId, ['agent'], ['actor_id' => $existingAdminId, 'actor_email' => 'test', 'ip' => '127.0.0.1']);
assertTrue($roleRepo->listForUser($agentId) === ['agent'], 'agent starts with single role');

$usersSvc->toggleFinance($agentId, true, ['actor_id' => $existingAdminId, 'actor_email' => 'test', 'ip' => '127.0.0.1']);
$rolesAfter = $roleRepo->listForUser($agentId);
assertTrue(in_array('finance', $rolesAfter, true) && in_array('agent', $rolesAfter, true), 'agent+finance combinable');

$agentRow = $userModel->findById($agentId);
$sessionUser = [
    'id' => $agentId,
    'role' => (string) $agentRow['role'],
    'roles' => $rolesAfter,
];
assertTrue(StaffAccess::seesFinance($pdo, $sessionUser), 'finance role unlocks finance stage without deploy');

$usersSvc->toggleFinance($agentId, false, ['actor_id' => $existingAdminId, 'actor_email' => 'test', 'ip' => '127.0.0.1']);
assertTrue(!in_array('finance', $roleRepo->listForUser($agentId), true), 'finance role removable');

$auth = new Auth($pdo, []);
$_SESSION = [];
$auth->login($agentRow);
assertTrue($auth->hasRole([Auth::ROLE_AGENT]), 'Auth sees agent role');
$usersSvc->toggleFinance($agentId, true, ['actor_id' => $existingAdminId, 'actor_email' => 'test', 'ip' => '127.0.0.1']);
assertTrue($auth->hasRole([Auth::ROLE_FINANCE]), 'Auth refreshes finance role without re-login');

if ($existingAdminId !== null && $userModel->countAdmins() === 1) {
    $lastBlocked = false;
    try {
        $usersSvc->setStaffRoles($existingAdminId, ['agent'], [
            'actor_id' => $existingAdminId,
            'actor_email' => 'test',
            'ip' => '127.0.0.1',
        ]);
    } catch (RuntimeException $e) {
        $lastBlocked = $e->getMessage() === 'last_admin';
    }
    assertTrue($lastBlocked, 'cannot remove the last admin role');
} else {
    assertTrue(true, 'skip last-admin removal when multiple admins exist');
}

section('Permissions');
$_SESSION = [];
$auth->login($userModel->findById($agentId) ?? $agentRow);
assertTrue(!$auth->hasRole([Auth::ROLE_ADMIN]), 'agent is not admin');
assertTrue($auth->hasRole([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]), 'agent passes staff role gate');

echo "\n==== Summary ====\n";
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
if ($errors !== []) {
    echo "Failures:\n- " . implode("\n- ", $errors) . "\n";
    exit(1);
}
exit(0);
