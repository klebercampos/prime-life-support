<?php

declare(strict_types=1);

/**
 * Notificações — ETAPA 2: SMTP transport, fila, histórico, dedupe, retry.
 *
 * Usage: php tests/test_notifications_etapa2.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\Mailer;
use App\Helpers\NotificationService;
use App\Helpers\SmtpTransport;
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

echo "Prime Life Science — Notifications ETAPA 2\n";
echo str_repeat('-', 52) . "\n";

$config = app_config();
$pdo = db();

section('Arquivos');

foreach ([
    'migrations/migrate_notifications_etapa2.php',
    'src/Helpers/SmtpTransport.php',
    'src/Helpers/NotificationService.php',
    'src/Models/NotificationOutbox.php',
    'scripts/process_notifications.php',
] as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

$cfgSrc = (string) file_get_contents($root . '/config/config.php');
assertTrue(str_contains($cfgSrc, "'notifications'"), 'config.php tem bloco notifications');
assertTrue(str_contains($cfgSrc, 'reply_to'), 'config.php tem mail.reply_to');

$envEx = (string) file_get_contents($root . '/.env.example');
assertTrue(str_contains($envEx, 'NOTIFICATIONS_ENABLED'), '.env.example NOTIFICATIONS_ENABLED');
assertTrue(str_contains($envEx, 'MAIL_HOMOLOGATION_MODE'), '.env.example homologação');
assertTrue(str_contains($envEx, 'MAIL_REPLY_TO'), '.env.example MAIL_REPLY_TO');

section('Migração');

require $root . '/migrations/migrate_notifications_etapa2.php';

$tables = $pdo->query(
    "SELECT TABLE_NAME FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME IN ('notification_outbox','notification_attempts')"
)->fetchAll(PDO::FETCH_COLUMN);

assertTrue(in_array('notification_outbox', $tables, true), 'Tabela notification_outbox');
assertTrue(in_array('notification_attempts', $tables, true), 'Tabela notification_attempts');

section('Mailer local_log (sem SMTP)');

$mailer = new Mailer(
    [
        'host' => '',
        'from_address' => 'support@primelifescience.com',
        'from_name' => 'Prime Life Science Support',
        'force_local_log' => true,
    ],
    $root,
    $config['company'] ?? []
);
$send = $mailer->send('etapa2.test@example.com', 'ETAPA2 local', '<p>Hello</p>', 'Hello');
assertTrue(!empty($send['ok']), 'local_log ok');
assertTrue(($send['mode'] ?? '') === 'local_log', 'mode local_log');
assertTrue(!empty($send['path']) && is_file($send['path']), 'arquivo de log criado');

section('SMTP falha controlada');

$smtp = new SmtpTransport();
$bad = $smtp->send(
    [
        'host' => '127.0.0.1',
        'port' => 1,
        'encryption' => 'tls',
        'username' => 'x',
        'password' => 'y',
        'from_address' => 'support@primelifescience.com',
        'from_name' => 'Prime',
        'timeout' => 2,
    ],
    'fail@example.com',
    'Should fail',
    '<p>x</p>'
);
assertTrue(empty($bad['ok']), 'SMTP inválido retorna falha');
assertTrue(($bad['mode'] ?? '') === 'smtp', 'modo smtp na falha');
assertTrue(!empty($bad['error']), 'erro SMTP preenchido');

$mailerFail = new Mailer(
    [
        'host' => '127.0.0.1',
        'port' => 1,
        'encryption' => 'tls',
        'username' => 'x',
        'password' => 'y',
        'timeout' => 2,
        'from_address' => 'support@primelifescience.com',
        'from_name' => 'Prime',
        'accept_log_fallback_as_success' => false,
        'allow_mail_fallback' => false,
    ],
    $root,
    $config['company'] ?? []
);
$failSend = $mailerFail->send('fail2@example.com', 'fail', '<p>x</p>');
assertTrue(empty($failSend['ok']), 'Mailer não mascara falha SMTP como sucesso');
assertTrue(($failSend['mode'] ?? '') === 'log_fallback', 'copia em log_fallback');

section('Fila / dedupe / histórico');

$svcConfig = $config;
$svcConfig['mail'] = [
    'host' => '',
    'force_local_log' => true,
    'from_address' => 'support@primelifescience.com',
    'from_name' => 'Prime Life Science Support',
];
$svcConfig['notifications'] = [
    'enabled' => true,
    'max_attempts' => 5,
    'batch_size' => 25,
    'process_after_enqueue' => false,
    'homologation_mode' => false,
    'homologation_recipients' => '',
];

$service = new NotificationService($pdo, $svcConfig);
$uniq = bin2hex(random_bytes(4));
$dedupe = 'test-etapa2-' . $uniq;

$ticketId = null;
try {
    $ticketId = (int) $pdo->query('SELECT id FROM tickets ORDER BY id DESC LIMIT 1')->fetchColumn();
} catch (Throwable $e) {
    $ticketId = null;
}
if ($ticketId <= 0) {
    $ticketId = null;
}

$enq = $service->enqueue([
    'ticket_id' => $ticketId,
    'event_type' => 'test_event',
    'template_key' => 'test_template',
    'recipient_email' => 'queue.one@example.com',
    'recipient_name' => 'Queue One',
    'subject' => 'ETAPA2 queue test',
    'body_html' => '<p>Queue body</p>',
    'visibility' => 'ALL_PARTICIPANTS',
    'dedupe_key' => $dedupe,
    'meta' => ['source' => 'test_etapa2'],
]);
assertTrue(!empty($enq['ok']), 'enqueue ok');
assertTrue(($enq['id'] ?? 0) > 0, 'enqueue id > 0');
assertTrue(empty($enq['duplicate']), 'primeira inserção não é duplicata');

$dup = $service->enqueue([
    'ticket_id' => $ticketId,
    'event_type' => 'test_event',
    'template_key' => 'test_template',
    'recipient_email' => 'queue.one@example.com',
    'subject' => 'ETAPA2 queue test DUPLICATE',
    'body_html' => '<p>dup</p>',
    'dedupe_key' => $dedupe,
]);
assertTrue(!empty($dup['ok']), 'enqueue duplicata retorna ok estrutural');
assertTrue(!empty($dup['duplicate']), 'segunda inserção marcada duplicate');
assertTrue((int) $dup['id'] === (int) $enq['id'], 'duplicata aponta mesmo id');

$stmtCount = $pdo->prepare('SELECT COUNT(*) FROM notification_outbox WHERE dedupe_key = ?');
$stmtCount->execute([$dedupe]);
assertTrue((int) $stmtCount->fetchColumn() === 1, 'apenas 1 linha no outbox para dedupe_key');

$stats = $service->processPending(10);
assertTrue($stats['claimed'] >= 1, 'processPending claimed >= 1');
assertTrue($stats['sent'] >= 1, 'processPending sent >= 1');

$row = (new NotificationOutbox($pdo))->findById((int) $enq['id']);
assertTrue(($row['status'] ?? '') === 'sent', 'status final sent');
assertTrue(!empty($row['sent_at']), 'sent_at preenchido');

$attempts = $service->attempts((int) $enq['id']);
assertTrue(count($attempts) >= 1, 'attempt registrada');
assertTrue(($attempts[0]['status'] ?? '') === 'sent', 'attempt status sent');
assertTrue(($attempts[0]['transport_mode'] ?? '') === 'local_log', 'transport_mode local_log');

if ($ticketId !== null) {
    $hist = $service->historyForTicket($ticketId);
    $found = false;
    foreach ($hist as $h) {
        if ((int) $h['id'] === (int) $enq['id']) {
            $found = true;
            break;
        }
    }
    assertTrue($found, 'histórico por ticket contém o envio');
} else {
    assertTrue(true, 'histórico por ticket (sem tickets no DB — pulado com pass)');
}

section('Retry após falha SMTP');

$failConfig = $svcConfig;
$failConfig['mail'] = [
    'host' => '127.0.0.1',
    'port' => 1,
    'encryption' => 'tls',
    'username' => 'u',
    'password' => 'p',
    'timeout' => 2,
    'from_address' => 'support@primelifescience.com',
    'from_name' => 'Prime',
    'accept_log_fallback_as_success' => false,
    'allow_mail_fallback' => false,
];
$failConfig['notifications']['max_attempts'] = 2;
$failConfig['notifications']['process_after_enqueue'] = false;

$failSvc = new NotificationService($pdo, $failConfig);
$failKey = 'test-etapa2-fail-' . $uniq;
$failEnq = $failSvc->enqueue([
    'ticket_id' => $ticketId,
    'event_type' => 'test_smtp_fail',
    'template_key' => 'test_template',
    'recipient_email' => 'smtp.fail@example.com',
    'subject' => 'ETAPA2 smtp fail',
    'body_html' => '<p>fail</p>',
    'dedupe_key' => $failKey,
]);
assertTrue(($failEnq['id'] ?? 0) > 0, 'enqueue falha-smtp id');

$s1 = $failSvc->processOne((int) $failEnq['id']);
assertTrue(($s1['deferred'] ?? 0) === 1 || ($s1['failed'] ?? 0) === 1, '1ª tentativa falha/deferred');

$after1 = (new NotificationOutbox($pdo))->findById((int) $failEnq['id']);
assertTrue(in_array($after1['status'] ?? '', ['pending', 'failed'], true), 'status pending ou failed após 1ª');
assertTrue((int) ($after1['attempts'] ?? 0) === 1, 'attempts = 1');
assertTrue(!empty($after1['last_error']), 'last_error preenchido');

// Force immediate retry (clear schedule)
$pdo->prepare(
    "UPDATE notification_outbox SET status = 'pending', scheduled_at = NULL WHERE id = ?"
)->execute([(int) $failEnq['id']]);

$s2 = $failSvc->processOne((int) $failEnq['id']);
assertTrue(($s2['failed'] ?? 0) === 1, '2ª tentativa marca failed (max_attempts=2)');

$after2 = (new NotificationOutbox($pdo))->findById((int) $failEnq['id']);
assertTrue(($after2['status'] ?? '') === 'failed', 'status failed definitivo');
assertTrue((int) ($after2['attempts'] ?? 0) === 2, 'attempts = 2');

$requeued = $failSvc->requeue((int) $failEnq['id']);
assertTrue($requeued, 'requeue manual autorizado');
$afterRq = (new NotificationOutbox($pdo))->findById((int) $failEnq['id']);
assertTrue(($afterRq['status'] ?? '') === 'pending', 'status pending após requeue');

$failAttempts = $failSvc->attempts((int) $failEnq['id']);
assertTrue(count($failAttempts) >= 2, 'histórico de tentativas >= 2');

section('Homologação (env / serviço)');

$homoConfig = $svcConfig;
$homoConfig['notifications']['homologation_mode'] = true;
$homoConfig['notifications']['homologation_recipients'] = 'qa.homolog@example.com';
$homoConfig['notifications']['process_after_enqueue'] = true;
$homoConfig['notifications']['lock_config'] = true;
$homoSvc = new NotificationService($pdo, $homoConfig);

$homo = $homoSvc->enqueue([
    'ticket_id' => $ticketId,
    'event_type' => 'test_homolog',
    'template_key' => 'test_template',
    'recipient_email' => 'cliente.real@example.com',
    'subject' => 'Chamado aberto — TEST',
    'body_html' => '<p>corpo</p>',
    'dedupe_key' => 'test-etapa2-homo-' . $uniq,
]);
assertTrue(!empty($homo['ok']), 'homolog enqueue ok');
$homoRow = (new NotificationOutbox($pdo))->findById((int) $homo['id']);
assertTrue(($homoRow['recipient_email'] ?? '') === 'qa.homolog@example.com', 'destinatário efetivo = allowlist');
assertTrue(($homoRow['original_recipient_email'] ?? '') === 'cliente.real@example.com', 'original preservado');
assertTrue(str_starts_with((string) ($homoRow['subject'] ?? ''), '[TESTE]'), 'assunto marcado [TESTE]');
assertTrue(str_contains((string) ($homoRow['body_html'] ?? ''), 'MODO HOMOLOGAÇÃO'), 'corpo identifica homologação');

section('CLI processador');

$cli = (string) file_get_contents($root . '/scripts/process_notifications.php');
assertTrue(str_contains($cli, 'NotificationService'), 'CLI usa NotificationService');

echo "\n" . str_repeat('-', 52) . "\n";
echo "Passed: {$passed} | Failed: {$failed}\n";
if ($failed > 0) {
    echo "Failures:\n- " . implode("\n- ", $errors) . "\n";
    exit(1);
}
echo "ETAPA 2 OK\n";
exit(0);
