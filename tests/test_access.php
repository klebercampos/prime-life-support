<?php

declare(strict_types=1);

/**
 * Acesso sem conta: verificação, link mágico, sessão, purga e convite antigo.
 *
 * Usage: php tests/test_access.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Core\Kernel;
use App\Core\RateLimiter;
use App\Helpers\Visibility;
use App\Models\AccessToken;
use App\Modules\Access\Services\AccessConfig;
use App\Modules\Access\Services\AccessLimits;
use App\Modules\Access\Services\MagicLinkService;
use App\Modules\Access\Services\ParticipantAccess;
use App\Modules\Access\Services\ParticipantSession;
use App\Modules\Access\Services\StaffOpening;
use App\Modules\Access\Services\TokenExchange;
use App\Modules\Access\Services\UnverifiedPurge;
use App\Modules\Access\Services\VerificationService;
use App\Modules\Attachments\Services\FileStorage;
use App\Modules\Notifications\Services\NotificationRecipients;
use App\Modules\Notifications\Services\TicketNotifier;
use App\Modules\Participants\Services\ParticipantsService;
use App\Modules\Tickets\Repositories\Ticket;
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

function token_from_url(string $url): string
{
    $query = parse_url($url, PHP_URL_QUERY);
    if (!is_string($query)) {
        return '';
    }
    parse_str($query, $params);

    return (string) ($params['token'] ?? '');
}

/**
 * @param array<string, list<array<string, mixed>>> $bag
 * @return array<string, mixed>|null
 */
function take_for(array &$bag, string $event, string $email, int $from): ?array
{
    $found = null;
    $rows = $bag[$event] ?? [];
    $count = count($rows);
    for ($i = $from; $i < $count; $i++) {
        if (strtolower((string) ($rows[$i]['email'] ?? '')) === $email) {
            $found = $rows[$i];
        }
    }

    return $found;
}

echo "Prime Life Support — acesso sem conta\n";
echo str_repeat('-', 52) . "\n";

$pdo = db();
$unique = bin2hex(random_bytes(4));
$kernel = Kernel::boot($root);
$bag = ['verify' => [], 'magic' => [], 'invite' => []];
$kernel->events->listen('ticket.verification_requested', static function (array $payload) use (&$bag): void {
    $bag['verify'][] = $payload;
});
$kernel->events->listen('access.link_requested', static function (array $payload) use (&$bag): void {
    $bag['magic'][] = $payload;
});
$kernel->events->listen('participant.invited', static function (array $payload) use (&$bag): void {
    $bag['invite'][] = $payload;
});

$tickets = new Ticket($pdo);
$participants = new ParticipantsService($pdo);
$verification = new VerificationService($pdo);
$magic = new MagicLinkService($pdo);
$exchange = new TokenExchange($pdo);
$access = new ParticipantAccess($pdo);
$config = new AccessConfig();

section('Schema');

foreach ([
    ['ticket_participants', 'email'],
    ['ticket_participants', 'name'],
    ['ticket_participants', 'status'],
    ['ticket_participants', 'verified_at'],
    ['tickets', 'verified_at'],
    ['tickets', 'urgency'],
    ['tickets', 'category'],
    ['tickets', 'possible_duplicate_of'],
    ['tickets', 'merged_into_ticket_id'],
    ['access_tokens', 'ip'],
] as [$table, $column]) {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->execute([$table, $column]);
    assertTrue((int) $stmt->fetchColumn() === 1, "Coluna {$table}.{$column}");
}
foreach (['email_verifications', 'participant_sessions', 'rate_limits'] as $table) {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $stmt->execute([$table]);
    assertTrue((int) $stmt->fetchColumn() === 1, "Tabela {$table}");
}

$insertCustomer = $pdo->prepare(
    'INSERT INTO customers (company_name, contact_person, email, phone, address, city, state, zip_code)
     VALUES (:company, :contact, :email, :phone, :address, :city, :state, :zip)'
);
$insertProduct = $pdo->prepare(
    'INSERT INTO products (customer_id, product_name, brand, model, serial_number, purchase_origin)
     VALUES (:customer, :product, :brand, :model, :serial, :origin)'
);

