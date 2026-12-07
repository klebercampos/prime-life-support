<?php

declare(strict_types=1);

/**
 * Ticket detail: tabs, visibility, status transitions, merge and undo.
 *
 * Usage: php tests/test_ticket_detail.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Models\Customer;
use App\Models\Product;
use App\Models\Rma;
use App\Models\Ticket;
use App\Models\User;
use App\Modules\Notifications\Services\NotificationRecipients;
use App\Modules\Participants\Services\ParticipantsService;
use App\Modules\Tickets\Services\TicketMerge;
use App\Modules\Tickets\Services\TicketStatus;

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

function hidden_value(string $html, string $name): string
{
    $pattern = '/name="' . preg_quote($name, '/') . '" value="([^"]*)"/';
    if (!preg_match($pattern, $html, $matches)) {
        return '';
    }

    return html_entity_decode($matches[1], ENT_QUOTES);
}

/**
 * @param array<string, mixed> $session
 * @param array<string, scalar|null> $get
 * @param array<string, scalar|null> $post
 * @return array{code: int, body: string, location: string}
 */
function detail_request(string $sessionPath, string $sessionId, string $method, string $route, array $get = [], array $post = [], array $session = []): array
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

echo "Prime Life Science — Detalhe do chamado\n";
echo str_repeat('-', 40) . "\n";

$pdo = db();
$tickets = new Ticket($pdo);
$customers = new Customer($pdo);
$products = new Product($pdo);
$users = new User($pdo);
$unique = bin2hex(random_bytes(4));

$makePair = static function (string $item, string $suffix) use ($customers, $products, $tickets, $unique): array {
    $customerId = $customers->create([
        'company_name' => 'Empresa ' . $suffix . ' ' . $unique,
        'account_number' => 'TD-' . $suffix,
        'contact_person' => 'Pessoa ' . $suffix,
        'email' => 'detail.' . $suffix . '.' . $unique . '@example.test',
        'phone' => '5511988880000',
        'address' => 'Rua Teste',
        'city' => 'Campinas',
        'state' => 'SP',
        'zip_code' => '13000-000',
        'fax' => null,
    ]);
    $productId = $products->create([
        'customer_id' => $customerId,
        'product_name' => 'Produto ' . $suffix,
        'brand' => 'Prime',
        'model' => 'TD',
        'item_number' => $item,
        'serial_number' => 'SN-' . $suffix . '-' . strtoupper($unique),
        'purchase_date' => '2025-04-01',
        'purchase_origin' => 'Prime',
    ]);
    $id = $tickets->create([
        'protocol' => 'TD' . strtoupper(substr($unique, 0, 4)) . $suffix,
        'customer_id' => $customerId,
        'product_id' => $productId,
        'issue_description' => 'Descricao do problema ' . $suffix . ' ' . $unique,
        'status' => 'open',
        'is_notified' => true,
        'opened_by_channel' => 'prime',
    ]);

    return [$id, $customerId, $productId];
};

section('Número do item');

assertTrue(Ticket::itemNumber(['item_number' => '7702', 'equipment_item_number' => '9']) === '7702', 'O item do produto vence o do equipamento');
assertTrue(Ticket::itemNumber(['item_number' => '', 'equipment_item_number' => 'EQ-77']) === 'EQ-77', 'Item vazio usa o equipamento');
assertTrue(Ticket::itemNumber(['item_number' => '1']) === '1', 'O valor gravado 1 continua 1');
assertTrue(Ticket::itemNumber(['item_number' => 1]) === '', 'Quantidade numérica não vira número do item');

