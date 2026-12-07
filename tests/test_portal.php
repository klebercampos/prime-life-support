<?php

declare(strict_types=1);

/**
 * Portal público: validação, anti-spam, duplicidade sem vazamento e acompanhamento.
 *
 * Usage: php tests/test_portal.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\Visibility;
use App\Models\Ticket;
use App\Models\TicketEvent;
use App\Models\User;
use App\Modules\Access\Services\ParticipantAccess;
use App\Modules\Equipment\Repositories\EquipmentRepository;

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
 * @param array<string, mixed> $get
 * @param array<string, mixed> $post
 * @param array<string, mixed> $session
 * @return array{code: int, body: string, location: string, headers: list<string>}
 */
function portal_request(string $sessionPath, string $sessionId, string $method, string $route, array $get = [], array $post = [], array $session = []): array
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
        return ['code' => 0, 'body' => '', 'location' => '', 'headers' => []];
    }
    fclose($pipes[0]);
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $decoded = json_decode((string) file_get_contents($out), true);
    @unlink($out);
    @unlink($spec);
    if (!is_array($decoded)) {
        return ['code' => 0, 'body' => '', 'location' => '', 'headers' => []];
    }
    $headers = $decoded['headers'] ?? [];

    return [
        'code' => (int) ($decoded['code'] ?? 0),
        'body' => (string) ($decoded['body'] ?? ''),
        'location' => (string) ($decoded['location'] ?? ''),
        'headers' => is_array($headers) ? array_values(array_map('strval', $headers)) : [],
    ];
}

/**
 * @return list<string>
 */
function session_ids(string $sessionPath): array
{
    $ids = [];
    foreach (glob($sessionPath . DIRECTORY_SEPARATOR . 'sess_*') ?: [] as $file) {
        $ids[] = substr(basename($file), 5);
    }

    return $ids;
}

function session_after(array $response, string $current, string $sessionPath, array $before): string
{
    foreach ($response['headers'] as $header) {
        if (preg_match('/pls_session=([^;]+)/', $header, $match) === 1 && $match[1] !== '') {
            return $match[1];
        }
    }
    $created = array_values(array_diff(session_ids($sessionPath), $before));

    return $created[0] ?? $current;
}

function hidden_value(string $html, string $name): string
{
    $pattern = '/name="' . preg_quote($name, '/') . '" value="([^"]*)"/';
    if (preg_match($pattern, $html, $match) !== 1) {
        return '';
    }

    return html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
}

/**
 * @return array<string, string>
 */
function open_payload(string $csrf, string $token, string $email, string $serial, string $issue): array
{
    return [
        '_csrf' => $csrf,
        'portal_token' => $token,
        'privacy_ok' => '1',
        'opened_by_channel' => 'end_customer',
        'company_name' => 'Portal Lab',
        'contact_person' => 'Ana Portal',
        'email' => $email,
        'phone_country' => '+55',
        'phone_national' => '11999998888',
        'category' => 'operation',
        'urgency' => 'normal',
        'product_name' => 'Sensor Portal',
        'brand' => 'Prime',
        'model' => 'P-1',
        'item_number' => 'IT-1',
        'serial_number' => $serial,
        'purchase_origin' => 'Outros',
        'issue_description' => $issue,
    ];
}

function ticket_count(PDO $pdo, string $email): int
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM tickets t INNER JOIN customers c ON c.id = t.customer_id WHERE c.email = :email'
    );
    $stmt->execute(['email' => $email]);

    return (int) $stmt->fetchColumn();
}

echo "Prime Life Support — portal público\n";
echo str_repeat('-', 52) . "\n";

$pdo = db();
$unique = bin2hex(random_bytes(4));
$email = "portal.{$unique}@example.test";
$serial = 'PTL-' . $unique;
$issue = "Relato portal {$unique} com falha no sensor.";
$secret = 'NOTA-INTERNA-' . $unique;
$sessionPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pls-portal-' . $unique;
mkdir($sessionPath, 0700, true);
$session = 'portal' . $unique;

$pdo->prepare('DELETE FROM rate_limits WHERE rate_key LIKE :key')->execute(['key' => 'portal:%']);

section('Formulário');

