<?php

declare(strict_types=1);

/**
 * Staff dashboard: filters, sort, pagination, permissions and unverified exclusion.
 *
 * Usage: php tests/test_dashboard.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Models\Customer;
use App\Models\Product;
use App\Models\Rma;
use App\Models\Ticket;
use App\Models\User;
use App\Modules\Dashboard\Services\DashboardFilters;
use App\Modules\Dashboard\Services\SavedViews;
use App\Modules\Dashboard\Services\StaffAccess;
use App\Modules\Dashboard\Services\TicketListQuery;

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
 * @return array{code: int, body: string, location: string}
 */
function dash_request(string $sessionPath, string $sessionId, string $method, string $route, array $get = [], array $post = [], array $session = []): array
{
    $root = dirname(__DIR__);
    $out = $sessionPath . DIRECTORY_SEPARATOR . 'out-' . bin2hex(random_bytes(4)) . '.json';
    $spec = $sessionPath . DIRECTORY_SEPARATOR . 'spec-' . bin2hex(random_bytes(4)) . '.json';
    $get['route'] = $route;
    file_put_contents($spec, json_encode([
        'out' => $out,
        'session_path' => $sessionPath,
        'session_id' => $sessionId,
        'method' => $method,
        'get' => $get,
        'post' => $post,
        'session' => $session,
        'uri' => '/?route=' . $route,
    ]));
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . '/tests/support/dispatch.php') . ' ' . escapeshellarg($spec);
    $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    if (!is_resource($proc)) {
        return ['code' => 0, 'body' => '', 'location' => ''];
    }
    fclose($pipes[0]);
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $decoded = json_decode((string) (is_file($out) ? file_get_contents($out) : ''), true);
    @unlink($spec);
    @unlink($out);
    if (!is_array($decoded)) {
        return ['code' => 0, 'body' => '', 'location' => ''];
    }

    return [
        'code' => (int) ($decoded['code'] ?? 0),
        'body' => (string) ($decoded['body'] ?? ''),
        'location' => (string) ($decoded['location'] ?? ''),
    ];
}

echo "Prime Life Science — Dashboard\n";
echo str_repeat('-', 40) . "\n";

$pdo = db();
$query = new TicketListQuery($pdo);
$ticketModel = new Ticket($pdo);
$customerModel = new Customer($pdo);
$productModel = new Product($pdo);
$rmaModel = new Rma($pdo);
$unique = bin2hex(random_bytes(4));
$actor = 'Dash ' . $unique;
$customerIds = [];
$createdTickets = [];

$makeCustomer = static function (string $company) use ($customerModel, $productModel, $unique, &$customerIds): array {
    $customerId = $customerModel->create([
        'company_name' => $company,
        'account_number' => 'D9-' . bin2hex(random_bytes(2)),
        'contact_person' => 'Solicitante ' . $company,
        'email' => 'dash.' . bin2hex(random_bytes(3)) . '@example.test',
        'phone' => '5511999990000',
        'address' => 'Rua Teste',
        'city' => 'Campinas',
        'state' => 'SP',
        'zip_code' => '13000-000',
        'fax' => null,
    ]);
    $customerIds[] = $customerId;
    $productId = $productModel->create([
        'customer_id' => $customerId,
        'product_name' => 'Produto ' . $company,
        'brand' => 'Prime',
        'model' => 'D9',
        'item_number' => '7702',
        'serial_number' => 'SN-' . strtoupper(bin2hex(random_bytes(3))),
        'purchase_date' => '2025-03-01',
        'purchase_origin' => 'Prime',
    ]);

    return [$customerId, $productId];
};

$makeTicket = static function (int $customerId, int $productId, string $status, string $suffix) use ($ticketModel, $unique, &$createdTickets): int {
    $id = $ticketModel->create([
        'protocol' => 'D9' . strtoupper(substr($unique, 0, 4)) . $suffix,
        'customer_id' => $customerId,
        'product_id' => $productId,
        'issue_description' => 'Painel ' . $unique . ' ' . $suffix,
        'status' => $status,
        'is_notified' => $status !== 'open',
        'opened_by_channel' => 'prime',
    ]);
    $createdTickets[] = $id;

    return $id;
};

section('Permissão');