[$mainId] = $makePair('7702', 'A');
[$otherId] = $makePair('1', 'B');
[$equipTicket, , $equipProduct] = $makePair('TEMP', 'C');
$equipmentCode = 'eq' . $unique;
$pdo->prepare(
    'INSERT INTO equipment (model, item_number, product_name, brand, public_code)
     VALUES (:model, :item, :name, :brand, :code)'
)->execute([
    'model' => 'TD',
    'item' => 'EQ-77',
    'name' => 'Equipamento',
    'brand' => 'Prime',
    'code' => $equipmentCode,
]);
$equipmentId = (int) $pdo->lastInsertId();
$pdo->prepare('UPDATE products SET item_number = NULL WHERE id = :id')->execute(['id' => $equipProduct]);
$pdo->prepare('UPDATE tickets SET equipment_id = :equipment WHERE id = :id')->execute([
    'equipment' => $equipmentId,
    'id' => $equipTicket,
]);
$loadedMain = $tickets->findById($mainId);
$loadedOther = $tickets->findById($otherId);
$loadedEquip = $tickets->findById($equipTicket);
assertTrue(is_array($loadedMain) && Ticket::itemNumber($loadedMain) === '7702', 'O chamado 7702 não lê a quantidade');
assertTrue(is_array($loadedOther) && Ticket::itemNumber($loadedOther) === '1', 'SKU gravado como 1 segue 1 no banco');
assertTrue(is_array($loadedEquip) && Ticket::itemNumber($loadedEquip) === 'EQ-77', 'O detalhe usa o item do equipamento quando o produto está vazio');

$rma = new Rma($pdo);
$rma->create([
    'rma_number' => $rma->generateNumber(),
    'ticket_id' => $mainId,
    'snapshot' => ['company_name' => 'Empresa'],
    'date_issued' => date('Y-m-d'),
    'processed_by' => 'Equipe',
    'quantity' => 1,
    'reason_code' => 5,
    'action_required' => 'Repair',
    'status' => 'issued',
]);

$tickets->addMessage($mainId, 'CLIENT', 'Pessoa A', 'Mensagem inicial do participante.');
$tickets->addAttachment($mainId, 'foto.png', 'uploads/missing-' . $unique . '.png', 'image/png');
(new ParticipantsService($pdo))->addEmail($mainId, 'part.' . $unique . '@example.test', 'Participante', 'pending', 'end_customer', 20);
$pdo->prepare('UPDATE tickets SET possible_duplicate_of = :other WHERE id = :id')->execute([
    'other' => $otherId,
    'id' => $mainId,
]);

$admin = $users->create('Admin ' . $unique, 'detail.admin.' . $unique . '@example.test', 'Detail-Test-2026!', 'admin', true);
$agent = $users->create('Agente ' . $unique, 'detail.agent.' . $unique . '@example.test', 'Detail-Test-2026!', 'agent', true);
$finance = $admin;

$sessionPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pls-detail-' . $unique;
mkdir($sessionPath, 0700, true);
$staff = static function (int $id, string $name, string $email, string $role): array {
    return [
        'auth_user' => [
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'role' => $role,
            'must_change_password' => false,
        ],
        'auth_last_activity' => time(),
    ];
};
$adminSession = $staff($admin, 'Admin ' . $unique, 'detail.admin.' . $unique . '@example.test', 'admin');
$agentSession = $staff($agent, 'Agente ' . $unique, 'detail.agent.' . $unique . '@example.test', 'agent');
$financeSession = $staff($finance, 'Finance ' . $unique, 'detail.finance.' . $unique . '@example.test', 'finance');

section('Tela');

