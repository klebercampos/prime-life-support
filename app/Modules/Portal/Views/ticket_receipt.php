<?php
declare(strict_types=1);

/** @var ?array<string, mixed> $ticket */
/** @var ?string $mailMode */
/** @var ?string $accessToken */
/** @var string $protocol */

$ticket = $ticket ?? null;
$mailMode = $mailMode ?? null;
$accessToken = $accessToken ?? null;
?>
<section class="mx-auto max-w-2xl space-y-6">
    <?php if ($ticket === null): ?>
        <div class="alert alert-warning">
            <p data-i18n="client.error.not_found">Chamado não encontrado. Verifique o protocolo e o e-mail.</p>
            <a href="/?route=ticket/track" class="link mt-3 inline-block" data-i18n="nav.track_ticket">Acompanhar Chamado</a>
        </div>
    <?php else: ?>
        <div class="alert alert-success">
            <h1 class="text-2xl font-semibold text-emerald-900" data-i18n="client.receipt_title">Chamado registrado com sucesso</h1>
            <p class="mt-2 text-emerald-800" data-i18n="client.receipt_subtitle">Guarde o protocolo abaixo para acompanhar o status.</p>
        </div>

        <div class="card p-6">
            <dl class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <dt class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.protocol">Protocolo</dt>
                    <dd class="mt-1 font-mono text-2xl font-semibold text-slate-900"><?= e((string) $ticket['protocol']) ?></dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-slate-500" data-i18n="common.status">Status</dt>
                    <dd class="mt-1">
                        <span class="status-pill" data-status="<?= e((string) $ticket['status']) ?>" data-i18n="status.<?= e((string) $ticket['status']) ?>"><?= e((string) $ticket['status']) ?></span>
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
                <?php if (is_string($accessToken) && $accessToken !== ''): ?>
                    <a href="/?route=ticket/track&amp;token=<?= rawurlencode($accessToken) ?>"
                       class="btn btn-primary" data-i18n="nav.track_ticket">Acompanhar Chamado</a>
                <?php else: ?>
                    <a href="/?route=ticket/track&amp;protocol=<?= rawurlencode((string) $ticket['protocol']) ?>&amp;email=<?= rawurlencode((string) $ticket['email']) ?>"
                       class="btn btn-primary" data-i18n="nav.track_ticket">Acompanhar Chamado</a>
                <?php endif; ?>
                <a href="/?route=ticket/create" class="btn btn-ghost" data-i18n="nav.new_ticket">Abrir Chamado</a>
            </div>
        </div>
    <?php endif; ?>
</section>