$makeTicket = static function (string $email, string $status) use ($pdo, $insertCustomer, $insertProduct, $tickets, $unique): array {
    static $n = 0;
    $n++;
    $insertCustomer->execute([
        'company' => 'Access Co ' . $unique,
        'contact' => 'Access Contact',
        'email' => $email,
        'phone' => '11900000000',
        'address' => 'Rua Teste',
        'city' => 'Cidade',
        'state' => 'SP',
        'zip' => '00000',
    ]);
    $customerId = (int) $pdo->lastInsertId();
    $insertProduct->execute([
        'customer' => $customerId,
        'product' => 'Kit Access',
        'brand' => 'Prime',
        'model' => 'A1',
        'serial' => 'ACC-' . $unique . '-' . $n,
        'origin' => 'direct',
    ]);
    $productId = (int) $pdo->lastInsertId();
    $protocol = 'ACC-' . strtoupper($unique) . '-' . $n;
    $id = $tickets->create([
        'protocol' => $protocol,
        'customer_id' => $customerId,
        'product_id' => $productId,
        'issue_description' => 'Falha de teste ' . $protocol,
        'status' => $status,
        'opened_by_channel' => 'end_customer',
    ]);

    return ['id' => $id, 'protocol' => $protocol, 'email' => $email];
};

section('Verificação');

$emailOk = "access.ok.{$unique}@example.test";
$ticketOk = $makeTicket($emailOk, TicketStatus::UNVERIFIED);
$beforeNew = $tickets->countNew();
$hidden = $tickets->listFiltered(null, $ticketOk['protocol']);
assertTrue($hidden === [], 'Chamado unverified fica fora da lista da equipe');
assertTrue($tickets->countNew() === $beforeNew, 'Chamado unverified não entra no indicador de novos');

$from = count($bag['verify']);
$verification->begin($ticketOk['id'], $emailOk, 'Access Contact', [], 'pt-BR');
$payloadOk = take_for($bag, 'verify', $emailOk, $from);
$codeOk = (string) ($payloadOk['code'] ?? '');
$tokenOk = token_from_url((string) ($payloadOk['access_url'] ?? ''));
assertTrue(preg_match('/^\d{6}$/', $codeOk) === 1, 'Confirmação gera código de 6 dígitos');
assertTrue(strlen($tokenOk) >= 43, 'Token de confirmação tem pelo menos 256 bits');
assertTrue(!$access->canOpen($ticketOk['id'], $emailOk), 'Participante pending não abre o chamado');

$wrong = $codeOk === '000000' ? '111111' : '000000';
$failedShape = $verification->confirmCode($emailOk, $wrong);
for ($i = 0; $i < 3; $i++) {
    $verification->confirmCode($emailOk, $wrong);
}
$opened = $verification->confirmCode($emailOk, $codeOk);
assertTrue(!empty($opened['ok']) && ($opened['protocol'] ?? '') === $ticketOk['protocol'], 'Código certo abre o chamado depois de 4 erros');
$fresh = $tickets->findById($ticketOk['id']);
assertTrue(is_array($fresh) && TicketStatus::codeOf($fresh) === TicketStatus::OPEN, 'Confirmação muda o status para open');
assertTrue(is_array($fresh) && !empty($fresh['verified_at']), 'Confirmação preenche verified_at');
assertTrue($access->canOpen($ticketOk['id'], $emailOk), 'Participante confirmado acessa o chamado');

$emailBurn = "access.burn.{$unique}@example.test";
$ticketBurn = $makeTicket($emailBurn, TicketStatus::UNVERIFIED);
$from = count($bag['verify']);
$verification->begin($ticketBurn['id'], $emailBurn, 'Access Contact', [], 'pt-BR');
$payloadBurn = take_for($bag, 'verify', $emailBurn, $from);
$codeBurn = (string) ($payloadBurn['code'] ?? '');
$wrongBurn = $codeBurn === '000000' ? '111111' : '000000';
$lastWrong = $failedShape;
for ($i = 0; $i < 5; $i++) {
    $lastWrong = $verification->confirmCode($emailBurn, $wrongBurn);
}
$afterFive = $verification->confirmCode($emailBurn, $codeBurn);
assertTrue($afterFive === $lastWrong && empty($afterFive['ok']), 'Código certo depois de 5 erros falha com a mesma resposta');
$burned = $tickets->findById($ticketBurn['id']);
assertTrue(is_array($burned) && TicketStatus::codeOf($burned) === TicketStatus::UNVERIFIED, 'Cinco erros não confirmam o chamado');

$emailOnce = "access.once.{$unique}@example.test";
$ticketOnce = $makeTicket($emailOnce, TicketStatus::UNVERIFIED);
$from = count($bag['verify']);
$verification->begin($ticketOnce['id'], $emailOnce, 'Access Contact', [], 'pt-BR');
$payloadOnce = take_for($bag, 'verify', $emailOnce, $from);
$plainOnce = token_from_url((string) ($payloadOnce['access_url'] ?? ''));
$firstUse = $verification->confirmToken($plainOnce);
$secondUse = $verification->confirmToken($plainOnce);
assertTrue(!empty($firstUse['ok']), 'Link de confirmação vale na primeira vez');
assertTrue($secondUse === $failedShape, 'Link de confirmação usado duas vezes devolve a mesma falha genérica');