$create = portal_request($sessionPath, $session, 'GET', 'ticket/create');
assertTrue($create['code'] === 200, 'Abertura responde 200');
assertTrue(str_contains($create['body'], 'Suporte técnico'), 'Eyebrow é suporte técnico');
assertTrue(!str_contains($create['body'], 'Suporte &amp; RMA') && !str_contains($create['body'], 'Account Number'), 'Sem rótulo antigo de RMA ou Account Number');
assertTrue(!str_contains($create['body'], 'name="address"') && !str_contains($create['body'], 'name="fax"') && !str_contains($create['body'], 'name="account_number"'), 'Formulário público não pede endereço, fax nem conta');
assertTrue(str_contains($create['body'], 'portal.step.contact') || str_contains($create['body'], 'Contato'), 'Passo de contato');
assertTrue(str_contains($create['body'], 'name="privacy_ok"') && str_contains($create['body'], 'name="website"'), 'Consentimento e honeypot');
assertTrue(!preg_match('/<form[\s\S]*route=ticket\/track[\s\S]*<\/form>/', $create['body']), 'O formulário de abertura não tem o botão de acompanhar');

$csrf = hidden_value($create['body'], '_csrf');
$token = hidden_value($create['body'], 'portal_token');
assertTrue($csrf !== '' && $token !== '', 'CSRF e token de idempotência');

$repo = new EquipmentRepository($pdo);
$equipmentId = $repo->insert([
    'product_name' => 'Sensor QR ' . $unique,
    'brand' => 'Prime',
    'model' => 'QR-1',
    'item_number' => 'QR-9',
    'serial_number' => 'QR-' . $unique,
    'purchase_origin' => 'Outros',
]);
$codeRow = $pdo->prepare('SELECT public_code FROM equipment WHERE id = :id');
$codeRow->execute(['id' => $equipmentId]);
$publicCode = (string) $codeRow->fetchColumn();
$qr = portal_request($sessionPath, $session . 'qr', 'GET', 'abrir', ['e' => $publicCode]);
assertTrue(
    str_contains($qr['body'], 'Sensor QR ' . $unique)
    && str_contains($qr['body'], 'QR-' . $unique)
    && !str_contains($qr['body'], $issue),
    'QR preenche o equipamento e não mostra histórico'
);

section('Validação e anti-spam');

$past = ['portal_form_at' => time() - 60];
$invalid = portal_request($sessionPath, $session . 'bad', 'GET', 'ticket/create');
$badPost = portal_request(
    $sessionPath,
    $session . 'bad',
    'POST',
    'ticket/store',
    [],
    open_payload(hidden_value($invalid['body'], '_csrf'), hidden_value($invalid['body'], 'portal_token'), $email, $serial, 'curto'),
    $past
);
$badForm = portal_request($sessionPath, $session . 'bad', 'GET', 'ticket/create');
assertTrue(str_contains($badPost['location'], 'ticket/create') && str_contains($badForm['body'], 'pelo menos 10 caracteres'), 'Descrição curta volta com mensagem');

$colleague = portal_request($sessionPath, $session . 'col', 'GET', 'ticket/create');
portal_request(
    $sessionPath,
    $session . 'col',
    'POST',
    'ticket/store',
    [],
    array_merge(
        open_payload(hidden_value($colleague['body'], '_csrf'), hidden_value($colleague['body'], 'portal_token'), 'col.' . $email, $serial . '-C', $issue),
        ['also_notify' => 'nao-e-email']
    ),
    $past
);
$colleagueForm = portal_request($sessionPath, $session . 'col', 'GET', 'ticket/create');
assertTrue(str_contains($colleagueForm['body'], 'colegas'), 'E-mail de colega inválido é recusado');
assertTrue(ticket_count($pdo, 'col.' . $email) === 0, 'Colega inválido não grava chamado');

$honeyGet = portal_request($sessionPath, $session . 'hp', 'GET', 'ticket/create');
$honey = portal_request(
    $sessionPath,
    $session . 'hp',
    'POST',
    'ticket/store',
    [],
    array_merge(
        open_payload(hidden_value($honeyGet['body'], '_csrf'), hidden_value($honeyGet['body'], 'portal_token'), 'hp.' . $email, $serial . '-H', $issue),
        ['website' => 'http://spam.example']
    ),
    $past
);
assertTrue(str_contains($honey['location'], 'access/verify'), 'Honeypot responde como envio');
assertTrue(ticket_count($pdo, 'hp.' . $email) === 0, 'Honeypot não grava chamado');