assertTrue(StaffAccess::seesFinance($pdo, ['role' => 'admin', 'id' => 1]), 'Admin vê a fila financeira');
assertTrue(StaffAccess::seesFinance($pdo, ['role' => 'finance', 'id' => 1]), 'Papel finance vê a fila financeira');
assertTrue(!StaffAccess::seesFinance($pdo, ['role' => 'agent', 'id' => 1]), 'Agent sem finance não vê a fila');
assertTrue(StaffAccess::isAdmin(['role' => 'admin']), 'Admin identificado');
assertTrue(!StaffAccess::isAdmin(['role' => 'finance']), 'Finance não é admin');

section('Filtros, ordenação, paginação e unverified');

[$customerId, $productId] = $makeCustomer('Empresa ' . $unique);
$email = (string) $pdo->query('SELECT email FROM customers WHERE id = ' . (int) $customerId)->fetchColumn();
$serial = (string) $pdo->query('SELECT serial_number FROM products WHERE id = ' . (int) $productId)->fetchColumn();

$openId = $makeTicket($customerId, $productId, 'open', 'OPEN');
$mineId = $makeTicket($customerId, $productId, 'open', 'MINE');
$ticketModel->assignTo($mineId, $actor);
$pdo->prepare('UPDATE tickets SET is_notified = 1 WHERE id = :id')->execute(['id' => $mineId]);
$staleId = $makeTicket($customerId, $productId, 'open', 'STALE');
$ticketModel->assignTo($staleId, $actor);
$pdo->prepare('UPDATE tickets SET is_notified = 1, updated_at = DATE_SUB(NOW(), INTERVAL 10 DAY) WHERE id = :id')->execute(['id' => $staleId]);
$freshId = $makeTicket($customerId, $productId, 'open', 'FRESH');
$pdo->prepare('UPDATE tickets SET is_notified = 1, urgency = :urgency WHERE id = :id')->execute(['urgency' => 'low', 'id' => $freshId]);
$highId = $makeTicket($customerId, $productId, 'open', 'HIGH');
$pdo->prepare('UPDATE tickets SET is_notified = 1, urgency = :urgency WHERE id = :id')->execute(['urgency' => 'high', 'id' => $highId]);
$rmaTicket = $makeTicket($customerId, $productId, 'open', 'RMA1');
$pdo->prepare('UPDATE tickets SET is_notified = 1 WHERE id = :id')->execute(['id' => $rmaTicket]);
$rmaNumber = $rmaModel->generateNumber();
$rmaModel->create([
    'rma_number' => $rmaNumber,
    'ticket_id' => $rmaTicket,
    'snapshot' => ['company_name' => 'Empresa'],
    'date_issued' => date('Y-m-d'),
    'processed_by' => 'Equipe',
    'quantity' => 1,
    'reason_code' => 5,
    'action_required' => 'Repair',
    'status' => 'issued',
]);
$receivedTicket = $makeTicket($customerId, $productId, 'open', 'RMA2');
$pdo->prepare('UPDATE tickets SET is_notified = 1 WHERE id = :id')->execute(['id' => $receivedTicket]);
$rmaModel->create([
    'rma_number' => $rmaModel->generateNumber(),
    'ticket_id' => $receivedTicket,
    'snapshot' => ['company_name' => 'Empresa'],
    'date_issued' => date('Y-m-d'),
    'processed_by' => 'Equipe',
    'quantity' => 1,
    'reason_code' => 5,
    'action_required' => 'Repair',
    'status' => 'received',
]);
$dupId = $makeTicket($customerId, $productId, 'open', 'DUP1');
$pdo->prepare('UPDATE tickets SET is_notified = 1, possible_duplicate_of = :other WHERE id = :id')->execute([
    'other' => $openId,
    'id' => $dupId,
]);
$newId = $makeTicket($customerId, $productId, 'open', 'NEW1');
$pdo->prepare('UPDATE tickets SET is_notified = 0 WHERE id = :id')->execute(['id' => $newId]);
$hiddenId = $makeTicket($customerId, $productId, 'unverified', 'HIDE');
$hidden = $ticketModel->findById($hiddenId);
$hiddenProtocol = (string) ($hidden['protocol'] ?? '');
$hiddenRma = $rmaModel->generateNumber();
$rmaModel->create([
    'rma_number' => $hiddenRma,
    'ticket_id' => $hiddenId,
    'snapshot' => ['company_name' => 'Empresa'],
    'date_issued' => date('Y-m-d'),
    'processed_by' => 'Equipe',
    'quantity' => 1,
    'reason_code' => 5,
    'action_required' => 'Repair',
    'status' => 'issued',
]);

