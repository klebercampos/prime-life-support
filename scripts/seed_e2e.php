<?php

declare(strict_types=1);

use App\Modules\Tickets\Services\TicketStatus;
use Tests\Support\Fixtures;
use Tests\Support\TestDatabase;

/**
 * Seeds fictitious staff users into prime_support_test for Playwright.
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

TestDatabase::boot($root);
$pdo = TestDatabase::pdo();
$fixtures = new Fixtures($pdo);
$fixtures->seedStaffAndOrg();

$open = $fixtures->createTicket(Fixtures::CUSTOMER_EMAIL, TicketStatus::OPEN, 'PLS-E2EOPEN01');
$fixtures->addParticipant($open['id'], Fixtures::CUSTOMER_EMAIL, 'active', 'requester');
$dup = $fixtures->createTicket('qa.duplicate@example.test', TicketStatus::OPEN, 'PLS-E2EDUP001');
$fixtures->addParticipant($dup['id'], 'qa.duplicate@example.test', 'active', 'requester');

if (!is_dir($root . '/storage')) {
    mkdir($root . '/storage', 0770, true);
}

file_put_contents(
    $root . '/storage/e2e-credentials.json',
    json_encode([
        'admin_email' => Fixtures::ADMIN_EMAIL,
        'admin_password' => Fixtures::ADMIN_PASSWORD,
        'agent_email' => Fixtures::AGENT_EMAIL,
        'agent_password' => Fixtures::AGENT_PASSWORD,
        'finance_email' => Fixtures::FINANCE_EMAIL,
        'finance_password' => Fixtures::FINANCE_PASSWORD,
        'customer_email' => Fixtures::CUSTOMER_EMAIL,
        'open_protocol' => $open['protocol'],
        'open_ticket_id' => $open['id'],
        'dup_protocol' => $dup['protocol'],
        'dup_ticket_id' => $dup['id'],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
);

echo "E2E fixtures ok\n";