$fastGet = portal_request($sessionPath, $session . 'fast', 'GET', 'ticket/create');
portal_request(
    $sessionPath,
    $session . 'fast',
    'POST',
    'ticket/store',
    [],
    open_payload(hidden_value($fastGet['body'], '_csrf'), hidden_value($fastGet['body'], 'portal_token'), 'fast.' . $email, $serial . '-F', $issue)
);
$fastForm = portal_request($sessionPath, $session . 'fast', 'GET', 'ticket/create');
assertTrue(str_contains($fastForm['body'], 'preencher'), 'Envio imediato é recusado');
assertTrue(ticket_count($pdo, 'fast.' . $email) === 0, 'Envio imediato não grava chamado');

$replayGet = portal_request($sessionPath, $session . 'rp', 'GET', 'ticket/create');
$replayPayload = open_payload(
    hidden_value($replayGet['body'], '_csrf'),
    hidden_value($replayGet['body'], 'portal_token'),
    'rp.' . $email,
    $serial . '-R',
    $issue
);
$first = portal_request($sessionPath, $session . 'rp', 'POST', 'ticket/store', [], $replayPayload, $past);
$second = portal_request($sessionPath, $session . 'rp', 'POST', 'ticket/store', [], $replayPayload, $past);
assertTrue(str_contains($first['location'], 'access/verify') && str_contains($second['location'], 'access/verify'), 'Reenvio do mesmo token volta à confirmação');
assertTrue(ticket_count($pdo, 'rp.' . $email) === 1, 'O segundo envio não cria outro chamado');

section('Abrir, confirmar e acompanhar');

$stored = portal_request(
    $sessionPath,
    $session,
    'POST',
    'ticket/store',
    [],
    open_payload($csrf, $token, $email, $serial, $issue),
    $past
);
assertTrue(str_contains($stored['location'], 'access/verify') && !str_contains($stored['location'], 'protocol='), 'Abertura pede confirmação sem protocolo na URL');

$row = $pdo->prepare(
    'SELECT t.id, t.protocol, t.status_code, t.category, t.urgency
     FROM tickets t INNER JOIN customers c ON c.id = t.customer_id
     WHERE c.email = :email ORDER BY t.id DESC LIMIT 1'
);
$row->execute(['email' => $email]);
$ticket = $row->fetch(PDO::FETCH_ASSOC);
assertTrue(
    is_array($ticket) && $ticket['status_code'] === 'unverified' && $ticket['category'] === 'operation' && $ticket['urgency'] === 'normal',
    'Chamado nasce não confirmado, com categoria e urgência'
);
$ticketId = is_array($ticket) ? (int) $ticket['id'] : 0;
$protocol = is_array($ticket) ? (string) $ticket['protocol'] : '';

$queue = (new Ticket($pdo))->listFiltered(null, $protocol);
assertTrue($queue === [], 'A fila da equipe não lista o chamado antes da confirmação');
assertTrue((new ParticipantAccess($pdo))->present($ticketId, $email) === null, 'Participante não abre o chamado antes da confirmação');

$dupEarly = portal_request($sessionPath, $session . 'dup', 'GET', 'ticket/create');
$early = portal_request($sessionPath, $session . 'dup', 'POST', 'ticket/duplicate', [], [
    '_csrf' => hidden_value($dupEarly['body'], '_csrf'),
    'serial_number' => $serial,
]);
$earlyJson = json_decode($early['body'], true);
assertTrue(
    is_array($earlyJson) && array_keys($earlyJson) === ['exists'] && $earlyJson['exists'] === false && !str_contains($early['body'], $protocol),
    'Chamado ainda não confirmado não dispara o aviso'
);

$mail = $pdo->prepare(
    'SELECT body_text FROM notification_outbox WHERE recipient_email = :email AND event_type = :event ORDER BY id DESC LIMIT 1'
);
$mail->execute(['email' => $email, 'event' => 'email_verification']);
$bodyText = (string) $mail->fetchColumn();
preg_match('/\b(\d{6})\b/', $bodyText, $codeMatch);
$code = $codeMatch[1] ?? '';
assertTrue($code !== '', 'A confirmação gera um código de 6 dígitos');

$verify = portal_request($sessionPath, $session, 'GET', 'access/verify');
$beforeSessions = session_ids($sessionPath);
$confirmed = portal_request($sessionPath, $session, 'POST', 'access/verify', [], [
    '_csrf' => hidden_value($verify['body'], '_csrf'),
    'email' => $email,
    'code' => $code,
]);
assertTrue(str_contains($confirmed['location'], 'ticket/ready'), 'Código válido abre a tela do protocolo');
unset($code, $bodyText);
$session = session_after($confirmed, $session, $sessionPath, $beforeSessions);

