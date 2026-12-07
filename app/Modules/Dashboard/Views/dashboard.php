<?php
declare(strict_types=1);

/** @var list<array<string, mixed>> $tickets */
/** @var list<string> $statuses */
/** @var list<string> $agents */
/** @var list<array<string, mixed>> $distributors */
/** @var list<array<string, mixed>> $endCustomers */
/** @var array<string, int> $statusCounts */
/** @var array<string, mixed> $metrics */
/** @var string $status */
/** @var string $search */
/** @var string $queue */
/** @var int $distributorId */
/** @var int $customerOrgId */
/** @var string $assignedTo */
/** @var string $rmaNumber */
/** @var int $staleDays */
/** @var int $newCount */
/** @var mixed $flash */
/** @var array<string, bool> $errors */
/** @var bool $isDistributorPortal */

$tickets = $tickets ?? [];
$statuses = $statuses ?? \App\Models\Ticket::STATUSES;
$agents = $agents ?? \App\Models\Ticket::AGENTS;
$distributors = $distributors ?? [];
$endCustomers = $endCustomers ?? [];
$statusCounts = $statusCounts ?? [];
$metrics = $metrics ?? [];
$status = $status ?? 'all';
$search = $search ?? '';
$queue = $queue ?? '';
$distributorId = $distributorId ?? 0;
$customerOrgId = $customerOrgId ?? 0;
$assignedTo = $assignedTo ?? 'all';
$rmaNumber = $rmaNumber ?? '';
$staleDays = $staleDays ?? 7;
$newCount = $newCount ?? 0;
$errors = $errors ?? [];
$isDistributorPortal = !empty($isDistributorPortal);

