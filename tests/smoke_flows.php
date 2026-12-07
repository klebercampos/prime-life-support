<?php

declare(strict_types=1);

/**
 * Regressão dos fluxos atuais, pela URL, antes e depois da modularização.
 *
 * Usage: php tests/smoke_flows.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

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

/**
 * @param array<string, mixed> $session
 * @param array<string, scalar|null> $get
 * @param array<string, scalar|null> $post
 * @return array{code: int, headers: list<string>, body: string, location: string}
 */
function smoke_request(
    string $sessionPath,
    string $sessionId,
    string $method,
    string $route,
    array $get = [],
    array $post = [],
    array $session = []
): array {
    $root = dirname(__DIR__);
    $out = $sessionPath . DIRECTORY_SEPARATOR . 'out-' . bin2hex(random_bytes(4)) . '.json';
    $spec = $sessionPath . DIRECTORY_SEPARATOR . 'spec-' . bin2hex(random_bytes(4)) . '.json';
    $get['route'] = $route;
    $payload = [
        'out' => $out,
        'session_path' => $sessionPath,
        'session_id' => $sessionId,
        'method' => $method,
        'get' => $get,
        'post' => $post,
        'session' => $session,
        'uri' => '/?route=' . $route,
    ];
    file_put_contents($spec, json_encode($payload));

    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tests/support/dispatch.php') . ' ' . escapeshellarg($spec);
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes, $root);
    if (!is_resource($proc)) {
        return ['code' => 0, 'headers' => [], 'body' => '', 'location' => ''];
    }
    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($proc);

    $raw = is_file($out) ? (string) file_get_contents($out) : '';
    @unlink($spec);
    @unlink($out);
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [
            'code' => 0,
            'headers' => [],
            'body' => $stdout . "\n" . $stderr . "\nexit {$exit}",
            'location' => '',
        ];
    }

    $headers = is_array($decoded['headers'] ?? null) ? $decoded['headers'] : [];
    $location = (string) ($decoded['location'] ?? '');
    if ($location === '') {
        foreach ($headers as $header) {
            if (is_string($header) && preg_match('/^Location:\s*(.+)$/i', $header, $m)) {
                $location = trim($m[1]);
            }
        }
    }

    return [
        'code' => (int) ($decoded['code'] ?? 0),
        'headers' => $headers,
        'body' => (string) ($decoded['body'] ?? ''),
        'location' => $location,
    ];
}

