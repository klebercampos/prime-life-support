<?php
declare(strict_types=1);

/** @var list<array<string, mixed>> $tickets */
/** @var list<string> $statuses */
/** @var string $status */
/** @var string $search */
/** @var int $newCount */
/** @var mixed $flash */
/** @var array<string, bool> $errors */
/** @var bool $isDistributorPortal */

$tickets = $tickets ?? [];
$statuses = $statuses ?? \App\Models\Ticket::STATUSES;
$status = $status ?? 'all';
$search = $search ?? '';
$newCount = $newCount ?? 0;
$errors = $errors ?? [];
$isDistributorPortal = !empty($isDistributorPortal);
?>
<section class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="page-head">
            <p class="kicker" data-i18n="<?= $isDistributorPortal ? 'nav.distributor_portal' : 'nav.admin' ?>">
                <?= $isDistributorPortal ? 'Portal Distribuidor' : 'Painel Prime Life' ?>
            </p>
            <h1 data-i18n="<?= $isDistributorPortal ? 'admin.distributor_title' : 'admin.dashboard_title' ?>">
                <?= $isDistributorPortal ? 'Chamados autorizados' : 'Painel de Atendimento' ?>
            </h1>
            <p data-i18n="<?= $isDistributorPortal ? 'admin.distributor_subtitle' : 'admin.dashboard_subtitle' ?>">
                <?= $isDistributorPortal
                    ? 'Somente chamados vinculados à sua organização.'
                    : 'Gestão de tickets e alertas da equipe Prime Life Science.' ?>
            </p>
        </div>
        <?php if (!$isDistributorPortal): ?>
            <div class="notice-new">
                <span data-i18n="admin.new_tickets">Novos tickets</span>
                <span class="badge-count" id="admin-new-count"><?= (int) $newCount ?></span>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($flash): ?>
        <div class="alert alert-success" data-i18n="admin.success.generic">Atualização salva com sucesso.</div>
    <?php endif; ?>

    <?php if (!$isDistributorPortal): ?>
    <form method="get" action="/" class="card p-4">
        <input type="hidden" name="route" value="admin">
        <div class="grid gap-4 md:grid-cols-[1fr_220px_auto]">
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="common.search">Buscar</span>
                <input type="search" name="q" value="<?= e($search) ?>" class="form-input" data-i18n="admin.search_placeholder" data-i18n-attr="placeholder" placeholder="Buscar por protocolo, empresa, e-mail ou nº de série...">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.filter_status">Filtrar por status</span>
                <select name="status" class="form-input">
                    <option value="all" <?= $status === 'all' ? 'selected' : '' ?> data-i18n="admin.filter_all">Todos</option>
                    <?php foreach ($statuses as $st): ?>
                        <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?> data-i18n="status.<?= e($st) ?>"><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="flex items-end">
                <button type="submit" class="btn btn-primary btn-block btn-block-md-auto" data-i18n="common.search">Buscar</button>
            </div>
        </div>
    </form>
    <?php endif; ?>

    <div class="card overflow-hidden">
        <div class="table-wrap">
            <table class="data-table min-w-full">
                <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3" data-i18n="client.protocol">Protocolo</th>
                        <th class="px-4 py-3" data-i18n="client.company_name">Instituição / Empresa</th>
                        <th class="px-4 py-3" data-i18n="client.serial_number">Número de série</th>
                        <th class="px-4 py-3" data-i18n="common.status">Status</th>
                        <th class="px-4 py-3" data-i18n="admin.assigned_to">Atendente responsável</th>
                        <th class="px-4 py-3" data-i18n="admin.updated_at">Atualizado</th>
                        <th class="px-4 py-3" data-i18n="common.actions">Ações</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if ($tickets === []): ?>
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-500" data-i18n="admin.empty">Nenhum ticket encontrado.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($tickets as $row): ?>
                            <?php $isNew = empty($row['is_notified']); ?>
                            <tr class="<?= $isNew ? 'is-new' : '' ?>">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2">
                                        <span class="whitespace-nowrap font-mono font-medium text-slate-900"><?= e((string) $row['protocol']) ?></span>
                                        <?php if ($isNew): ?>
                                            <span class="tag-new" data-i18n="status.new_badge">Novo</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mt-0.5 text-xs text-slate-500"><?= e((string) $row['contact_person']) ?></div>
                                </td>
                                <td class="px-4 py-3">
                                    <div><?= e((string) $row['company_name']) ?></div>
                                    <div class="text-xs text-slate-500"><?= e((string) $row['email']) ?></div>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs"><?= e((string) $row['serial_number']) ?></td>
                                <td class="px-4 py-3">
                                    <span class="status-pill" data-status="<?= e((string) $row['status']) ?>" data-i18n="status.<?= e((string) $row['status']) ?>"><?= e((string) $row['status']) ?></span>
                                </td>
                                <td class="px-4 py-3 text-slate-700"><?= e((string) ($row['assigned_to'] ?: '—')) ?></td>
                                <td class="px-4 py-3 text-xs text-slate-500"><?= e((string) $row['updated_at']) ?></td>
                                <td class="px-4 py-3">
                                    <a href="/?route=admin/ticket&amp;id=<?= (int) $row['id'] ?>" class="link" data-i18n="admin.open">Abrir</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</section>