$openProtocol = (string) $ticketModel->findById($openId)['protocol'];
$userId = 0;

$contains = static function (array $page, int $id): bool {
    foreach ($page['rows'] as $row) {
        if ((int) $row['id'] === $id) {
            return true;
        }
    }

    return false;
};

foreach (['unassigned' => $openId, 'mine' => $mineId, 'stale' => $staleId, 'rma' => $rmaTicket, 'new' => $newId, 'duplicate' => $dupId] as $queue => $id) {
    $filters = DashboardFilters::fromQuery(['queue' => $queue, 'q' => $unique]);
    $page = $query->page($filters, $userId, $actor);
    $count = $query->count($filters, $userId, $actor);
    assertTrue($count === $page['total'], "Indicador/lista {$queue} têm a mesma contagem");
    assertTrue($contains($page, $id), "Fila {$queue} inclui o chamado esperado");
    assertTrue(!$contains($page, $hiddenId), "Fila {$queue} exclui unverified");
}

$global = $query->indicators($userId, $actor);
foreach (DashboardFilters::QUEUES as $queue) {
    $only = $query->page(DashboardFilters::fromQuery(['queue' => $queue]), $userId, $actor);
    assertTrue($global[$queue] === $only['total'], "Indicador {$queue} igual à lista só com esse filtro");
}

$byProtocol = $query->page(DashboardFilters::fromQuery(['q' => $hiddenProtocol]), $userId, $actor);
assertTrue($byProtocol['total'] === 0, 'Busca pelo protocolo unverified não lista o chamado');
$byEmail = $query->page(DashboardFilters::fromQuery(['q' => $email]), $userId, $actor);
assertTrue($byEmail['total'] > 0 && !$contains($byEmail, $hiddenId), 'Busca por e-mail ignora unverified');
$bySerial = $query->page(DashboardFilters::fromQuery(['q' => $serial]), $userId, $actor);
assertTrue($contains($bySerial, $openId) && !$contains($bySerial, $hiddenId), 'Busca por série ignora unverified');
$byRma = $query->page(DashboardFilters::fromQuery(['q' => $rmaNumber]), $userId, $actor);
assertTrue($contains($byRma, $rmaTicket) && !$contains($byRma, $hiddenId), 'Busca por número de RMA');
$byCompany = $query->page(DashboardFilters::fromQuery(['q' => 'Empresa ' . $unique]), $userId, $actor);
assertTrue(!$contains($byCompany, $hiddenId), 'Busca por empresa ignora unverified');

$high = $query->page(DashboardFilters::fromQuery(['q' => $unique, 'urgency' => 'high']), $userId, $actor);
assertTrue($contains($high, $highId) && !$contains($high, $freshId), 'Filtro de urgência');
$idle = $query->page(DashboardFilters::fromQuery(['q' => $unique, 'idle' => 7]), $userId, $actor);
assertTrue($contains($idle, $staleId) && !$contains($idle, $freshId), 'Chip de 7 dias deixa o chamado recente de fora');
$anyIdle = $query->page(DashboardFilters::fromQuery(['q' => $unique]), $userId, $actor);
assertTrue($contains($anyIdle, $freshId), 'Sem chip de parados, o chamado recente aparece');

$received = $query->page(DashboardFilters::fromQuery(['queue' => 'rma', 'q' => $unique]), $userId, $actor);
assertTrue(!$contains($received, $receivedTicket), 'RMA já recebido não entra na fila de espera');

$foundIssued = false;
$foundHidden = false;
$financePages = $query->financePage(1)['pages'];
for ($financePage = 1; $financePage <= $financePages; $financePage++) {
    foreach ($query->financePage($financePage)['rows'] as $financeRow) {
        $number = (string) ($financeRow['rma_number'] ?? '');
        if ($number === $rmaNumber) {
            $foundIssued = true;
        }
        if ($number === $hiddenRma) {
            $foundHidden = true;
        }
    }
}
assertTrue($foundIssued, 'Lista financeira inclui RMA aguardando');
assertTrue(!$foundHidden, 'Lista financeira não inclui RMA de chamado unverified');

$sorted = $query->page(DashboardFilters::fromQuery([
    'q' => $unique,
    'sort' => 'protocol',
    'dir' => 'asc',
    'page' => 1,
]), $userId, $actor);
$protocols = array_map(static fn (array $row): string => (string) $row['protocol'], $sorted['rows']);
$ordered = $protocols;
sort($ordered, SORT_STRING);
assertTrue($protocols === $ordered, 'Ordenação por protocolo crescente');

