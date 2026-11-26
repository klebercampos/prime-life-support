<?php
declare(strict_types=1);

/** @var ?array<string, mixed> $ticket */
/** @var ?string $mailMode */
/** @var string $protocol */

$ticket = $ticket ?? null;
$mailMode = $mailMode ?? null;
?>
<section class="mx-auto max-w-2xl space-y-6">
    <?php if ($ticket === null): ?>
        <div class="rounded border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <p data-i18n="client.error.not_found">Chamado não encontrado. Verifique o protocolo e o e-mail.</p>
            <a href="/?route=ticket/track" class="mt-3 inline-block text-sky-700 underline" data-i18n="nav.track_ticket">Acompanhar Chamado</a>
        </div>
    <?php else: ?>
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-6">
            <h1 class="text-2xl font-semibold text-emerald-900" data-i18n="client.receipt_title">Chamado registrado com sucesso</h1>
            <p class="mt-2 text-emerald-800" data-i18n="client.receipt_subtitle">Guarde o protocolo abaixo para acompanhar o status.</p>
        </div>

        <div class="rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
            <dl class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <dt class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.protocol">Protocolo</dt>
                    <dd class="mt-1 font-mono text-2xl font-semibold text-slate-900"><?= e((string) $ticket['protocol']) ?></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500" data-i18n="common.status">Status</dt>
                    <dd class="mt-1">
                        <span class="status-pill" data-i18n="status.<?= e((string) $ticket['status']) ?>"><?= e((string) $ticket['status']) ?></span>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.email">E-mail</dt>
                    <dd class="mt-1 text-slate-800"><?= e((string) $ticket['email']) ?></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.company_name">Instituição / Empresa</dt>
                    <dd class="mt-1 text-slate-800"><?= e((string) $ticket['company_name']) ?></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.contact_person">Nome do solicitante</dt>
                    <dd class="mt-1 text-slate-800"><?= e((string) $ticket['contact_person']) ?></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.product_name">Nome do produto</dt>
                    <dd class="mt-1 text-slate-800"><?= e((string) $ticket['product_name']) ?></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.serial_number">Número de série</dt>
                    <dd class="mt-1 text-slate-800"><?= e((string) $ticket['serial_number']) ?></dd>
                </div>
            </dl>

            <?php if ($mailMode !== null): ?>
                <p class="mt-6 text-sm text-slate-600">
                    <?php if ($mailMode === 'local_log' || $mailMode === 'log_fallback'): ?>
                        <span data-i18n="client.mail_logged">Confirmação registrada em log local (SMTP não configurado).</span>
                    <?php else: ?>
                        <span data-i18n="client.mail_sent">E-mail de confirmação enviado.</span>
                    <?php endif; ?>
                </p>
            <?php endif; ?>

            <div class="mt-8 flex flex-wrap gap-3">
                <a href="/?route=ticket/track&amp;protocol=<?= rawurlencode((string) $ticket['protocol']) ?>&amp;email=<?= rawurlencode((string) $ticket['email']) ?>"
                   class="rounded bg-slate-900 px-4 py-2 text-sm text-white hover:bg-slate-800" data-i18n="nav.track_ticket">Acompanhar Chamado</a>
                <a href="/?route=ticket/create" class="rounded border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50" data-i18n="nav.new_ticket">Abrir Chamado</a>
            </div>
        </div>
    <?php endif; ?>
</section>