$emailExpired = "access.expired.{$unique}@example.test";
$ticketExpired = $makeTicket($emailExpired, TicketStatus::UNVERIFIED);
$from = count($bag['verify']);
$verification->begin($ticketExpired['id'], $emailExpired, 'Access Contact', [], 'pt-BR');
$payloadExpired = take_for($bag, 'verify', $emailExpired, $from);
$plainExpired = token_from_url((string) ($payloadExpired['access_url'] ?? ''));
$pdo->prepare(
    'UPDATE email_verifications SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE)
     WHERE token_hash = :hash'
)->execute(['hash' => hash('sha256', $plainExpired)]);
$expiredConfirm = $verification->confirmToken($plainExpired);
$unknownConfirm = $verification->confirmToken('token-inexistente');
assertTrue($expiredConfirm === $unknownConfirm && $expiredConfirm === $failedShape, 'Link expirado e link desconhecido devolvem a mesma falha');

section('Link mágico');

$activeEmail = "access.magic.{$unique}@example.test";
$activeTicket = $makeTicket($activeEmail, TicketStatus::OPEN);
$participants->addEmail($activeTicket['id'], $activeEmail, 'Magic', 'active', 'requester', 10);
$otherEmail = "access.other.{$unique}@example.test";
$otherTicket = $makeTicket($otherEmail, TicketStatus::OPEN);
$participants->addEmail($otherTicket['id'], $otherEmail, 'Other', 'active', 'requester', 10);

$ip = '203.0.113.' . (hexdec(substr($unique, 0, 2)) % 200 + 1);
$limiter = new RateLimiter($pdo);
$limiter->clear(AccessLimits::emailKey('magic', $activeEmail));
$limiter->clear(AccessLimits::ipKey('magic', $ip));

$from = count($bag['magic']);
$known = $magic->request($activeEmail, $activeTicket['protocol'], $ip);
$unknownEmail = "access.missing.{$unique}@example.test";
$unknown = $magic->request($unknownEmail, 'PLS-NONE', '198.51.100.8');
$knownPayload = take_for($bag, 'magic', $activeEmail, $from);
$unknownPayload = take_for($bag, 'magic', $unknownEmail, $from);
$plainMagic = token_from_url((string) ($knownPayload['access_url'] ?? ''));
assertTrue($known === $unknown && $known === ['message_key' => 'access.magic.sent'], 'Pedido de link tem a mesma resposta para e-mail conhecido e desconhecido');
assertTrue($plainMagic !== '' && empty($unknownPayload['access_url']), 'E-mail desconhecido não gera link');
$hashStmt = $pdo->prepare(
    "SELECT token_hash FROM access_tokens WHERE purpose = 'login' AND email = :email ORDER BY id DESC LIMIT 1"
);
$hashStmt->execute(['email' => $activeEmail]);
$storedHash = (string) $hashStmt->fetchColumn();
assertTrue($storedHash === hash('sha256', $plainMagic) && !str_contains($storedHash, $plainMagic), 'Banco guarda só o hash do link');

$entered = $exchange->redeem($plainMagic);
$enteredAgain = $exchange->redeem($plainMagic);
$enteredUnknown = $exchange->redeem('link-inexistente');
assertTrue(!empty($entered['ok']), 'Link mágico abre a sessão na primeira vez');
assertTrue($enteredAgain === $enteredUnknown && ($enteredAgain['message_key'] ?? '') === 'access.error.link_invalid', 'Link mágico reutilizado e link inválido devolvem a mesma mensagem');

$from = count($bag['magic']);
$magic->request($activeEmail, null, $ip);
$expiredPayload = take_for($bag, 'magic', $activeEmail, $from);
$plainShort = token_from_url((string) ($expiredPayload['access_url'] ?? ''));
$pdo->prepare(
    "UPDATE access_tokens SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE)
     WHERE purpose = 'login' AND token_hash = :hash"
)->execute(['hash' => hash('sha256', $plainShort)]);
$expiredLink = $exchange->redeem($plainShort);
assertTrue($expiredLink === $enteredUnknown, 'Link mágico expirado devolve a mesma mensagem genérica');

