<?php
declare(strict_types=1);

use App\Modules\Notifications\Services\EventLabels;
use App\Modules\Notifications\Services\NotificationService;

/** @var array<string, mixed> $settings */
/** @var list<array<string, mixed>> $rows */
/** @var string $statusFilter */
/** @var string $eventFilter */
/** @var string $dateFrom */
/** @var string $dateTo */
/** @var int $page */
/** @var int $total */
/** @var int $perPage */
/** @var int $newCount */
/** @var mixed $flash */
/** @var array<string, bool> $errors */
/** @var array<string, mixed> $counts */
/** @var list<string> $maskedHomo */
/** @var array<string, string> $eventLabels */
/** @var string $locale */

$settings = $settings ?? [];
$rows = $rows ?? [];
$statusFilter = $statusFilter ?? '';
$eventFilter = $eventFilter ?? '';
$dateFrom = $dateFrom ?? '';
$dateTo = $dateTo ?? '';
$page = $page ?? 1;
$total = $total ?? count($rows);
$perPage = $perPage ?? 40;
$newCount = $newCount ?? 0;
$errors = $errors ?? [];
$counts = $counts ?? [];
$maskedHomo = $maskedHomo ?? [];
$locale = $locale ?? 'pt-BR';
$eventLabels = $eventLabels ?? EventLabels::map($locale);
$successKey = match ($flash ?? null) {
    'settings' => 'admin.notifications.success_settings',
    'resend' => 'admin.notifications.success_resend',
    'processed' => 'admin.notifications.success_processed',
    default => $flash ? 'admin.success.generic' : null,
};
$homoOn = !empty($settings['homologation_mode']);
$enabled = ($settings['enabled'] ?? true) !== false;
$totalPages = max(1, (int) ceil($total / max(1, $perPage)));
?>
<section class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="/?route=admin" class="link text-sm" data-i18n="common.back">Voltar</a>
            <h1 class="page-head" data-i18n="admin.notifications.title">Notificações por e-mail</h1>
            <p class="mt-1 text-slate-600" data-i18n="admin.notifications.subtitle">
                Configuração, modo de homologação e histórico de envios.
            </p>
        </div>
        <div class="notice-new">
            <span data-i18n="admin.new_tickets">Novos tickets</span>
            <span class="badge-count"><?= (int) $newCount ?></span>
        </div>
    </div>

    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($successKey): ?>
        <div class="alert alert-success" data-i18n="<?= e($successKey) ?>">OK</div>
    <?php endif; ?>

    <?php if ($homoOn): ?>
        <div class="alert alert-error" role="status">
            <strong data-i18n="admin.notifications.homo_active">Modo de homologação ATIVO</strong>
            — <span data-i18n="admin.notifications.homo_active_help">e-mails reais são redirecionados para a lista de teste (um envio por destinatário real).</span>
            <?php if ($maskedHomo !== []): ?>
                <div class="mt-2 text-sm">
                    <span data-i18n="admin.notifications.homo_masked">Lista de teste:</span>
                    <?= e(implode(', ', $maskedHomo)) ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ((int) ($counts['skipped'] ?? 0) > 0): ?>
        <div class="alert alert-error" role="status">
            <strong data-i18n="admin.notifications.skipped_banner">Envios ignorados</strong>
            — <?= (int) $counts['skipped'] ?>
            <span data-i18n="admin.notifications.skipped_banner_help">itens sem e-mail ou com limite de frequência (status skipped).</span>
        </div>
    <?php endif; ?>

    <div class="grid gap-6 lg:grid-cols-2">
        <form method="post" action="/?route=admin/notifications/settings" class="card space-y-4 p-5">
            <h2 class="text-base font-medium text-slate-900" data-i18n="admin.notifications.config">Configuração</h2>
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="notifications_enabled" value="1" <?= $enabled ? 'checked' : '' ?>>
                <span data-i18n="admin.notifications.enabled">Notificações habilitadas</span>
            </label>

            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="homologation_mode" value="1" <?= $homoOn ? 'checked' : '' ?>>
                <span data-i18n="admin.notifications.homo_toggle">Ativar modo de homologação</span>
            </label>

            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.notifications.homo_list">
                    Destinatários autorizados para teste
                </span>
                <?php if ($maskedHomo !== []): ?>
                    <p class="mb-2 text-xs text-slate-600">
                        <span data-i18n="admin.notifications.homo_current_masked">Atual (mascarado):</span>
                        <?= e(implode(', ', $maskedHomo)) ?>
                    </p>
                <?php endif; ?>
                <textarea name="homologation_recipients" rows="3" class="form-input"
                          placeholder="<?= e(__('admin.notifications.homo_list_placeholder')) ?>"></textarea>
                <span class="mt-1 block text-xs text-slate-500" data-i18n="admin.notifications.homo_list_help">
                    Deixe em branco para manter a lista. Preencha para substituir (vírgula). Obrigatório com homologação ativa.
                </span>
            </label>

            <button type="submit" class="btn btn-primary" data-i18n="common.save">Salvar</button>
        </form>

        <div class="card space-y-4 p-5">
            <h2 class="text-base font-medium text-slate-900" data-i18n="admin.notifications.summary">Resumo da fila</h2>
            <ul class="space-y-2 text-sm text-slate-700">
                <li><span data-i18n="admin.notifications.count_pending">Pendentes</span>: <strong><?= (int) ($counts['pending'] ?? 0) ?></strong></li>
                <li><span data-i18n="admin.notifications.count_failed">Falhas</span>: <strong><?= (int) ($counts['failed'] ?? 0) ?></strong></li>
                <li><span data-i18n="admin.notifications.count_sent">Enviados</span>: <strong><?= (int) ($counts['sent'] ?? 0) ?></strong></li>
                <li><span data-i18n="admin.notifications.count_skipped">Ignorados</span>: <strong><?= (int) ($counts['skipped'] ?? 0) ?></strong></li>
            </ul>
            <form method="post" action="/?route=admin/notifications/process" class="pt-2">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <button type="submit" class="btn btn-accent" data-i18n="admin.notifications.process">Processar fila agora</button>
            </form>
            <p class="text-xs text-slate-500" data-i18n="admin.notifications.cli_hint">
                CLI: php scripts/process_notifications.php — veja docs/EMAIL.md (cron/systemd).
            </p>
        </div>
    </div>

    <div class="card space-y-4 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-base font-medium text-slate-900" data-i18n="admin.notifications.history">Histórico de envios</h2>
            <form method="get" action="/" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="route" value="admin/notifications">
                <select name="status" class="form-input">
                    <option value="" <?= $statusFilter === '' ? 'selected' : '' ?> data-i18n="admin.filter_all">Todos</option>
                    <?php foreach (['pending', 'processing', 'sent', 'failed', 'skipped', 'cancelled'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="event" class="form-input">
                    <option value="" <?= $eventFilter === '' ? 'selected' : '' ?> data-i18n="admin.notifications.filter_event_all">Todos os eventos</option>
                    <?php foreach ($eventLabels as $code => $label): ?>
                        <option value="<?= e($code) ?>" <?= $eventFilter === $code ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="date" name="date_from" value="<?= e($dateFrom) ?>" class="form-input" title="De">
                <input type="date" name="date_to" value="<?= e($dateTo) ?>" class="form-input" title="Até">
                <button type="submit" class="btn btn-ghost" data-i18n="common.filter">Filtrar</button>
            </form>
        </div>

        <form method="post" action="/?route=admin/notifications/resend">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <div class="mb-3">
                <button type="submit" class="btn btn-ghost text-xs" data-i18n="admin.notifications.resend_batch">Reenviar selecionados</button>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-3 py-2"></th>
                            <th class="px-3 py-2">ID</th>
                            <th class="px-3 py-2" data-i18n="admin.notifications.col_event">Evento</th>
                            <th class="px-3 py-2" data-i18n="admin.notifications.col_to">Destinatário</th>
                            <th class="px-3 py-2" data-i18n="admin.notifications.col_original">Original</th>
                            <th class="px-3 py-2" data-i18n="common.status">Status</th>
                            <th class="px-3 py-2" data-i18n="admin.notifications.col_when">Quando</th>
                            <th class="px-3 py-2" data-i18n="common.actions">Ações</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php if ($rows === []): ?>
                            <tr>
                                <td colspan="8" class="px-3 py-4 text-slate-500" data-i18n="admin.notifications.empty">Nenhum envio encontrado.</td>
                            </tr>
                        <?php endif; ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $isFailed = ($row['status'] ?? '') === 'failed';
                            $isSkipped = ($row['status'] ?? '') === 'skipped';
                            $rowClass = $isFailed ? 'bg-red-50/60' : ($isSkipped ? 'bg-amber-50/60' : '');
                            $eventCode = (string) ($row['event_type'] ?? '');
                            $tplCode = (string) ($row['template_key'] ?? '');
                            $eventLabel = $eventLabels[$eventCode] ?? $eventLabels[$tplCode] ?? EventLabels::label($eventCode !== '' ? $eventCode : $tplCode, $locale);
                            $toDisplay = (string) ($row['recipient_email'] ?? '');
                            $origDisplay = (string) ($row['original_recipient_email'] ?? '');
                            if ($homoOn && $toDisplay !== '') {
                                $toDisplay = NotificationService::maskEmail($toDisplay);
                            }
                            if ($homoOn && $origDisplay !== '') {
                                $origDisplay = NotificationService::maskEmail($origDisplay);
                            }
                            $bodyPreview = (string) ($row['body_html'] ?? '');
                            $bodyPreview = function_exists('redact_secrets') ? redact_secrets($bodyPreview) : $bodyPreview;
                            ?>
                            <tr class="<?= e($rowClass) ?>">
                                <td class="px-3 py-2">
                                    <?php if (in_array(($row['status'] ?? ''), ['failed', 'cancelled', 'pending'], true)): ?>
                                        <input type="checkbox" name="outbox_ids[]" value="<?= (int) $row['id'] ?>">
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2 font-mono text-xs"><?= (int) $row['id'] ?></td>
                                <td class="px-3 py-2">
                                    <div class="font-medium"><?= e($eventLabel) ?></div>
                                    <div class="text-xs text-slate-500"><?= e($tplCode) ?></div>
                                    <div class="mt-1 text-xs text-slate-600 line-clamp-2"><?= e((string) ($row['subject'] ?? '')) ?></div>
                                </td>
                                <td class="px-3 py-2 text-xs"><?= e($toDisplay) ?></td>
                                <td class="px-3 py-2 text-xs"><?= e($origDisplay !== '' ? $origDisplay : '—') ?></td>
                                <td class="px-3 py-2">
                                    <span class="status-pill"><?= e((string) ($row['status'] ?? '')) ?></span>
                                    <?php if (!empty($row['last_error'])): ?>
                                        <div class="mt-1 max-w-[220px] text-xs text-red-700"><?= e(mb_substr(redact_secrets((string) $row['last_error']), 0, 120)) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-3 py-2 text-xs text-slate-600">
                                    <time title="<?= e(format_date($row['sent_at'] ?? $row['created_at'] ?? '')) ?>"><?= e(format_date($row['sent_at'] ?? $row['created_at'] ?? '', 'relative')) ?></time>
                                    <div><span data-i18n="admin.notifications.attempts"><?= e(__('admin.notifications.attempts')) ?></span>: <?= (int) ($row['attempts'] ?? 0) ?></div>
                                </td>
                                <td class="px-3 py-2">
                                    <?php if (in_array(($row['status'] ?? ''), ['failed', 'cancelled', 'sent', 'pending'], true)): ?>
                                        <button type="submit" name="outbox_id" value="<?= (int) $row['id'] ?>" class="btn btn-ghost text-xs" data-i18n="admin.notifications.resend">Reenviar</button>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-400">—</span>
                                    <?php endif; ?>
                                    <?php if (!empty($row['ticket_id'])): ?>
                                        <a class="link ml-2 text-xs" href="/?route=admin/ticket&amp;id=<?= (int) $row['ticket_id'] ?>">Ticket</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </form>

        <?php if ($totalPages > 1): ?>
            <nav class="flex flex-wrap gap-2 text-sm">
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <?php
                    $qs = http_build_query(array_filter([
                        'route' => 'admin/notifications',
                        'status' => $statusFilter !== '' ? $statusFilter : null,
                        'event' => $eventFilter !== '' ? $eventFilter : null,
                        'date_from' => $dateFrom !== '' ? $dateFrom : null,
                        'date_to' => $dateTo !== '' ? $dateTo : null,
                        'page' => $p,
                    ]));
                    ?>
                    <a class="link <?= $p === $page ? 'font-semibold' : '' ?>" href="/?<?= e($qs) ?>"><?= $p ?></a>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    </div>
</section>
