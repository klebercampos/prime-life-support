<?php

declare(strict_types=1);

/**
 * Notificações — ETAPA 5+: UI, settings, homologação 1:1, templates, reenvio.
 *
 * Usage: php tests/test_notifications_etapa5.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Core\Settings;
use App\Helpers\Mailer;
use App\Helpers\NotificationService;
use App\Models\AppSetting;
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

echo "Prime Life Science — Notifications ETAPA 5+\n";
echo str_repeat('-', 52) . "\n";

$config = app_config();
$pdo = db();
Settings::setConnection($pdo);

section('Arquivos e rotas');

foreach ([
    'migrations/migrate_notifications_etapa5.php',
    'src/Models/AppSetting.php',
    'app/Modules/Notifications/Views/notifications.php',
    'docs/EMAIL.md',
    'app/Modules/Notifications/migrations/202612082000_notifications_settings.php',
] as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

require_once $root . '/tests/support/project_files.php';
$index = app_route_blob($root);
assertTrue(str_contains($index, "'admin/notifications'"), 'Rota admin/notifications');
assertTrue(str_contains($index, "'admin/notifications/settings'"), 'Rota settings');
assertTrue(str_contains($index, "'admin/notifications/resend'"), 'Rota resend');

$header = app_ui_blob($root);
assertTrue(str_contains($header, 'admin/notifications'), 'Nav Notificações');

$i18n = (string) file_get_contents($root . '/public/js/i18n.js');
assertTrue(str_contains($i18n, 'nav.notifications'), 'i18n nav.notifications');
assertTrue(str_contains($i18n, 'admin.notifications.homo_toggle'), 'i18n homologação');
assertTrue(str_contains($i18n, 'admin.notifications.count_skipped'), 'i18n skipped');

$mailerSrc = (string) file_get_contents($root . '/src/Helpers/Mailer.php');
assertTrue(str_contains($mailerSrc, '#204289'), 'Template com cor navy da marca');
assertTrue(str_contains($mailerSrc, '#bd0997'), 'Template com magenta da marca');

$smtpSrc = (string) file_get_contents($root . '/src/Helpers/SmtpTransport.php');
assertTrue(str_contains($smtpSrc, 'sendSmtp'), 'SMTP autenticado presente');
assertTrue(str_contains($smtpSrc, 'sendBrevo'), 'Brevo API preservada');
assertTrue(str_contains($smtpSrc, 'STARTTLS'), 'STARTTLS no SMTP');

section('Migração');

require $root . '/migrations/migrate_notifications_etapa2.php';
require $root . '/migrations/migrate_notifications_etapa5.php';

$tbl = $pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_settings'"
)->fetchColumn();
assertTrue((int) $tbl === 1, 'Tabela app_settings');

section('Settings canônico + fallback app_settings');

$suffix = bin2hex(random_bytes(3));
$qa1 = "qa1.e5.{$suffix}@example.com";
$qa2 = "qa2.e5.{$suffix}@example.com";
$customer = "cliente.real.e5.{$suffix}@example.com";

Settings::set('notifications.enabled', '1');
Settings::set('notifications.homologation_mode', '1');
Settings::set('notifications.homologation_recipients', "{$qa1}, {$qa2}");

$svcConfig = $config;
$svcConfig['mail'] = [
    'driver' => 'log',
    'host' => '',
    'force_local_log' => true,
    'from_address' => 'support@primelifescience.com',
    'from_name' => 'Prime Life Science Support',
];
$svcConfig['notifications'] = [
    'enabled' => true,
    'max_attempts' => 5,
    'batch_size' => 25,
    'process_after_enqueue' => true,
    'homologation_mode' => false,
    'homologation_recipients' => '',
];

$service = new NotificationService($pdo, $svcConfig);
$eff = $service->settings();
assertTrue(!empty($eff['homologation_mode']), 'Settings ativa homologação sobre env');
assertTrue(str_contains((string) $eff['homologation_recipients'], $qa1), 'Settings carrega allowlist');
$masked = $service->maskedHomologationRecipients();
assertTrue(count($masked) === 2, 'lista mascarada tem 2 itens');
assertTrue(!str_contains(implode(',', $masked), $qa1), 'e-mail completo não aparece mascarado');

section('Homologação: 1 envio por destinatário real (sem fanout)');

$enq = $service->enqueue([
    'ticket_id' => null,
    'event_type' => 'test_homo_e5',
    'template_key' => 'ticket_opened_confirmation',
    'recipient_email' => $customer,
    'subject' => 'Chamado aberto — PLS-TEST',
    'body_html' => '<p>Corpo cliente real</p>',
    'dedupe_key' => 'e5-homo-' . $suffix,
    'meta' => ['content_fingerprint' => 'e5-' . $suffix],
]);
assertTrue(!empty($enq['ok']), 'enqueue homolog ok');
assertTrue(empty($enq['fanout']), 'sem fanout legado');

$outbox = new NotificationOutbox($pdo);
$row = $outbox->findById((int) $enq['id']);
assertTrue($row !== null, 'outbox row existe');
assertTrue(in_array(($row['recipient_email'] ?? ''), [$qa1, $qa2], true), 'destinatário efetivo na allowlist');
assertTrue(($row['original_recipient_email'] ?? '') === $customer, 'original preservado');
assertTrue(str_starts_with((string) ($row['subject'] ?? ''), '[TESTE]'), 'assunto [TESTE]');
assertTrue(str_contains((string) ($row['body_html'] ?? ''), 'MODO HOMOLOGAÇÃO'), 'banner homologação');
assertTrue(($row['recipient_email'] ?? '') !== $customer, 'cliente real NÃO recebe');

$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM notification_outbox
     WHERE original_recipient_email = ? AND dedupe_key LIKE ?'
);
// Count rows for this original in recent homolog window
$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM notification_outbox
     WHERE original_recipient_email = ? AND event_type = 'test_homo_e5'"
);
$stmt->execute([$customer]);
assertTrue((int) $stmt->fetchColumn() === 1, 'exatamente 1 envio por destinatário real');

$meta = json_decode((string) ($row['meta_json'] ?? '{}'), true) ?: [];
assertTrue(isset($meta['homologation_recipients']) && count($meta['homologation_recipients']) === 2, 'lista completa no meta');

section('Homologação sem allowlist bloqueia');

Settings::set('notifications.homologation_recipients', '');
$blocked = new NotificationService($pdo, $svcConfig);
$bad = $blocked->enqueue([
    'event_type' => 'test_blocked',
    'template_key' => 'ticket_message',
    'recipient_email' => $customer,
    'subject' => 'x',
    'body_html' => '<p>x</p>',
    'dedupe_key' => 'e5-block-' . $suffix,
]);
assertTrue(empty($bad['ok']), 'homolog sem recipients falha');
assertTrue(($bad['error'] ?? '') === 'homologation_mode_without_recipients', 'erro específico');

section('Desligar homologação + requeue reseta attempts');

Settings::set('notifications.homologation_mode', '0');
Settings::set('notifications.homologation_recipients', $qa1);

$normal = new NotificationService($pdo, $svcConfig);
$n = $normal->enqueue([
    'event_type' => 'test_resend_src',
    'template_key' => 'ticket_closed',
    'recipient_email' => $customer,
    'subject' => 'Chamado concluído',
    'body_html' => '<p>ok</p>',
    'dedupe_key' => 'e5-resend-src-' . $suffix,
]);
assertTrue(!empty($n['ok']), 'enqueue normal ok');
$src = $outbox->findById((int) $n['id']);
assertTrue(($src['recipient_email'] ?? '') === $customer, 'sem homolog: vai ao cliente');
assertTrue(!str_starts_with((string) ($src['subject'] ?? ''), '[TESTE]'), 'sem prefixo TESTE');

$pdo->prepare(
    "UPDATE notification_outbox SET status = 'failed', attempts = 5, last_error = 'forced' WHERE id = ?"
)->execute([(int) $n['id']]);
$resend = $normal->manualResend((int) $n['id']);
assertTrue(!empty($resend['ok']), 'manualResend ok');
$after = $outbox->findById((int) $n['id']);
assertTrue((int) ($after['attempts'] ?? 99) < 5 || ($after['status'] ?? '') === 'sent', 'attempts resetados ou enviado');
assertTrue(in_array(($after['status'] ?? ''), ['pending', 'sent', 'processing'], true)
    || ($after['status'] ?? '') === 'sent', 'após resend status recuperável');

section('skipped sem e-mail');

$skip = $normal->enqueue([
    'event_type' => 'test_skip',
    'template_key' => 'ticket_message',
    'recipient_email' => '',
    'subject' => 'x',
    'body_html' => '<p>x</p>',
    'dedupe_key' => 'e5-skip-' . $suffix,
    'skip_reason' => 'ignored: no email',
]);
assertTrue(!empty($skip['skipped']), 'marcado skipped');
$skipRow = $outbox->findById((int) $skip['id']);
assertTrue(($skipRow['status'] ?? '') === 'skipped', 'status skipped na outbox');
assertTrue(str_contains((string) ($skipRow['last_error'] ?? ''), 'no email'), 'motivo legível');

section('Template visual + arquivos');

$mailer = new Mailer($svcConfig['mail'], $root, $config['company'] ?? []);
$html = $mailer->buildHtml('Confirmação de abertura de chamado', [
    'Olá Cliente,',
    '<strong>Protocolo:</strong> PLS-DEMO',
]);
assertTrue(str_contains($html, 'Prime Life Science'), 'HTML contém marca');
assertTrue(str_contains($html, '#204289'), 'HTML usa navy');

assertTrue(is_file($root . '/app/Modules/Notifications/templates/pt-BR/ticket_message.php'), 'template pt ticket_message');
assertTrue(is_file($root . '/app/Modules/Notifications/templates/en-US/rma_issued.php'), 'template en rma_issued');

$tpl = (string) file_get_contents($root . '/app/Modules/Notifications/Services/NotificationTemplates.php');
foreach ([
    'ticketOpenedConfirmation',
    'ticketOpenedInternal',
    'ticketAssigned',
    'newMessage',
    'statusChanged',
    'informationRequested',
    'responsibilityTransferred',
    'ticketClosed',
    'ticketCancelled',
    'rmaIssued',
    'rmaStatusChanged',
] as $method) {
    assertTrue(str_contains($tpl, "function {$method}"), "Template method {$method}");
}

// restore safe defaults
Settings::set('notifications.enabled', '1');
Settings::set('notifications.homologation_mode', '0');
Settings::set('notifications.homologation_recipients', '');
(new AppSetting($pdo))->setMany([
    'notifications.enabled' => '1',
    'notifications.homologation_mode' => '0',
    'notifications.homologation_recipients' => '',
], null);

echo "\n" . str_repeat('-', 52) . "\n";
echo "Passed: {$passed} | Failed: {$failed}\n";
if ($failed > 0) {
    echo "Failures:\n- " . implode("\n- ", $errors) . "\n";
    exit(1);
}
echo "ETAPA 5 OK\n";
exit(0);