$capEmail = "access.cap.{$unique}@example.test";
$capTicket = $makeTicket($capEmail, TicketStatus::OPEN);
$participants->addEmail($capTicket['id'], $capEmail, 'Cap', 'active', 'requester', 10);
$capIp = '203.0.113.250';
$limiter->clear(AccessLimits::emailKey('magic', $capEmail));
$limiter->clear(AccessLimits::ipKey('magic', $capIp));
$cap = $config->magicMaxPerHour();
for ($i = 0; $i < $cap; $i++) {
    $magic->request($capEmail, null, $capIp);
}
$countStmt = $pdo->prepare("SELECT COUNT(*) FROM access_tokens WHERE purpose = 'login' AND email = :email");
$countStmt->execute(['email' => $capEmail]);
$atCap = (int) $countStmt->fetchColumn();
$limited = $magic->request($capEmail, null, $capIp);
$countStmt->execute(['email' => $capEmail]);
assertTrue($limited === $unknown, 'Pedido acima do limite devolve a mesma resposta');
assertTrue($atCap === $cap && (int) $countStmt->fetchColumn() === $atCap, 'Pedido acima do limite não grava outro token');

section('Sessão e permissão');

$pendingEmail = "access.pending.{$unique}@example.test";
$pendingTicket = $makeTicket($pendingEmail, TicketStatus::OPEN);
$participants->addEmail($pendingTicket['id'], $pendingEmail, 'Pending', 'pending', 'observer', 10);
assertTrue($access->present($pendingTicket['id'], $pendingEmail) === null, 'Participante pending não vê o chamado');

$_SESSION['auth_user'] = [
    'id' => 990001,
    'name' => 'Staff Fixture',
    'email' => "staff.access.{$unique}@example.test",
    'role' => 'admin',
];
$session = new ParticipantSession($pdo);
$session->start($activeEmail);
assertTrue($session->email() === $activeEmail, 'Sessão do participante resolve o e-mail');
assertTrue(($_SESSION['auth_user']['role'] ?? '') === 'admin', 'Sessão do participante não substitui a sessão da equipe');
assertTrue($access->present($otherTicket['id'], $activeEmail) === null, 'Sessão de um e-mail não abre chamado de outro');
assertTrue($access->present($activeTicket['id'], $activeEmail) !== null, 'Sessão abre o chamado do próprio e-mail');
$session->revokeEmail($activeEmail);
assertTrue($session->email() === null, 'Remover o participante encerra a sessão');
assertTrue(($_SESSION['auth_user']['role'] ?? '') === 'admin', 'Encerrar a sessão do participante mantém a sessão da equipe');

$secret = 'INTERNALNOTE' . strtoupper($unique);
$visible = 'VISIBLE' . strtoupper($unique);
$tickets->addMessage($activeTicket['id'], 'AGENT', 'Equipe', $secret, true, Visibility::INTERNAL);
$tickets->addMessage($activeTicket['id'], 'CLIENT', 'Cliente', $visible, false, Visibility::EVERYONE);
$shown = json_encode($access->present($activeTicket['id'], $activeEmail), JSON_UNESCAPED_UNICODE);
assertTrue(is_string($shown) && str_contains($shown, $visible) && !str_contains($shown, $secret), 'Tela do participante omite a nota interna');

$recipients = (new NotificationRecipients($pdo))->forVisibility(
    $tickets->findById($activeTicket['id']) ?? [],
    Visibility::INTERNAL
);
$recipientEmails = array_map(static fn (array $row): string => (string) $row['email'], $recipients);
assertTrue(!in_array($activeEmail, $recipientEmails, true), 'Nota interna não endereça o participante');
(new TicketNotifier($pdo, app_config()))->onNewMessage(
    $tickets->findById($activeTicket['id']) ?? [],
    $secret,
    Visibility::INTERNAL,
    'pt-BR'
);
$mail = $pdo->prepare(
    'SELECT COUNT(*) FROM notification_outbox
     WHERE ticket_id = :ticket AND recipient_email = :email
       AND (body_html LIKE :q_html OR body_text LIKE :q_text)'
);
$mail->execute([
    'ticket' => $activeTicket['id'],
    'email' => $activeEmail,
    'q_html' => '%' . $secret . '%',
    'q_text' => '%' . $secret . '%',
]);
assertTrue((int) $mail->fetchColumn() === 0, 'Nota interna não vai por e-mail ao participante');

section('Purga e compatibilidade');

