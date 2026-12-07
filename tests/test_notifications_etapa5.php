<?php

declare(strict_types=1);

/**
 * Notificações — ETAPA 5: UI admin, settings, homologação, templates, reenvio.
 *
 * Usage: php tests/test_notifications_etapa5.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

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

echo "Prime Life Science — Notifications ETAPA 5\n";
echo str_repeat('-', 52) . "\n";

$config = app_config();
$pdo = db();

section('Arquivos e rotas');

foreach ([
    'migrations/migrate_notifications_etapa5.php',
    'src/Models/AppSetting.php',
    'app/Modules/Notifications/Views/notifications.php',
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

$mailerSrc = (string) file_get_contents($root . '/src/Helpers/Mailer.php');
assertTrue(str_contains($mailerSrc, '#204289'), 'Template com cor navy da marca');
assertTrue(str_contains($mailerSrc, '#bd0997'), 'Template com magenta da marca');

section('Migração');

require $root . '/migrations/migrate_notifications_etapa2.php';
require $root . '/migrations/migrate_notifications_etapa5.php';

$tbl = $pdo->query(
    "SELECT COUNT(*) FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'app_settings'"
)->fetchColumn();
assertTrue((int) $tbl === 1, 'Tabela app_settings');

section('AppSetting + override DB');

$suffix = bin2hex(random_bytes(3));
$qa1 = "qa1.e5.{$suffix}@example.com";
$qa2 = "qa2.e5.{$suffix}@example.com";
$customer = "cliente.real.e5.{$suffix}@example.com";

$settings = new AppSetting($pdo);
$settings->setMany([
    'notifications.enabled' => '1',
    'notifications.homologation_mode' => '1',
    'notifications.homologation_recipients' => "{$qa1}, {$qa2}",
], null);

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
    'process_after_enqueue' => true,
    'homologation_mode' => false, // env off — DB must win
    'homologation_recipients' => '',
];

$service = new NotificationService($pdo, $svcConfig);
$eff = $service->settings();
assertTrue(!empty($eff['homologation_mode']), 'DB ativa homologação sobre env');
assertTrue(str_contains((string) $eff['homologation_recipients'], $qa1), 'DB carrega allowlist');

section('Homologação redireciona e marca TESTE');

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
assertTrue(($enq['fanout'] ?? 0) >= 2, 'fanout para 2 destinatários de teste');

$outbox = new NotificationOutbox($pdo);
$row = $outbox->findById((int) $enq['id']);
assertTrue($row !== null, 'outbox row existe');
assertTrue(in_array(($row['recipient_email'] ?? ''), [$qa1, $qa2], true), 'destinatário efetivo na allowlist');
assertTrue(($row['original_recipient_email'] ?? '') === $customer, 'original preservado');
assertTrue(str_starts_with((string) ($row['subject'] ?? ''), '[TESTE]'), 'assunto [TESTE]');
assertTrue(str_contains((string) ($row['body_html'] ?? ''), 'MODO HOMOLOGAÇÃO'), 'banner homologação');
assertTrue(($row['recipient_email'] ?? '') !== $customer, 'cliente real NÃO recebe');

// Second fanout row
$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM notification_outbox
     WHERE original_recipient_email = ? AND recipient_email IN (?, ?)"
);
$stmt->execute([$customer, $qa1, $qa2]);
assertTrue((int) $stmt->fetchColumn() >= 2, 'dois envios de teste para o mesmo original');

section('Homologação sem allowlist bloqueia');

$settings->set('notifications.homologation_recipients', '');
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

section('Desligar homologação + reenvio');

$settings->setMany([
    'notifications.homologation_mode' => '0',
    'notifications.homologation_recipients' => "{$qa1}",
], null);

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

// Force failed then resend
$pdo->prepare(
    "UPDATE notification_outbox SET status = 'failed', attempts = 5, last_error = 'forced' WHERE id = ?"
)->execute([(int) $n['id']]);
$resend = $normal->manualResend((int) $n['id']);
assertTrue(!empty($resend['ok']), 'manualResend ok');
$after = $outbox->findById((int) $n['id']);
assertTrue(in_array(($after['status'] ?? ''), ['pending', 'sent', 'processing'], true)
    || ($after['status'] ?? '') === 'sent', 'após resend status recuperável');

section('Template visual');

$mailer = new Mailer($svcConfig['mail'], $root, $config['company'] ?? []);
$html = $mailer->buildHtml('Confirmação de abertura de chamado', [
    'Olá Cliente,',
    '<strong>Protocolo:</strong> PLS-DEMO',
]);
assertTrue(str_contains($html, 'Prime Life Science'), 'HTML contém marca');
assertTrue(str_contains($html, '#204289'), 'HTML usa navy');
assertTrue(str_contains($html, 'Support'), 'HTML menciona Support');

section('Templates mínimos presentes no código');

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
] as $method) {
    assertTrue(str_contains($tpl, "function {$method}"), "Template method {$method}");
}

// restore safe defaults
$settings->setMany([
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
