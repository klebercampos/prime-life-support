<?php
declare(strict_types=1);

/** @var array{serial: string, tickets: list<array<string, mixed>>, rmas: list<array<string, mixed>>} $history */
/** @var array<string, bool> $errors */

$history = $history ?? ['serial' => '', 'tickets' => [], 'rmas' => []];
$errors = $errors ?? [];
$serial = (string) ($history['serial'] ?? '');
?>
<section class="space-y-6">
    <div>
        <a href="/?route=admin" class="link text-sm" data-i18n="common.back">Voltar</a>
        <h1 class="page-head" data-i18n="admin.equipment">Histórico por equipamento</h1>
        <p class="mt-1 text-slate-600" data-i18n="admin.equipment_subtitle">Consulte chamados e RMAs pelo número de série.</p>
    </div>

    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="get" action="/" class="card p-4 flex flex-wrap gap-3 items-end">
        <input type="hidden" name="route" value="admin/equipment">
        <label class="block grow">
            <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.serial_number">Número de série</span>
            <input required name="serial" value="<?= e($serial) ?>" class="form-input font-mono">
        </label>
        <button type="submit" class="btn btn-primary" data-i18n="common.search">Buscar</button>
    </form>

    <?php if ($serial !== ''): ?>
        <section class="card p-5 space-y-4">
            <h2 class="text-base font-medium">
                <span data-i18n="client.serial_number">Número de série</span>:
                <span class="font-mono"><?= e($serial) ?></span>
            </h2>

            <div>
                <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500" data-i18n="admin.equipment_tickets">Chamados</h3>
                <?php if ($history['tickets'] === []): ?>
                    <p class="text-sm text-slate-500" data-i18n="admin.empty">Nenhum ticket encontrado.</p>
                <?php else: ?>
                    <ul class="space-y-2 text-sm">
                        <?php foreach ($history['tickets'] as $t): ?>
                            <li class="flex flex-wrap items-center justify-between gap-2 rounded border border-slate-100 px-3 py-2">
                                <span>
                                    <a class="link font-mono" href="/?route=admin/ticket&amp;id=<?= (int) $t['id'] ?>"><?= e((string) $t['protocol']) ?></a>
                                    · <?= e((string) $t['company_name']) ?>
                                    · <?php $equipCode = status_code($t); ?>
                                    <span data-i18n="tickets.status.<?= e($equipCode) ?>"><?= e(__('tickets.status.' . $equipCode)) ?></span>
                                </span>
                                <span class="text-xs text-slate-400" title="<?= e(format_date($t['created_at'] ?? '')) ?>"><?= e(format_date($t['created_at'] ?? '', 'relative')) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div>
                <h3 class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500" data-i18n="admin.equipment_rmas">RMAs</h3>
                <?php if ($history['rmas'] === []): ?>
                    <p class="text-sm text-slate-500" data-i18n="rma.empty">Nenhum RMA encontrado.</p>
                <?php else: ?>
                    <ul class="space-y-2 text-sm">
                        <?php foreach ($history['rmas'] as $r): ?>
                            <li class="flex flex-wrap items-center justify-between gap-2 rounded border border-slate-100 px-3 py-2">
                                <span>
                                    <a class="link font-mono" href="/?route=rma/print&amp;id=<?= (int) $r['id'] ?>">RMA <?= e((string) $r['rma_number']) ?></a>
                                    · <?= e((string) ($r['protocol'] ?? '')) ?>
                                    · <?= e((string) ($r['action_required'] ?? '')) ?>
                                    · <span data-i18n="rma.status.<?= e((string) ($r['status'] ?? 'issued')) ?>"><?= e(__('rma.status.' . (string) ($r['status'] ?? 'issued'))) ?></span>
                                </span>
                                <span class="text-xs text-slate-400" title="<?= e(format_date((string) ($r['date_issued'] ?? ''), 'date')) ?>"><?= e(format_date((string) ($r['date_issued'] ?? ''), 'date')) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</section>