$ready = portal_request($sessionPath, $session, 'GET', 'ticket/ready');
assertTrue(str_contains($ready['body'], $protocol) && str_contains($ready['body'], 'Copiar'), 'Protocolo grande e botão copiar');

$status = $pdo->prepare('SELECT status_code FROM tickets WHERE id = :id');
$status->execute(['id' => $ticketId]);
assertTrue((string) $status->fetchColumn() === 'open', 'Confirmação coloca o chamado na fila');
$queueAfter = (new Ticket($pdo))->listFiltered(null, $protocol);
assertTrue($queueAfter !== [] && (string) ($queueAfter[0]['protocol'] ?? '') === $protocol, 'A equipe passa a ver o chamado');

$dupLate = portal_request($sessionPath, $session . 'dup2', 'GET', 'ticket/create');
$late = portal_request($sessionPath, $session . 'dup2', 'POST', 'ticket/duplicate', [], [
    '_csrf' => hidden_value($dupLate['body'], '_csrf'),
    'serial_number' => $serial,
]);
$lateJson = json_decode($late['body'], true);
assertTrue(
    is_array($lateJson)
    && array_keys($lateJson) === ['exists']
    && $lateJson['exists'] === true
    && !str_contains($late['body'], $protocol)
    && !str_contains($late['body'], $email)
    && !str_contains($late['body'], $issue),
    'Aviso de duplicidade só diz que existe, sem protocolo, e-mail ou relato'
);

(new Ticket($pdo))->addMessage($ticketId, 'AGENT', 'Equipe', $secret, true, Visibility::INTERNAL);
(new TicketEvent($pdo))->record($ticketId, 'note', $secret, 'agent', 'Equipe', Visibility::INTERNAL);

$shown = (new ParticipantAccess($pdo))->present($ticketId, $email);
$blob = json_encode($shown, JSON_UNESCAPED_UNICODE);
assertTrue(is_string($blob) && !str_contains($blob, $secret) && str_contains($blob, $issue), 'A visão do participante omite nota interna e mantém o relato');

$page = portal_request($sessionPath, $session, 'GET', 'access/ticket', ['id' => (string) $ticketId]);
assertTrue(
    substr_count($page['body'], $issue) === 1
    && substr_count($page['body'], 'text-sm font-medium">Descrição do problema') === 1
    && !str_contains($page['body'], $secret)
    && str_contains($page['body'], 'Aberto')
    && str_contains($page['body'], 'Próximo passo'),
    'A página mostra a descrição uma vez, a barra de status e nenhum evento interno'
);

$typed = portal_request($sessionPath, $session . 'typed', 'GET', 'ticket/track', [
    'protocol' => $protocol,
    'email' => $email,
]);
assertTrue(!str_contains($typed['body'], $issue) && str_contains($typed['body'], 'name="email"'), 'Protocolo e e-mail digitados não abrem o chamado');

$lookup = portal_request($sessionPath, $session . 'typed', 'POST', 'ticket/lookup', [], [
    '_csrf' => hidden_value($typed['body'], '_csrf'),
    'email' => 'ausente.' . $email,
    'protocol' => $protocol,
]);
$lookupPage = portal_request($sessionPath, $session . 'typed', 'GET', 'ticket/track');
assertTrue(
    str_contains($lookup['location'], 'ticket/track')
    && !str_contains($lookup['location'], $protocol)
    && str_contains($lookupPage['body'], 'Se o e-mail estiver cadastrado, enviamos um link de acesso.'),
    'O pedido de link responde sempre a mesma frase'
);

$admin = (new User($pdo))->create('Portal Admin', "portal.admin.{$unique}@example.test", 'Portal-Test-' . $unique . '!', 'admin', true);
$dashboard = portal_request($sessionPath, $session . 'staff', 'GET', 'admin', ['q' => $protocol], [], [
    'auth_user' => [
        'id' => $admin,
        'name' => 'Portal Admin',
        'email' => "portal.admin.{$unique}@example.test",
        'role' => 'admin',
        'must_change_password' => false,
    ],
    'auth_last_activity' => time(),
]);
assertTrue(str_contains($dashboard['body'], $protocol), 'O painel mostra o chamado depois da confirmação');

$pdo->prepare('DELETE FROM equipment WHERE id = :id')->execute(['id' => $equipmentId]);

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed > 0 ? 1 : 0);