[$pageCustomer] = $makeCustomer('Pagina ' . $unique);
$pageProduct = (int) $pdo->query('SELECT id FROM products WHERE customer_id = ' . (int) $pageCustomer . ' ORDER BY id DESC LIMIT 1')->fetchColumn();
for ($i = 0; $i < 30; $i++) {
    $makeTicket($pageCustomer, $pageProduct, 'open', 'P' . str_pad((string) $i, 2, '0', STR_PAD_LEFT));
}
$pageFilters = DashboardFilters::fromQuery(['q' => 'Pagina ' . $unique, 'page' => 1]);
$page1 = $query->page($pageFilters, $userId, $actor);
$page2 = $query->page(DashboardFilters::fromQuery(['q' => 'Pagina ' . $unique, 'page' => 2]), $userId, $actor);
assertTrue($page1['total'] === 30 && count($page1['rows']) === 25, 'Primeira página traz 25 de 30');
assertTrue(count($page2['rows']) === 5 && $page2['page'] === 2, 'Segunda página traz o restante');
$ids1 = array_map(static fn (array $row): int => (int) $row['id'], $page1['rows']);
$ids2 = array_map(static fn (array $row): int => (int) $row['id'], $page2['rows']);
assertTrue(array_intersect($ids1, $ids2) === [], 'As páginas não repetem chamados');

section('Visão pessoal');

$userModel = new User($pdo);
$viewUser = $userModel->create('Visao ' . $unique, "dash.view.{$unique}@example.test", 'Dash-Test-2026!', 'agent', true);
$views = new SavedViews($pdo);
$saved = $views->save($viewUser, 'Minha fila ' . $unique, DashboardFilters::fromQuery(['queue' => 'new', 'urgency' => 'high']));
assertTrue($saved, 'Visão pessoal gravada');
$listed = $views->listFor($viewUser);
$foundView = false;
foreach ($listed as $view) {
    if (($view['name'] ?? '') === 'Minha fila ' . $unique && ($view['filters']['queue'] ?? '') === 'new') {
        $foundView = true;
        $href = DashboardFilters::toQuery($view['filters']);
        assertTrue(str_contains($href, 'queue=new') && str_contains($href, 'urgency=high'), 'A visão volta para a URL do filtro');
        assertTrue($views->delete($viewUser, (int) $view['id']), 'Visão pessoal excluída pelo dono');
    }
}
assertTrue($foundView, 'A visão aparece só para o usuário');
assertTrue($views->listFor($viewUser) === [] || !array_filter(
    $views->listFor($viewUser),
    static fn (array $view): bool => ($view['name'] ?? '') === 'Minha fila ' . $unique
), 'A visão excluída sai da lista');

section('Tela e permissões');

$sessionPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pls-dash-' . $unique;
mkdir($sessionPath, 0700, true);
$staff = [
    'auth_user' => [
        'id' => $viewUser,
        'name' => $actor,
        'email' => "dash.view.{$unique}@example.test",
        'role' => 'admin',
        'must_change_password' => false,
    ],
    'auth_last_activity' => time(),
];
$adminPage = dash_request($sessionPath, 'dash' . $unique . 'a', 'GET', 'admin', ['q' => $openProtocol], [], $staff);
assertTrue($adminPage['code'] === 200, 'Painel do admin responde 200');
assertTrue(str_contains($adminPage['body'], 'data-finance-queue'), 'Admin vê a lista financeira');
assertTrue(str_contains($adminPage['body'], 'data-unverified-count'), 'Admin vê o contador de e-mail sem lista');
assertTrue(str_contains($adminPage['body'], $openProtocol), 'A busca mostra o chamado aberto');
assertTrue(!str_contains($adminPage['body'], $hiddenProtocol), 'A tela não mostra o protocolo unverified');
assertTrue(str_contains($adminPage['body'], 'ticket-row__link'), 'A linha da tabela é um link');
assertTrue(str_contains($adminPage['body'], '/js/dashboard.js'), 'A tabela carrega a navegação por teclado');
assertTrue(str_contains($adminPage['body'], 'data-i18n="nav.public_portal"'), 'Portal público fica no menu da equipe');
assertTrue(str_contains($adminPage['body'], 'user-menu__logout'), 'Sair fica no menu do usuário');
assertTrue(preg_match('/<button[^>]*class="user-menu__logout"[^>]*data-i18n="nav.logout"/', $adminPage['body']) === 1, 'Sair não usa o estilo do idioma');
assertTrue(str_contains($adminPage['body'], 'data-i18n="nav.users"'), 'Admin vê Usuários');
assertTrue(str_contains($adminPage['body'], 'data-i18n="admin.equipment"'), 'Admin vê o histórico de equipamento');