function csrf_from(string $html): string
{
    if (preg_match('/name="_csrf" value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }

    return '';
}

function location_has(string $location, string $needle): bool
{
    return $location !== '' && str_contains($location, $needle);
}

echo "Prime Life Support — smoke dos fluxos atuais\n";
echo str_repeat('-', 52) . "\n";

$pdo = db();
assertTrue($pdo instanceof PDO, 'Banco disponível para o smoke');

$unique = bin2hex(random_bytes(4));
$email = "smoke.{$unique}@example.test";
$company = "Smoke Org {$unique}";
$issue = "Problema de smoke {$unique} no equipamento de teste.";

$sessionPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pls-smoke-' . $unique;
mkdir($sessionPath, 0700, true);
$publicSession = 'smoke' . $unique . 'pub';
$guestSession = 'smoke' . $unique . 'guest';
$staffSession = 'smoke' . $unique . 'staff';

$userModel = new User($pdo);
$adminId = $userModel->create('Smoke Admin', "smoke.admin.{$unique}@example.test", 'Smoke-Test-2026!', 'admin', true);
assertTrue($adminId > 0, 'Usuário admin de smoke criado');

section('Abrir chamado');

$home = smoke_request($sessionPath, $publicSession, 'GET', 'home');
assertTrue($home['code'] === 200, 'Home responde 200');
assertTrue(str_contains($home['body'], 'route=ticket/create'), 'Home oferece abrir chamado');
assertTrue(str_contains($home['body'], 'route=ticket/track'), 'Home oferece acompanhar');
assertTrue(str_contains($home['body'], 'data-i18n="nav.new_ticket"'), 'Menu público tem Abrir Chamado');
assertTrue(str_contains($home['body'], 'data-i18n="nav.track_ticket"'), 'Menu público tem Acompanhar');
assertTrue(!str_contains($home['body'], 'data-i18n="nav.login"'), 'Menu público não tem Login');
assertTrue(!str_contains($home['body'], 'data-i18n="nav.users"'), 'Visitante não vê Usuários');
assertTrue(!str_contains($home['body'], 'data-i18n="nav.organizations"'), 'Visitante não vê Organizações');

$create = smoke_request($sessionPath, $publicSession, 'GET', 'ticket/create');
assertTrue($create['code'] === 200, 'Formulário de abertura responde 200');
assertTrue(str_contains($create['body'], 'name="company_name"'), 'Formulário pede a instituição');
$csrf = csrf_from($create['body']);
assertTrue($csrf !== '', 'Formulário traz token CSRF');

$rejected = smoke_request($sessionPath, $publicSession, 'POST', 'ticket/store', [], [
    'company_name' => $company,
]);
assertTrue(location_has($rejected['location'], 'ticket/create'), 'POST sem CSRF volta para o formulário');

if (preg_match('/name="portal_token" value="([^"]+)"/', $create['body'], $tokenMatch) !== 1) {
    $tokenMatch = [1 => ''];
}
$pdo->prepare('DELETE FROM rate_limits WHERE rate_key LIKE :key')->execute(['key' => 'portal:%']);
$stored = smoke_request($sessionPath, $publicSession, 'POST', 'ticket/store', [], [
    '_csrf' => $csrf,
    'portal_token' => $tokenMatch[1],
    'privacy_ok' => '1',
    'opened_by_channel' => 'end_customer',
    'company_name' => $company,
    'contact_person' => 'Smoke Contact',
    'email' => $email,
    'phone_country' => '+1',
    'phone_national' => '5550100',
    'category' => 'operation',
    'urgency' => 'normal',
    'product_name' => 'Microscopio Smoke',
    'brand' => 'Prime',
    'model' => 'SM-1',
    'item_number' => '',
    'serial_number' => 'SMK-' . $unique,
    'purchase_date' => '',
    'purchase_origin' => 'Outros',
    'issue_description' => $issue,
], [
    'portal_form_at' => time() - 60,
]);
assertTrue(location_has($stored['location'], 'access/verify'), 'Abertura pública pede confirmação de e-mail');
assertTrue(!location_has($stored['location'], 'protocol='), 'Abertura pública não devolve o protocolo na URL');

$publicRow = $pdo->prepare(
    'SELECT t.id, t.protocol, t.status_code
     FROM tickets t
     INNER JOIN customers c ON c.id = t.customer_id
     WHERE c.email = :email
     ORDER BY t.id DESC
     LIMIT 1'
);
$publicRow->execute(['email' => $email]);
$publicTicket = $publicRow->fetch(PDO::FETCH_ASSOC);
$publicProtocol = is_array($publicTicket) ? (string) $publicTicket['protocol'] : '';
$publicTicketId = is_array($publicTicket) ? (int) $publicTicket['id'] : 0;
assertTrue($publicProtocol !== '' && $publicTicketId > 0, 'Chamado público gravado no banco');
assertTrue(is_array($publicTicket) && (string) $publicTicket['status_code'] === 'unverified', 'Chamado público fica unverified');

section('Acompanhar');

$trackForm = smoke_request($sessionPath, $publicSession, 'GET', 'ticket/track');
assertTrue($trackForm['code'] === 200, 'Acompanhar responde 200');
assertTrue(str_contains($trackForm['body'], 'name="email"'), 'Acompanhar pede o e-mail');
assertTrue(str_contains($trackForm['body'], 'name="protocol"'), 'Acompanhar pede o protocolo opcional');
$trackCsrf = csrf_from($trackForm['body']);
assertTrue($trackCsrf !== '', 'Acompanhar traz token CSRF');

$lookup = smoke_request($sessionPath, $publicSession, 'POST', 'ticket/lookup', [], [
    '_csrf' => $trackCsrf,
    'protocol' => $publicProtocol,
    'email' => $email,
]);
assertTrue(location_has($lookup['location'], 'ticket/track'), 'Consulta redireciona para o pedido de link');
assertTrue(!location_has($lookup['location'], $publicProtocol), 'Consulta não abre o chamado pelo protocolo');

$tracked = smoke_request($sessionPath, $publicSession, 'GET', 'ticket/track', [
    'protocol' => $publicProtocol,
    'email' => $email,
]);
assertTrue($tracked['code'] === 200, 'Pedido de link responde 200');
assertTrue(!str_contains($tracked['body'], $issue), 'Protocolo e e-mail digitados não mostram o problema');

section('Painel, detalhe, RMA, notificações, organizações, usuários, histórico');

$guest = smoke_request($sessionPath, $guestSession, 'GET', 'admin');
assertTrue(location_has($guest['location'], 'auth/login'), 'Painel sem sessão vai para o login');

$staff = [
    'auth_user' => [
        'id' => $adminId,
        'name' => 'Smoke Admin',
        'email' => "smoke.admin.{$unique}@example.test",
        'role' => 'admin',
        'must_change_password' => false,
    ],
    'auth_last_activity' => time(),
];

$dashboard = smoke_request($sessionPath, $staffSession, 'GET', 'admin', [], [], $staff);
assertTrue($dashboard['code'] === 200, 'Painel da equipe responde 200');
assertTrue(str_contains($dashboard['body'], 'name="q"'), 'Painel tem busca');
assertTrue(str_contains($dashboard['body'], 'name="status"'), 'Painel tem filtro de status');
foreach ([
    'data-i18n="nav.admin"',
    'data-i18n="admin.equipment"',
    'data-i18n="nav.organizations"',
    'data-i18n="nav.notifications"',
    'data-i18n="nav.users"',
    'route=admin/equipment',
    'route=admin/organizations',
    'route=admin/notifications',
    'route=admin/users',
] as $menuBit) {
    assertTrue(str_contains($dashboard['body'], $menuBit), 'Menu do painel contém ' . $menuBit);
}
assertTrue(!str_contains($dashboard['body'], 'data-i18n="nav.distributor_portal"'), 'Admin não vê o portal do distribuidor');
assertTrue($publicProtocol !== '' && !str_contains($dashboard['body'], $publicProtocol), 'Painel não mostra chamado unverified');

$hidden = smoke_request($sessionPath, $staffSession, 'GET', 'admin/ticket', ['id' => (string) $publicTicketId], [], $staff);
assertTrue(location_has($hidden['location'], 'route=admin'), 'Detalhe de chamado unverified não abre');

$staffCreate = smoke_request($sessionPath, $staffSession, 'GET', 'ticket/create', [], [], $staff);
$staffCsrf = csrf_from($staffCreate['body']);
$staffToken = '';
if (preg_match('/name="portal_token" value="([^"]+)"/', $staffCreate['body'], $staffTokenMatch) === 1) {
    $staffToken = $staffTokenMatch[1];
}
$staffEmail = "smoke.staff.{$unique}@example.test";
$staff['portal_form_at'] = time() - 60;
$staffStored = smoke_request($sessionPath, $staffSession, 'POST', 'ticket/store', [], [
    '_csrf' => $staffCsrf,
    'portal_token' => $staffToken,
    'privacy_ok' => '1',
    'opened_by_channel' => 'prime',
    'company_name' => $company . ' Staff',
    'contact_person' => 'Smoke Staff Contact',
    'email' => $staffEmail,
    'phone_country' => '+1',
    'phone_national' => '5550101',
    'category' => 'operation',
    'urgency' => 'normal',
    'product_name' => 'Microscopio Smoke Staff',
    'brand' => 'Prime',
    'model' => 'SM-2',
    'item_number' => '',
    'serial_number' => 'SMK-S-' . $unique,
    'purchase_date' => '',
    'purchase_origin' => 'Outros',
    'issue_description' => $issue . ' equipe',
], $staff);
assertTrue(location_has($staffStored['location'], 'ticket/receipt'), 'Abertura da equipe redireciona para o comprovante');
$protocol = '';
if (preg_match('/protocol=([^&]+)/', $staffStored['location'], $m)) {
    $protocol = urldecode($m[1]);
}
assertTrue($protocol !== '', 'Comprovante da equipe recebe o protocolo');

$ticketId = 0;
$idStmt = $pdo->prepare('SELECT id, status_code FROM tickets WHERE protocol = :p LIMIT 1');
$idStmt->execute(['p' => $protocol]);
$staffTicket = $idStmt->fetch(PDO::FETCH_ASSOC);
$ticketId = is_array($staffTicket) ? (int) $staffTicket['id'] : 0;
assertTrue($ticketId > 0 && is_array($staffTicket) && (string) $staffTicket['status_code'] === 'open', 'Chamado da equipe nasce open');

$detail = smoke_request($sessionPath, $staffSession, 'GET', 'admin/ticket', ['id' => (string) $ticketId], [], $staff);
assertTrue($detail['code'] === 200 && $ticketId > 0, 'Detalhe do chamado responde 200');
assertTrue($ticketId > 0 && str_contains($detail['body'], $protocol), 'Detalhe mostra o protocolo');
assertTrue(
    $ticketId > 0 && (
        str_contains($detail['body'], 'data-i18n="tickets.tab.activity"')
        || str_contains($detail['body'], '>Atividade<')
    ),
    'Detalhe tem o histórico'
);
assertTrue($ticketId > 0 && str_contains($detail['body'], 'Chamado aberto'), 'Histórico registra a abertura');

$rma = smoke_request($sessionPath, $staffSession, 'GET', 'rma/create', ['ticket_id' => (string) $ticketId], [], $staff);
assertTrue($rma['code'] === 200, 'Emissão de RMA responde 200');
assertTrue(str_contains($rma['body'], 'name="reason_code"') || str_contains($rma['body'], 'rma/store'), 'Formulário de RMA está na página');

$notifications = smoke_request($sessionPath, $staffSession, 'GET', 'admin/notifications', [], [], $staff);
assertTrue($notifications['code'] === 200, 'Notificações respondem 200');
assertTrue(str_contains($notifications['body'], 'data-i18n="admin.notifications.title"') || str_contains($notifications['body'], 'admin.notifications.history'), 'Tela de notificações abre');

$orgs = smoke_request($sessionPath, $staffSession, 'GET', 'admin/organizations', [], [], $staff);
assertTrue($orgs['code'] === 200, 'Organizações respondem 200');
assertTrue(str_contains($orgs['body'], 'data-i18n="org.title"'), 'Tela de organizações abre');

$users = smoke_request($sessionPath, $staffSession, 'GET', 'admin/users', [], [], $staff);
assertTrue($users['code'] === 200, 'Usuários respondem 200');
assertTrue(str_contains($users['body'], 'data-i18n="auth.users_title"'), 'Tela de usuários abre');

$equipment = smoke_request($sessionPath, $staffSession, 'GET', 'admin/equipment', [], [], $staff);
assertTrue($equipment['code'] === 200, 'Histórico por equipamento responde 200');

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
echo "Protocolo: {$protocol}\n";

foreach (glob($sessionPath . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
    if (is_file($file)) {
        @unlink($file);
    }
}
@rmdir($sessionPath);

if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nSMOKE: FALHOU\n";
    exit(1);
}

echo "\nSMOKE: OK\n";
exit(0);