$adminPage = detail_request($sessionPath, 'td' . $unique . 'a', 'GET', 'admin/ticket', ['id' => $mainId], [], $adminSession);
assertTrue($adminPage['code'] === 200, 'Admin abre o detalhe');
assertTrue(str_contains($adminPage['body'], 'data-item-number="7702"'), 'A tela mostra 7702 e não a quantidade 1 do RMA');
assertTrue(str_contains($adminPage['body'], 'Descrição do problema'), 'O problema usa o rótulo descritivo');
assertTrue(str_contains($adminPage['body'], 'Número do item'), 'O item não usa o rótulo Item Number');
assertTrue(str_contains($adminPage['body'], 'admin/reply'), 'Há resposta pública');
assertTrue(str_contains($adminPage['body'], 'admin/note'), 'Há nota interna em outro formulário');
assertTrue(str_contains($adminPage['body'], 'admin/assign') && str_contains($adminPage['body'], 'admin/claim'), 'Responsável e assumir ficam no cabeçalho');
assertTrue(!str_contains($adminPage['body'], 'name="is_internal"'), 'A resposta não envia nota interna');
assertTrue(!str_contains($adminPage['body'], 'name="visibility"'), 'A resposta não escolhe visibilidade');
assertTrue(!str_contains($adminPage['body'], 'data-i18n="visibility.'), 'A tela não mostra o código de visibilidade');
assertTrue(str_contains($adminPage['body'], 'file/download') && str_contains($adminPage['body'], 'file/view'), 'Anexo tem visualização e download autenticado');
assertTrue(str_contains($adminPage['body'], 'detail.' . 'A.' . $unique . '@example.test'), 'A lista de destinatários inclui o solicitante');
assertTrue(!str_contains($adminPage['body'], 'name="agent_name"'), 'O compositor não repete o responsável');
$recipients = (new NotificationRecipients($pdo))->forVisibility(
    $loadedMain ?? [],
    'all',
    'detail.admin.' . $unique . '@example.test'
);
$recipientBlock = '';
if (preg_match('/class="ticket-recipients".*?<\/p>/s', $adminPage['body'], $block)) {
    $recipientBlock = $block[0];
}
foreach ($recipients as $recipient) {
    assertTrue(str_contains($recipientBlock, (string) $recipient['email']), 'Destinatário previsto: ' . $recipient['email']);
}
assertTrue(!str_contains($recipientBlock, 'detail.admin.' . $unique . '@example.test'), 'Quem envia não entra na lista');
assertTrue(str_contains($adminPage['body'], 'TD' . strtoupper(substr($unique, 0, 4)) . 'B'), 'O aviso de possível duplicado aponta o outro chamado');

$financePage = detail_request($sessionPath, 'td' . $unique . 'f', 'GET', 'admin/ticket', ['id' => $mainId], [], $financeSession);
assertTrue(str_contains($financePage['body'], 'admin/note'), 'Finance escreve nota interna');
assertTrue(!str_contains($financePage['body'], 'action="/?route=admin/reply"'), 'Finance não responde ao participante');
assertTrue(!str_contains($financePage['body'], 'action="/?route=admin/status"'), 'Finance não altera status');
assertTrue(!str_contains($financePage['body'], 'action="/?route=admin/merge"'), 'Finance não mescla');

$agentPage = detail_request($sessionPath, 'td' . $unique . 'g', 'GET', 'admin/ticket', ['id' => $mainId], [], $agentSession);
assertTrue(!str_contains($agentPage['body'], 'admin/merge/undo'), 'Agent não vê desfazer mesclagem');

$csrf = hidden_value($adminPage['body'], '_csrf');
assertTrue($csrf !== '', 'A página entrega o token');

section('Permissões e transições');

$forbidden = detail_request($sessionPath, 'td' . $unique . 'f', 'POST', 'admin/merge', [], [
    '_csrf' => hidden_value($financePage['body'], '_csrf'),
    'ticket_id' => $mainId,
    'other_protocol' => (string) ($loadedOther['protocol'] ?? ''),
    'principal' => 'current',
], []);
assertTrue(str_contains($forbidden['location'], 'route=admin') && !str_contains($forbidden['location'], 'admin/ticket'), 'Finance é barrado ao mesclar');
assertTrue((int) ($tickets->findById($mainId)['merged_into_ticket_id'] ?? 0) === 0, 'A mesclagem barrada não move o chamado');

$badStatus = detail_request($sessionPath, 'td' . $unique . 'a', 'POST', 'admin/status', [], [
    '_csrf' => $csrf,
    'ticket_id' => $mainId,
    'status' => 'open',
    'comment' => '',
], []);
$afterBad = detail_request($sessionPath, 'td' . $unique . 'a', 'GET', 'admin/ticket', ['id' => $mainId]);
assertTrue(str_contains($badStatus['location'], 'admin/ticket'), 'Status inválido volta ao chamado');
assertTrue(str_contains($afterBad['body'], 'tickets.error.transition'), 'A transição inválida aparece no topo');
assertTrue(TicketStatus::codeOf($tickets->findById($mainId) ?? []) === TicketStatus::OPEN, 'O status inválido não grava');