$agent = $staff;
$agent['auth_user']['role'] = 'agent';
$agentPage = dash_request($sessionPath, 'dash' . $unique . 'g', 'GET', 'admin', [], [], $agent);
assertTrue(!str_contains($agentPage['body'], 'data-finance-queue'), 'Agent não vê a lista financeira');
assertTrue(!str_contains($agentPage['body'], 'data-unverified-count'), 'Agent não vê o contador de e-mail');
assertTrue(!str_contains($agentPage['body'], 'data-i18n="nav.users"'), 'Agent não vê Usuários');

$financeUser = $staff;
$financeUser['auth_user']['role'] = 'finance';
$financePage = dash_request($sessionPath, 'dash' . $unique . 'f', 'GET', 'admin', [], [], $financeUser);
assertTrue(str_contains($financePage['body'], 'data-finance-queue'), 'Finance vê a lista de RMAs');
assertTrue(!str_contains($financePage['body'], 'data-unverified-count'), 'Finance não vê o contador de admin');

$guest = dash_request($sessionPath, 'dash' . $unique . 'p', 'GET', 'home');
assertTrue(str_contains($guest['body'], 'data-i18n="nav.new_ticket"'), 'Visitante vê Abrir chamado');
assertTrue(!str_contains($guest['body'], 'user-menu__logout'), 'Visitante não tem menu de sair');
assertTrue(!str_contains($guest['body'], 'nav-menu'), 'Visitante vê o portal na barra, sem o menu da equipe');

$js = (string) file_get_contents($root . '/public/js/dashboard.js');
assertTrue(str_contains($js, 'ArrowDown') && str_contains($js, 'ArrowUp'), 'Setas movem o foco na tabela');

section('Desempenho');

$perfCustomer = $makeCustomer('Perf ' . $unique);
$perfProduct = (int) $pdo->query('SELECT id FROM products WHERE customer_id = ' . (int) $perfCustomer[0] . ' ORDER BY id DESC LIMIT 1')->fetchColumn();
$prefix = 'PF' . strtoupper(substr($unique, 0, 6));
$chunk = [];
$inserted = 0;
$flush = static function () use ($pdo, &$chunk, &$inserted): void {
    if ($chunk === []) {
        return;
    }
    $pdo->exec('INSERT INTO tickets (protocol, customer_id, product_id, issue_description, status, status_code, is_notified) VALUES ' . implode(',', $chunk));
    $inserted += count($chunk);
    $chunk = [];
};
for ($i = 0; $i < 5000; $i++) {
    $protocol = $prefix . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
    $chunk[] = '(' . $pdo->quote($protocol) . ',' . (int) $perfCustomer[0] . ',' . $perfProduct . ',' . $pdo->quote('carga') . ",'Aberto','open',1)";
    if (count($chunk) === 500) {
        $flush();
    }
}
$flush();
assertTrue($inserted === 5000, '5.000 chamados de teste inseridos');
$query->page(DashboardFilters::fromQuery([]), $userId, $actor);
$started = hrtime(true);
$timed = $query->page(DashboardFilters::fromQuery(['page' => 1]), $userId, $actor);
$ms = (hrtime(true) - $started) / 1_000_000;
assertTrue(count($timed['rows']) === 25, 'A listagem devolve 25 linhas');
assertTrue($ms < 500, 'Listagem com 5.000 chamados em ' . round($ms, 1) . ' ms');

$pdo->prepare('DELETE FROM tickets WHERE protocol LIKE :prefix')->execute(['prefix' => $prefix . '%']);

if ($createdTickets !== []) {
    $idList = implode(',', array_map('intval', $createdTickets));
    $pdo->exec('DELETE FROM tickets WHERE id IN (' . $idList . ')');
}
if ($customerIds !== []) {
    $idList = implode(',', array_map('intval', $customerIds));
    $pdo->exec('DELETE FROM products WHERE customer_id IN (' . $idList . ')');
    $pdo->exec('DELETE FROM customers WHERE id IN (' . $idList . ')');
}
$pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $viewUser]);

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    exit(1);
}

echo "\nDASHBOARD: OK\n";
exit(0);