$purgeEmail = "access.purge.{$unique}@example.test";
$purgeTicket = $makeTicket($purgeEmail, TicketStatus::UNVERIFIED);
$participants->addEmail($purgeTicket['id'], $purgeEmail, 'Purge', 'pending', 'requester', 10);
$pdo->prepare('UPDATE tickets SET created_at = DATE_SUB(NOW(), INTERVAL 49 HOUR) WHERE id = :id')
    ->execute(['id' => $purgeTicket['id']]);
$storage = new FileStorage($root);
$file = $storage->ticketDir($purgeTicket['id']) . DIRECTORY_SEPARATOR . 'purge-test.pdf';
file_put_contents($file, 'purge');
$key = 'ticket_' . $purgeTicket['id'] . '/purge-test.pdf';
$tickets->addAttachment($purgeTicket['id'], 'purge-test.pdf', '', 'application/pdf', $key);
$purge = (new UnverifiedPurge($pdo, $root))->run();
$gone = $pdo->prepare('SELECT COUNT(*) FROM tickets WHERE id = :id');
$gone->execute(['id' => $purgeTicket['id']]);
assertTrue((int) $gone->fetchColumn() === 0 && $purge['tickets'] >= 1, 'Purga remove chamado unverified com mais de 48 h');
assertTrue(!is_file($file), 'Purga remove o anexo do chamado');
$logPath = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'purge_unverified.log';
$logLines = preg_split('/\R/', trim((string) file_get_contents($logPath))) ?: [];
$lastLine = (string) end($logLines);
assertTrue(
    $lastLine !== ''
    && !str_contains(strtolower($lastLine), $purgeEmail)
    && !str_contains($lastLine, $purgeTicket['protocol']),
    'Log da purga não leva e-mail nem protocolo'
);

$legacyEmail = "access.legacy.{$unique}@example.test";
$legacyTicket = $makeTicket($legacyEmail, TicketStatus::OPEN);
$created = (new AccessToken($pdo))->create(AccessToken::PURPOSE_INVITE, $legacyTicket['id'], null, $legacyEmail, null, 3600, 'end_customer');
$rowStmt = $pdo->prepare('SELECT token_hash, expires_at, used_at FROM access_tokens WHERE id = :id');
$rowStmt->execute(['id' => $created['id']]);
$beforeInvite = $rowStmt->fetch(PDO::FETCH_ASSOC);
$firstInvite = $exchange->redeem((string) $created['plain']);
$secondInvite = $exchange->redeem((string) $created['plain']);
$rowStmt->execute(['id' => $created['id']]);
$afterInvite = $rowStmt->fetch(PDO::FETCH_ASSOC);
assertTrue(!empty($firstInvite['ok']) && !empty($secondInvite['ok']), 'Convite antigo abre na primeira e na segunda visita');
assertTrue(
    is_array($beforeInvite) && is_array($afterInvite)
    && $beforeInvite['token_hash'] === $afterInvite['token_hash']
    && $beforeInvite['expires_at'] === $afterInvite['expires_at'],
    'Convite antigo mantém hash e expiração'
);
assertTrue($access->canOpen($legacyTicket['id'], $legacyEmail), 'Convite antigo ativa o participante');

$staffEmail = "access.staffopen.{$unique}@example.test";
$staffTicket = $makeTicket($staffEmail, TicketStatus::OPEN);
$staffRow = $tickets->findById($staffTicket['id']) ?? [];
(new StaffOpening($pdo))->complete($staffRow, $staffEmail, 'Cliente', [], 'pt-BR');
$staffFresh = $tickets->findById($staffTicket['id']);
$staffParticipant = $participants->findByTicketEmail($staffTicket['id'], $staffEmail);
assertTrue(
    is_array($staffFresh)
    && TicketStatus::codeOf($staffFresh) === TicketStatus::OPEN
    && !empty($staffFresh['verified_at']),
    'Abertura da equipe pula a verificação'
);
assertTrue(is_array($staffParticipant) && (string) $staffParticipant['status'] === 'pending', 'Convite da equipe fica pending até o clique');
assertTrue($access->present($staffTicket['id'], $staffEmail) === null, 'Participante convidado pela equipe ainda não acessa');

$days = $config->reopenDays();
assertTrue($days >= 1, 'Settings expõem os dias para reabrir');
assertTrue($config->canReopen(date('Y-m-d H:i:s', time() - 3600)), 'Chamado fechado dentro do prazo pode reabrir');
assertTrue(!$config->canReopen(date('Y-m-d H:i:s', time() - (($days + 2) * 86400))), 'Chamado fechado além do prazo não reabre');

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
if ($failed > 0) {
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nACCESS: FALHOU\n";
    exit(1);
}
echo "\nACCESS: OK\n";
exit(0);