$goodStatus = detail_request($sessionPath, 'td' . $unique . 'a', 'POST', 'admin/status', [], [
    '_csrf' => $csrf,
    'ticket_id' => $mainId,
    'status' => 'in_review',
    'comment' => 'Conferindo o serial',
], []);
assertTrue(str_contains($goodStatus['location'], 'admin/ticket'), 'Status válido redireciona');
assertTrue(TicketStatus::codeOf($tickets->findById($mainId) ?? []) === 'in_review', 'A máquina aceita a transição válida');

$beforeNote = (int) $pdo->query('SELECT COUNT(*) FROM notification_outbox WHERE ticket_id = ' . (int) $mainId)->fetchColumn();
$note = detail_request($sessionPath, 'td' . $unique . 'a', 'POST', 'admin/note', [], [
    '_csrf' => $csrf,
    'ticket_id' => $mainId,
    'message' => 'Custo interno que nao pode sair',
    'is_internal' => '1',
], []);
$noteRow = $pdo->prepare('SELECT visibility, is_internal FROM ticket_messages WHERE ticket_id = :id AND message = :message');
$noteRow->execute(['id' => $mainId, 'message' => 'Custo interno que nao pode sair']);
$storedNote = $noteRow->fetch();
$afterNote = (int) $pdo->query('SELECT COUNT(*) FROM notification_outbox WHERE ticket_id = ' . (int) $mainId)->fetchColumn();
assertTrue(str_contains($note['location'], 'admin/ticket'), 'A nota volta ao chamado');
assertTrue(is_array($storedNote) && ($storedNote['visibility'] ?? '') === 'internal' && (int) ($storedNote['is_internal'] ?? 0) === 1, 'A nota fica interna');
assertTrue($afterNote === $beforeNote, 'A nota interna não gera e-mail');

$reply = detail_request($sessionPath, 'td' . $unique . 'a', 'POST', 'admin/reply', [], [
    '_csrf' => $csrf,
    'ticket_id' => $mainId,
    'message' => 'Resposta publica mesmo com flag interna',
    'is_internal' => '1',
    'visibility' => 'internal',
], []);
$replyRow = $pdo->prepare('SELECT visibility, is_internal FROM ticket_messages WHERE ticket_id = :id AND message = :message');
$replyRow->execute(['id' => $mainId, 'message' => 'Resposta publica mesmo com flag interna']);
$storedReply = $replyRow->fetch();
$mailed = $pdo->prepare(
    "SELECT COUNT(*) FROM notification_outbox
     WHERE ticket_id = :id AND template_key = 'ticket_message' AND recipient_email = :email"
);
$mailed->execute(['id' => $mainId, 'email' => 'detail.A.' . $unique . '@example.test']);
assertTrue(str_contains($reply['location'], 'admin/ticket'), 'A resposta volta ao chamado');
assertTrue(is_array($storedReply) && ($storedReply['visibility'] ?? '') === 'all' && (int) ($storedReply['is_internal'] ?? 0) === 0, 'A flag interna na resposta é ignorada');
assertTrue((int) $mailed->fetchColumn() >= 1, 'A resposta pública entra na fila de quem a lista previa');

section('Mesclar e desfazer');

$agentUndo = detail_request($sessionPath, 'td' . $unique . 'g', 'POST', 'admin/merge/undo', [], [
    '_csrf' => hidden_value($agentPage['body'], '_csrf'),
    'ticket_id' => $otherId,
    'source_ticket_id' => $otherId,
], []);
assertTrue(str_contains($agentUndo['location'], 'route=admin') && !str_contains($agentUndo['location'], 'admin/ticket'), 'Agent não desfaz mesclagem');

