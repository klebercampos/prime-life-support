<?php

declare(strict_types=1);

/**
 * Prompt 12 — Notifications: events, visibility, homologation, skipped, no secrets.
 *
 * Usage: php tests/test_notifications_prompt12.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Core\Settings;
use App\Helpers\Visibility;
use App\Modules\Notifications\Listeners\DomainListener;
use App\Modules\Notifications\Services\EventLabels;
use App\Modules\Notifications\Services\NotificationRecipients;
use App\Modules\Notifications\Services\NotificationService;
use App\Models\NotificationOutbox;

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

echo "Prime Life Science — Notifications Prompt 12\n";
echo str_repeat('-', 52) . "\n";

$pdo = db();
Settings::setConnection($pdo);
$config = app_config();
$suffix = bin2hex(random_bytes(3));

$svcConfig = $config;
$svcConfig['mail'] = [
    'driver' => 'log',
    'force_local_log' => true,
    'host' => '',
    'from_address' => 'support@primelifescience.com',
    'from_name' => 'Test',
];
$svcConfig['notifications'] = [
    'enabled' => true,
    'max_attempts' => 3,
    'batch_size' => 25,
    'process_after_enqueue' => true,
    'homologation_mode' => false,
    'homologation_recipients' => '',
    'access_rate_max' => 50,
    'access_rate_window' => 3600,
    'lock_config' => true,
];

section('Event labels traduzidos');

$pt = EventLabels::label('ticket_message', 'pt-BR');
$en = EventLabels::label('ticket_message', 'en-US');
assertTrue($pt === 'Nova mensagem no chamado', 'label pt ticket_message');
assertTrue($en === 'New message on ticket', 'label en ticket_message');
assertTrue(EventLabels::label('rma.issued', 'pt-BR') === 'RMA emitido', 'label rma.issued');

section('Visibilidade: internal não notifica externos');

$listener = new DomainListener();
$internal = $listener->onMessageCreated([
    'ticket' => ['id' => 0, 'protocol' => 'PLS-X', 'email' => "cust.{$suffix}@example.com"],
    'message' => 'nota interna',
    'visibility' => Visibility::INTERNAL,
    'locale' => 'pt-BR',
]);
assertTrue(!empty($internal['skipped_internal']), 'nota internal skipped');

section('Homologação: nenhum e-mail fora da lista');

$qa1 = "qa1.p12.{$suffix}@example.test";
$qa2 = "qa2.p12.{$suffix}@example.test";
$customer = "cliente.p12.{$suffix}@example.com";
$homoConfig = $svcConfig;
$homoConfig['notifications']['lock_config'] = true;
$homoConfig['notifications']['homologation_mode'] = true;
$homoConfig['notifications']['homologation_recipients'] = "{$qa1}, {$qa2}";
$homo = new NotificationService($pdo, $homoConfig);

$enq = $homo->enqueue([
    'event_type' => 'message',
    'template_key' => 'ticket_message',
    'recipient_email' => $customer,
    'subject' => 'Nova mensagem',
    'body_html' => '<p>Olá</p>',
    'dedupe_key' => 'p12-homo-' . $suffix,
]);
assertTrue(!empty($enq['ok']), 'homolog enqueue ok');
$outbox = new NotificationOutbox($pdo);
$row = $outbox->findById((int) $enq['id']);
assertTrue(($row['original_recipient_email'] ?? '') === $customer, 'original gravado');
assertTrue(($row['recipient_email'] ?? '') === $qa1, 'efetivo = primeiro da lista');
assertTrue(($row['recipient_email'] ?? '') !== $customer, 'cliente fora do To');

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM notification_outbox WHERE original_recipient_email = ? AND event_type = 'message' AND subject LIKE '[TESTE]%'"
);
$stmt->execute([$customer]);
assertTrue((int) $stmt->fetchColumn() === 1, 'sem duplicar 3x');

section('Access mail: prioridade + sem token no histórico');

$accessUrl = 'https://example.test/?route=access/verify&token=SECRETTOKEN123456';
$access = new NotificationService($pdo, $svcConfig);
$acc = $access->enqueue([
    'event_type' => 'email_verification',
    'template_key' => 'access_verify',
    'recipient_email' => "verify.{$suffix}@example.com",
    'subject' => 'Confirme',
    'body_html' => '<p>Código: 123456</p><p><a href="' . $accessUrl . '">Abrir</a></p>',
    'body_text' => 'Código: 123456 ' . $accessUrl,
    'priority' => true,
    'dedupe_key' => 'p12-access-' . $suffix,
]);
assertTrue(!empty($acc['ok']), 'access enqueue ok');
$accRow = $outbox->findById((int) $acc['id']);
assertTrue(($accRow['status'] ?? '') === 'sent', 'access enviado imediatamente');
assertTrue(!str_contains((string) ($accRow['body_html'] ?? ''), 'SECRETTOKEN'), 'token ausente no histórico');
assertTrue(!str_contains((string) ($accRow['body_html'] ?? ''), '123456'), 'código ausente no histórico');
assertTrue(
    str_contains((string) ($accRow['body_html'] ?? ''), 'link de acesso')
    || str_contains((string) ($accRow['body_html'] ?? ''), '[código]')
    || str_contains((string) ($accRow['body_html'] ?? ''), '[redacted]'),
    'placeholder de acesso no histórico'
);

section('redact_secrets');

$red = redact_secrets('url=?token=abc123 code: 654321');
assertTrue(!str_contains($red, 'abc123'), 'token redacted');
assertTrue(!str_contains($red, '654321') || str_contains($red, '[redacted]'), 'código redacted');

section('DomainListener RMA e access listeners existem');

$ref = new ReflectionClass(DomainListener::class);
foreach ([
    'onVerificationRequested',
    'onTicketCreated',
    'onTicketVerified',
    'onStatusChanged',
    'onAssigned',
    'onMerged',
    'onMessageCreated',
    'onParticipantInvited',
    'onParticipantVerified',
    'onAccessLinkRequested',
    'onRmaIssued',
    'onRmaStatusChanged',
] as $method) {
    assertTrue($ref->hasMethod($method), "listener {$method}");
}

$mod = require $root . '/app/Modules/Notifications/module.php';
$events = $mod['events'] ?? [];
foreach ([
    'ticket.verification_requested',
    'ticket.created',
    'ticket.verified',
    'ticket.status_changed',
    'ticket.assigned',
    'ticket.merged',
    'message.created',
    'participant.invited',
    'participant.verified',
    'access.link_requested',
    'rma.issued',
    'rma.status_changed',
] as $ev) {
    assertTrue(isset($events[$ev]), "module escuta {$ev}");
}

section('ValueSet skipped');

assertTrue(\App\Core\ValueSet::allows('outbox_status', 'skipped'), 'skipped permitido');

section('MAIL_DRIVER documentado');

$envEx = (string) file_get_contents($root . '/.env.example');
assertTrue(str_contains($envEx, 'MAIL_DRIVER'), '.env.example MAIL_DRIVER');
assertTrue(is_file($root . '/docs/EMAIL.md'), 'docs/EMAIL.md');

echo "\n" . str_repeat('-', 52) . "\n";
echo "Passed: {$passed} | Failed: {$failed}\n";
if ($failed > 0) {
    echo "Failures:\n- " . implode("\n- ", $errors) . "\n";
    exit(1);
}
echo "PROMPT 12 OK\n";
exit(0);