$queryBase = static function (array $overrides = []) use ($status, $search, $queue, $distributorId, $customerOrgId, $assignedTo, $rmaNumber, $staleDays): string {
    $params = array_merge([
        'route' => 'admin',
        'status' => $status,
        'q' => $search,
        'queue' => $queue,
        'distributor_id' => $distributorId,
        'customer_org_id' => $customerOrgId,
        'assigned_to' => $assignedTo,
        'rma' => $rmaNumber,
        'stale_days' => $staleDays,
    ], $overrides);
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null || $v === 0 || $v === 'all' || $v === '0') {
            if (!in_array($k, ['route', 'status', 'assigned_to'], true)) {
                unset($params[$k]);
            }
        }
    }
    if (($params['status'] ?? '') === 'all') {
        unset($params['status']);
    }
    if (($params['assigned_to'] ?? '') === 'all') {
        unset($params['assigned_to']);
    }
    return '/?' . http_build_query($params);
};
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
                    : 'Gestão de tickets, filas, indicadores e histórico.' ?>
            </p>
        </div>
        <?php if (!$isDistributorPortal): ?>
            <div class="flex flex-wrap items-center gap-3">
                <div class="notice-new">
                    <span data-i18n="admin.new_tickets">Novos tickets</span>
                    <span class="badge-count" id="admin-new-count"><?= (int) $newCount ?></span>
                </div>
                <a class="btn btn-ghost" href="/?route=admin/notifications" data-i18n="nav.notifications">Notificações</a>
                <a class="btn btn-ghost" href="<?= e($queryBase(['route' => 'admin/export'])) ?>" data-i18n="admin.export_csv">Exportar CSV</a>
                <a class="btn btn-ghost" href="/?route=admin/equipment" data-i18n="admin.equipment">Histórico equipamento</a>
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
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <a class="card p-4 <?= $queue === 'new' ? 'ring-2 ring-sky-400' : '' ?>" href="<?= e($queryBase(['queue' => 'new', 'status' => 'all'])) ?>">
                <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="admin.metric.new">Fila novos</p>
                <p class="mt-1 text-2xl font-semibold"><?= (int) ($metrics['new_count'] ?? $newCount) ?></p>
            </a>
            <a class="card p-4 <?= $queue === 'stale' ? 'ring-2 ring-sky-400' : '' ?>" href="<?= e($queryBase(['queue' => 'stale', 'status' => 'all'])) ?>">
                <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="admin.metric.stale">Sem atualização</p>
                <p class="mt-1 text-2xl font-semibold"><?= (int) ($metrics['stale_count'] ?? 0) ?></p>
                <p class="mt-1 text-xs text-slate-500">> <?= (int) $staleDays ?>d</p>
            </a>
            <a class="card p-4 <?= $queue === 'rma' ? 'ring-2 ring-sky-400' : '' ?>" href="<?= e($queryBase(['queue' => 'rma', 'status' => 'all'])) ?>">
                <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="admin.metric.rma_queue">Fila RMA</p>
                <p class="mt-1 text-2xl font-semibold"><?= (int) ($metrics['rma_queue_count'] ?? 0) ?></p>
            </a>
            <div class="card p-4">
                <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="admin.metric.response">1ª resposta (h)</p>
                <p class="mt-1 text-2xl font-semibold"><?= $metrics['avg_first_response_hours'] !== null ? e((string) $metrics['avg_first_response_hours']) : '—' ?></p>
                <p class="mt-1 text-xs text-slate-500" data-i18n="admin.metric.completion">Conclusão (h): <?= $metrics['avg_completion_hours'] !== null ? e((string) $metrics['avg_completion_hours']) : '—' ?></p>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <a class="status-pill <?= $status === 'all' && $queue === '' ? 'is-active' : '' ?>" href="<?= e($queryBase(['status' => 'all', 'queue' => ''])) ?>" data-i18n="admin.filter_all">Todos</a>
            <?php foreach ($statuses as $st): ?>
                <a class="status-pill" data-status="<?= e($st) ?>" href="<?= e($queryBase(['status' => $st, 'queue' => ''])) ?>">
                    <span data-i18n="tickets.status.<?= e($st) ?>"><?= e(__('tickets.status.' . $st)) ?></span>
                    <span class="ml-1 text-xs opacity-70">(<?= (int) ($statusCounts[$st] ?? 0) ?>)</span>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="get" action="/" class="card p-4 space-y-4">
            <input type="hidden" name="route" value="admin">
            <input type="hidden" name="queue" value="<?= e($queue) ?>">
            <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
                <label class="block md:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="common.search">Buscar</span>
                    <input type="search" name="q" value="<?= e($search) ?>" class="form-input" data-i18n="admin.search_placeholder" data-i18n-attr="placeholder" placeholder="Protocolo, empresa, e-mail, série ou nº RMA...">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.filter_status">Filtrar por status</span>
                    <select name="status" class="form-input">
                        <option value="all" <?= $status === 'all' ? 'selected' : '' ?> data-i18n="admin.filter_all">Todos</option>
                        <?php foreach ($statuses as $st): ?>
                            <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?> data-i18n="tickets.status.<?= e($st) ?>"><?= e(__('tickets.status.' . $st)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.filter_agent">Técnico</span>
                    <select name="assigned_to" class="form-input">
                        <option value="all" <?= $assignedTo === 'all' ? 'selected' : '' ?> data-i18n="admin.filter_all">Todos</option>
                        <option value="__unassigned__" <?= $assignedTo === '__unassigned__' ? 'selected' : '' ?> data-i18n="admin.unassigned">Não atribuído</option>
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?= e($agent) ?>" <?= $assignedTo === $agent ? 'selected' : '' ?>><?= e($agent) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.filter_distributor">Distribuidor</span>
                    <select name="distributor_id" class="form-input">
                        <option value="0" data-i18n="admin.filter_all">Todos</option>
                        <?php foreach ($distributors as $org): ?>
                            <option value="<?= (int) $org['id'] ?>" <?= $distributorId === (int) $org['id'] ? 'selected' : '' ?>><?= e((string) $org['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.filter_customer">Cliente final</span>
                    <select name="customer_org_id" class="form-input">
                        <option value="0" data-i18n="admin.filter_all">Todos</option>
                        <?php foreach ($endCustomers as $org): ?>
                            <option value="<?= (int) $org['id'] ?>" <?= $customerOrgId === (int) $org['id'] ? 'selected' : '' ?>><?= e((string) $org['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.number">RMA Number</span>
                    <input name="rma" value="<?= e($rmaNumber) ?>" class="form-input font-mono" placeholder="1001">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.stale_days">Dias sem atualização</span>
                    <input type="number" min="1" name="stale_days" value="<?= (int) $staleDays ?>" class="form-input">
                </label>
            </div>
            <div class="flex flex-wrap gap-3">
                <button type="submit" class="btn btn-primary" data-i18n="common.search">Buscar</button>
                <a href="/?route=admin" class="btn btn-ghost" data-i18n="admin.clear_filters">Limpar filtros</a>
            </div>
        </form>

        <div class="grid gap-4 lg:grid-cols-2">
            <section class="card p-4">
                <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500" data-i18n="admin.by_distributor">Por distribuidor</h2>
                <ul class="space-y-2 text-sm">
                    <?php if (empty($metrics['by_distributor'])): ?>
                        <li class="text-slate-500" data-i18n="admin.empty_metric">Sem dados.</li>
                    <?php else: ?>
                        <?php foreach ($metrics['by_distributor'] as $row): ?>
                            <li class="flex justify-between gap-3">
                                <a class="link" href="<?= e($queryBase(['distributor_id' => (int) $row['organization_id'], 'queue' => '', 'status' => 'all'])) ?>"><?= e((string) $row['name']) ?></a>
                                <span class="font-mono"><?= (int) $row['total'] ?></span>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </section>
            <section class="card p-4">
                <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-slate-500" data-i18n="admin.by_customer">Por cliente final</h2>
                <ul class="space-y-2 text-sm">
                    <?php if (empty($metrics['by_end_customer'])): ?>
                        <li class="text-slate-500" data-i18n="admin.empty_metric">Sem dados.</li>
                    <?php else: ?>
                        <?php foreach ($metrics['by_end_customer'] as $row): ?>
                            <li class="flex justify-between gap-3">
                                <a class="link" href="<?= e($queryBase(['customer_org_id' => (int) $row['organization_id'], 'queue' => '', 'status' => 'all'])) ?>"><?= e((string) $row['name']) ?></a>
                                <span class="font-mono"><?= (int) $row['total'] ?></span>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </section>
        </div>

        <?php if (!empty($metrics['criteria'])): ?>
            <details class="card p-4 text-sm text-slate-600">
                <summary class="cursor-pointer font-medium text-slate-800" data-i18n="admin.metric_criteria">Critérios de cálculo dos indicadores</summary>
                <ul class="mt-3 list-disc space-y-1 pl-5">
                    <?php foreach ($metrics['criteria'] as $key => $text): ?>
                        <li><strong><?= e((string) $key) ?></strong>: <?= e(__((string) $text, ['days' => (string) $staleDays])) ?></li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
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
                                    <?php if (!empty($row['distributor_name'])): ?>
                                        <div class="mt-0.5 text-xs text-slate-400"><?= e((string) $row['distributor_name']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="px-4 py-3">
                                    <div><?= e((string) $row['company_name']) ?></div>
                                    <div class="text-xs text-slate-500"><?= e((string) $row['email']) ?></div>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs">
                                    <a class="link" href="/?route=admin/equipment&amp;serial=<?= rawurlencode((string) $row['serial_number']) ?>">
                                        <?= e((string) $row['serial_number']) ?>
                                    </a>
                                </td>
                                <td class="px-4 py-3">
                                    <?php $rowCode = status_code($row); ?>
                                    <span class="status-pill" data-status="<?= e($rowCode) ?>" data-i18n="tickets.status.<?= e($rowCode) ?>"><?= e(__('tickets.status.' . $rowCode)) ?></span>
                                </td>
                                <td class="px-4 py-3 text-slate-700"><?= e((string) ($row['assigned_to'] ?: '—')) ?></td>
                                <td class="px-4 py-3 text-xs text-slate-500" title="<?= e(format_date($row['updated_at'] ?? '')) ?>"><?= e(format_date($row['updated_at'] ?? '', 'relative')) ?></td>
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