$messageId = (int) $pdo->query(
    'SELECT id FROM ticket_messages WHERE ticket_id = ' . (int) $otherId . ' ORDER BY id DESC LIMIT 1'
)->fetchColumn();
if ($messageId === 0) {
    $messageId = $tickets->addMessage($otherId, 'CLIENT', 'Pessoa B', 'Mensagem do chamado de origem.');
}
$participantId = (new ParticipantsService($pdo))->addEmail($otherId, 'origem.' . $unique . '@example.test', 'Origem', 'active', 'end_customer', 20);
$merge = detail_request($sessionPath, 'td' . $unique . 'a', 'POST', 'admin/merge', [], [
    '_csrf' => $csrf,
    'ticket_id' => $mainId,
    'other_protocol' => (string) ($loadedOther['protocol'] ?? ''),
    'principal' => 'current',
], []);
assertTrue(str_contains($merge['location'], 'id=' . $mainId), 'Admin mescla o chamado de origem no principal');
$moved = $pdo->prepare('SELECT ticket_id, origin_ticket_id FROM ticket_messages WHERE id = :id');
$moved->execute(['id' => $messageId]);
$movedRow = $moved->fetch();
$movedParticipant = $pdo->prepare('SELECT ticket_id, origin_ticket_id FROM ticket_participants WHERE id = :id');
$movedParticipant->execute(['id' => $participantId]);
$participantRow = $movedParticipant->fetch();
$source = $tickets->findById($otherId);
assertTrue(is_array($movedRow) && (int) $movedRow['ticket_id'] === $mainId && (int) $movedRow['origin_ticket_id'] === $otherId, 'A mensagem muda de chamado e guarda a origem');
assertTrue(is_array($participantRow) && (int) $participantRow['ticket_id'] === $mainId && (int) $participantRow['origin_ticket_id'] === $otherId, 'O participante muda de chamado e guarda a origem');
assertTrue(is_array($source) && TicketStatus::codeOf($source) === TicketStatus::CLOSED && ($source['close_reason'] ?? '') === TicketStatus::MERGED, 'A origem fica encerrada como mesclada');
assertTrue((int) ($source['merged_into_ticket_id'] ?? 0) === $mainId, 'A origem aponta o chamado principal');
assertTrue($tickets->findById($otherId) !== null, 'A origem continua consultável');
$audit = $pdo->prepare("SELECT COUNT(*) FROM audit_log WHERE action = 'ticket.merged' AND entity_id = :id");
$audit->execute(['id' => (string) $otherId]);
assertTrue((int) $audit->fetchColumn() >= 1, 'A mesclagem entra no audit_log');
$mailCount = $pdo->prepare(
    "SELECT COUNT(*) FROM notification_outbox
     WHERE template_key = 'ticket_merged' AND recipient_email = :email"
);
$mailCount->execute(['email' => 'detail.B.' . $unique . '@example.test']);
assertTrue((int) $mailCount->fetchColumn() >= 1, 'O participante da origem recebe o protocolo principal');

$undo = (new TicketMerge($pdo))->undo($otherId, [
    'id' => $admin,
    'name' => 'Admin ' . $unique,
    'email' => 'detail.admin.' . $unique . '@example.test',
    'ip' => '127.0.0.1',
]);
assertTrue(!empty($undo['ok']), 'Admin desfaz a mesclagem');
$restored = $pdo->prepare('SELECT ticket_id, origin_ticket_id FROM ticket_messages WHERE id = :id');
$restored->execute(['id' => $messageId]);
$restoredRow = $restored->fetch();
$sourceAgain = $tickets->findById($otherId);
assertTrue(is_array($restoredRow) && (int) $restoredRow['ticket_id'] === $otherId && $restoredRow['origin_ticket_id'] === null, 'A mensagem volta e a origem some ao chegar em casa');
assertTrue(is_array($sourceAgain) && (int) ($sourceAgain['merged_into_ticket_id'] ?? 0) === 0, 'O vínculo de mesclagem é limpo');
assertTrue(TicketStatus::codeOf($sourceAgain ?? []) === TicketStatus::OPEN, 'O status anterior volta');
$second = (new TicketMerge($pdo))->undo($otherId, ['id' => $admin, 'name' => 'Admin']);
assertTrue(empty($second['ok']), 'Desfazer de novo é recusado');

$detail = (string) file_get_contents($root . '/app/Modules/Tickets/Views/ticket_detail.php');
assertTrue(str_contains($detail, 'admin/reply') && str_contains($detail, 'admin/note'), 'Os dois envios continuam no arquivo da tela');

echo "\n" . $passed . " passed, " . $failed . " failed\n";
if ($failed > 0) {
    exit(1);
}
