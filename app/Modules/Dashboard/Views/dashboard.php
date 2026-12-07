<?php
declare(strict_types=1);

use App\Modules\Dashboard\Services\DashboardFilters;
use App\Modules\Dashboard\Services\TicketListQuery;

/** @var list<array<string, mixed>> $tickets */
/** @var list<string> $statuses */
/** @var int $newCount */
/** @var int $total */
/** @var int $page */
/** @var int $pages */
/** @var mixed $flash */
/** @var array<string, bool> $errors */
/** @var bool $isDistributorPortal */
/** @var array<string, mixed> $filters */

$tickets = $tickets ?? [];
$statuses = $statuses ?? [];
$errors = $errors ?? [];
$isDistributorPortal = !empty($isDistributorPortal);
$filters = $filters ?? DashboardFilters::fromQuery([]);
$total = (int) ($total ?? count($tickets));
$page = (int) ($page ?? 1);
$pages = (int) ($pages ?? 1);
$newCount = (int) ($newCount ?? 0);
$perPage = TicketListQuery::PER_PAGE;

$href = static function (array $overrides = [], string $route = 'admin') use ($filters): string {
    return DashboardFilters::toQuery($filters, $overrides, $route);
};
$queueHref = static function (string $queue): string {
    return DashboardFilters::toQuery([
        'queue' => $queue,
        'status' => 'all',
        'sort' => 'updated',
        'dir' => 'desc',
        'page' => 1,
    ]);
};
$sortHref = static function (string $column) use ($filters, $href): string {
    $dir = 'asc';
    if (($filters['sort'] ?? '') === $column) {
        $dir = ($filters['dir'] ?? 'desc') === 'asc' ? 'desc' : 'asc';
    } elseif ($column === 'updated') {
        $dir = 'desc';
    }

    return $href(['sort' => $column, 'dir' => $dir, 'page' => 1]);
};
$rangeFrom = $total === 0 ? 0 : (($page - 1) * $perPage) + 1;
$rangeTo = min($total, $page * $perPage);
$flashKey = is_string($flash) && str_contains($flash, '.') ? $flash : ($flash ? 'admin.success.generic' : '');
?>
<section class="space-y-6">
    <div class="page-head">
        <p class="kicker" data-i18n="<?= $isDistributorPortal ? 'nav.distributor_portal' : 'nav.admin' ?>">
            <?= e(__($isDistributorPortal ? 'nav.distributor_portal' : 'nav.admin')) ?>
        </p>
        <h1 data-i18n="<?= $isDistributorPortal ? 'dashboard.distributor_title' : 'dashboard.title' ?>">
            <?= e(__($isDistributorPortal ? 'dashboard.distributor_title' : 'dashboard.title')) ?>
        </h1>
        <p data-i18n="<?= $isDistributorPortal ? 'dashboard.distributor_subtitle' : 'dashboard.subtitle' ?>">
            <?= e(__($isDistributorPortal ? 'dashboard.distributor_subtitle' : 'dashboard.subtitle')) ?>
        </p>
    </div>

    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e((string) $key) ?>"><?= e(__((string) $key)) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($flashKey !== ''): ?>
        <div class="alert alert-success" role="status" data-i18n="<?= e($flashKey) ?>"><?= e(__($flashKey)) ?></div>
    <?php endif; ?>

    <?php if (!$isDistributorPortal): ?>
        <?php
        $staleDays = (int) ($staleDays ?? DashboardFilters::staleDays());
        $indicators = $indicators ?? [];
        $showFinance = !empty($showFinance);
        $finance = $finance ?? null;
        $savedViews = $savedViews ?? [];
        $agents = $agents ?? [];
        $distributors = $distributors ?? [];
        $endCustomers = $endCustomers ?? [];
        $queue = (string) ($filters['queue'] ?? '');
        $cards = [
            'unassigned' => __('dashboard.queue.unassigned'),
            'mine' => __('dashboard.queue.mine'),
            'stale' => null,
            'rma' => __('dashboard.queue.rma'),
            'new' => __('dashboard.queue.new'),
            'duplicate' => __('dashboard.queue.duplicate'),
        ];
        ?>
        <div class="dashboard-tools">
            <a class="notice-new" href="<?= e($queueHref('new')) ?>">
                <span data-i18n="admin.new_tickets"><?= e(__('admin.new_tickets')) ?></span>
                <span class="badge-count" id="admin-new-count"><?= (int) $newCount ?></span>
            </a>
            <a class="btn btn-ghost" href="<?= e($href([], 'admin/export')) ?>" data-i18n="dashboard.export_csv"><?= e(__('dashboard.export_csv')) ?></a>
        </div>

        <div class="metric-grid">
            <?php foreach ($cards as $key => $label): ?>
                <a class="card metric-link<?= $queue === $key ? ' is-active' : '' ?>"
                   href="<?= e($queueHref($key)) ?>"
                   title="<?= e(__('dashboard.hint.' . $key, ['days' => (string) $staleDays])) ?>">
                    <p class="metric-link__label">
                        <?php if ($key === 'stale'): ?>
                            <span data-i18n="dashboard.queue.stale_prefix"><?= e(__('dashboard.queue.stale_prefix')) ?></span>
                            <?= (int) $staleDays ?>
                            <span data-i18n="dashboard.queue.stale_suffix"><?= e(__('dashboard.queue.stale_suffix')) ?></span>
                        <?php else: ?>
                            <span data-i18n="dashboard.queue.<?= e($key) ?>"><?= e((string) $label) ?></span>
                        <?php endif; ?>
                    </p>
                    <p class="metric-link__value"><?= (int) ($indicators[$key] ?? 0) ?></p>
                </a>
            <?php endforeach; ?>
        </div>

        <?php if ($unverifiedCount !== null): ?>
            <p class="dashboard-quiet" data-unverified-count title="<?= e(__('dashboard.hint.unverified')) ?>">
                <span data-i18n="dashboard.unverified"><?= e(__('dashboard.unverified')) ?></span>
                <span class="dashboard-quiet__count"><?= (int) $unverifiedCount ?></span>
            </p>
        <?php endif; ?>

        <?php if ($showFinance && is_array($finance)): ?>
            <section class="card dashboard-finance" data-finance-queue>
                <h2 data-i18n="dashboard.finance_title"><?= e(__('dashboard.finance_title')) ?></h2>
                <?php if (($finance['rows'] ?? []) === []): ?>
                    <p data-i18n="dashboard.finance_empty"><?= e(__('dashboard.finance_empty')) ?></p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th data-i18n="dashboard.finance.rma"><?= e(__('dashboard.finance.rma')) ?></th>
                                    <th data-i18n="dashboard.col.protocol"><?= e(__('dashboard.col.protocol')) ?></th>
                                    <th data-i18n="dashboard.col.company"><?= e(__('dashboard.col.company')) ?></th>
                                    <th data-i18n="dashboard.col.status"><?= e(__('dashboard.col.status')) ?></th>
                                    <th data-i18n="dashboard.finance.issued"><?= e(__('dashboard.finance.issued')) ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($finance['rows'] as $rma): ?>
                                    <tr>
                                        <td class="font-mono"><?= e((string) $rma['rma_number']) ?></td>
                                        <td>
                                            <a class="link" href="/?route=admin/ticket&amp;id=<?= (int) $rma['ticket_id'] ?>"><?= e((string) $rma['protocol']) ?></a>
                                        </td>
                                        <td><?= e((string) $rma['company_name']) ?></td>
                                        <td><?= e(__('rma.status.' . (string) $rma['status'])) ?></td>
                                        <td title="<?= e(format_date($rma['date_issued'] ?? '')) ?>"><?= e(format_date($rma['date_issued'] ?? '', 'date')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if ((int) ($finance['pages'] ?? 1) > 1): ?>
                        <p class="dashboard-pager">
                            <?php if ((int) $finance['page'] > 1): ?>
                                <a class="btn btn-ghost" href="<?= e($href(['rpage' => (int) $finance['page'] - 1])) ?>" data-i18n="dashboard.prev"><?= e(__('dashboard.prev')) ?></a>
                            <?php endif; ?>
                            <span><?= e(__('dashboard.page', ['page' => (string) $finance['page'], 'pages' => (string) $finance['pages']])) ?></span>
                            <?php if ((int) $finance['page'] < (int) $finance['pages']): ?>
                                <a class="btn btn-ghost" href="<?= e($href(['rpage' => (int) $finance['page'] + 1])) ?>" data-i18n="dashboard.next"><?= e(__('dashboard.next')) ?></a>
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <form method="get" action="/" class="card dashboard-filters">
            <input type="hidden" name="route" value="admin">
            <input type="hidden" name="queue" value="<?= e($queue) ?>">
            <input type="hidden" name="idle" value="<?= (int) ($filters['idle'] ?? 0) ?>">
            <input type="hidden" name="sort" value="<?= e((string) ($filters['sort'] ?? 'updated')) ?>">
            <input type="hidden" name="dir" value="<?= e((string) ($filters['dir'] ?? 'desc')) ?>">
            <div class="dashboard-filters__grid">
                <label class="dashboard-filters__search">
                    <span class="label" data-i18n="dashboard.search"><?= e(__('dashboard.search')) ?></span>
                    <input type="search" name="q" value="<?= e((string) ($filters['q'] ?? '')) ?>" class="form-input" placeholder="<?= e(__('dashboard.search_placeholder')) ?>" data-i18n="dashboard.search_placeholder" data-i18n-attr="placeholder">
                </label>
                <label>
                    <span class="label" data-i18n="dashboard.filter_status"><?= e(__('dashboard.filter_status')) ?></span>
                    <select name="status" class="form-input">
                        <option value="all" <?= ($filters['status'] ?? 'all') === 'all' ? 'selected' : '' ?> data-i18n="dashboard.filter_all"><?= e(__('dashboard.filter_all')) ?></option>
                        <?php foreach ($statuses as $code): ?>
                            <option value="<?= e($code) ?>" <?= ($filters['status'] ?? '') === $code ? 'selected' : '' ?>><?= e(__('tickets.status.' . $code)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="label" data-i18n="dashboard.filter_agent"><?= e(__('dashboard.filter_agent')) ?></span>
                    <select name="assigned_to" class="form-input">
                        <option value="all" <?= ($filters['assigned_to'] ?? 'all') === 'all' ? 'selected' : '' ?> data-i18n="dashboard.filter_all"><?= e(__('dashboard.filter_all')) ?></option>
                        <option value="__unassigned__" <?= ($filters['assigned_to'] ?? '') === '__unassigned__' ? 'selected' : '' ?> data-i18n="admin.unassigned"><?= e(__('admin.unassigned')) ?></option>
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?= e($agent) ?>" <?= ($filters['assigned_to'] ?? '') === $agent ? 'selected' : '' ?>><?= e($agent) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="label" data-i18n="dashboard.filter_distributor"><?= e(__('dashboard.filter_distributor')) ?></span>
                    <select name="distributor_id" class="form-input">
                        <option value="0" data-i18n="dashboard.filter_all"><?= e(__('dashboard.filter_all')) ?></option>
                        <?php foreach ($distributors as $org): ?>
                            <option value="<?= (int) $org['id'] ?>" <?= (int) ($filters['distributor_id'] ?? 0) === (int) $org['id'] ? 'selected' : '' ?>><?= e((string) $org['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="label" data-i18n="dashboard.filter_customer"><?= e(__('dashboard.filter_customer')) ?></span>
                    <select name="customer_org_id" class="form-input">
                        <option value="0" data-i18n="dashboard.filter_all"><?= e(__('dashboard.filter_all')) ?></option>
                        <?php foreach ($endCustomers as $org): ?>
                            <option value="<?= (int) $org['id'] ?>" <?= (int) ($filters['customer_org_id'] ?? 0) === (int) $org['id'] ? 'selected' : '' ?>><?= e((string) $org['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>
                    <span class="label" data-i18n="dashboard.filter_urgency"><?= e(__('dashboard.filter_urgency')) ?></span>
                    <select name="urgency" class="form-input">
                        <option value="" data-i18n="dashboard.filter_all"><?= e(__('dashboard.filter_all')) ?></option>
                        <?php foreach (DashboardFilters::URGENCIES as $urgency): ?>
                            <option value="<?= e($urgency) ?>" <?= ($filters['urgency'] ?? '') === $urgency ? 'selected' : '' ?>><?= e(__('portal.urgency.' . $urgency)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <div class="chip-row">
                <span class="label" data-i18n="dashboard.idle"><?= e(__('dashboard.idle')) ?></span>
                <a class="status-pill<?= (int) ($filters['idle'] ?? 0) === 0 ? ' is-active' : '' ?>" href="<?= e($href(['idle' => 0, 'page' => 1])) ?>" data-i18n="dashboard.idle_any"><?= e(__('dashboard.idle_any')) ?></a>
                <?php foreach (DashboardFilters::IDLE as $days): ?>
                    <a class="status-pill<?= (int) ($filters['idle'] ?? 0) === $days ? ' is-active' : '' ?>" href="<?= e($href(['idle' => $days, 'page' => 1])) ?>"><?= e(__('dashboard.idle_days', ['days' => (string) $days])) ?></a>
                <?php endforeach; ?>
            </div>
            <div class="dashboard-filters__actions">
                <button type="submit" class="btn btn-primary" data-i18n="dashboard.apply"><?= e(__('dashboard.apply')) ?></button>
                <a href="/?route=admin" class="btn btn-ghost" data-i18n="dashboard.clear_filters"><?= e(__('dashboard.clear_filters')) ?></a>
            </div>
        </form>

        <div class="dashboard-views">
            <?php if ($savedViews !== []): ?>
                <p class="label" data-i18n="dashboard.saved_views"><?= e(__('dashboard.saved_views')) ?></p>
                <ul class="dashboard-views__list">
                    <?php foreach ($savedViews as $view): ?>
                        <li>
                            <a class="link" href="<?= e(DashboardFilters::toQuery(is_array($view['filters']) ? $view['filters'] : [])) ?>"><?= e((string) $view['name']) ?></a>
                            <form method="post" action="/?route=admin/views/delete">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="view_id" value="<?= (int) $view['id'] ?>">
                                <?php foreach (['q', 'status', 'assigned_to', 'distributor_id', 'customer_org_id', 'urgency', 'idle', 'queue', 'sort', 'dir'] as $key): ?>
                                    <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) ($filters[$key] ?? '')) ?>">
                                <?php endforeach; ?>
                                <button type="submit" class="btn btn-ghost" data-i18n="dashboard.delete_view"><?= e(__('dashboard.delete_view')) ?></button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <form method="post" action="/?route=admin/views" class="dashboard-views__save">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <?php foreach (['q', 'status', 'assigned_to', 'distributor_id', 'customer_org_id', 'urgency', 'idle', 'queue', 'sort', 'dir'] as $key): ?>
                    <input type="hidden" name="<?= e($key) ?>" value="<?= e((string) ($filters[$key] ?? '')) ?>">
                <?php endforeach; ?>
                <label>
                    <span class="sr-only" data-i18n="dashboard.view_name"><?= e(__('dashboard.view_name')) ?></span>
                    <input name="view_name" class="form-input" maxlength="80" required placeholder="<?= e(__('dashboard.view_name')) ?>" data-i18n="dashboard.view_name" data-i18n-attr="placeholder">
                </label>
                <button type="submit" class="btn btn-ghost" data-i18n="dashboard.save_view"><?= e(__('dashboard.save_view')) ?></button>
            </form>
        </div>
    <?php endif; ?>

    <div class="card overflow-hidden">
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <?php
                        $columns = [
                            'protocol' => 'dashboard.col.protocol',
                            'company' => 'dashboard.col.company',
                            'product' => 'dashboard.col.product',
                            'serial' => 'dashboard.col.serial',
                            'status' => 'dashboard.col.status',
                            'urgency' => 'dashboard.col.urgency',
                            'assignee' => 'dashboard.col.assignee',
                            'updated' => 'dashboard.col.updated',
                        ];
                        ?>
                        <?php foreach ($columns as $column => $labelKey): ?>
                            <?php
                            $activeSort = !$isDistributorPortal && ($filters['sort'] ?? 'updated') === $column;
                            $aria = 'none';
                            if ($activeSort) {
                                $aria = ($filters['dir'] ?? 'desc') === 'asc' ? 'ascending' : 'descending';
                            }
                            ?>
                            <th aria-sort="<?= e($aria) ?>">
                                <?php if ($isDistributorPortal): ?>
                                    <span data-i18n="<?= e($labelKey) ?>"><?= e(__($labelKey)) ?></span>
                                <?php else: ?>
                                    <a href="<?= e($sortHref($column)) ?>" data-i18n="<?= e($labelKey) ?>" title="<?= e(__('dashboard.sort', ['column' => __($labelKey)])) ?>"><?= e(__($labelKey)) ?></a>
                                <?php endif; ?>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($tickets === []): ?>
                        <tr>
                            <td colspan="8" class="dashboard-empty">
                                <p data-i18n="dashboard.empty"><?= e(__('dashboard.empty')) ?></p>
                                <a class="btn btn-ghost" href="/?route=admin" data-i18n="dashboard.clear_filters"><?= e(__('dashboard.clear_filters')) ?></a>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($tickets as $row): ?>
                            <?php
                            $rowCode = status_code($row);
                            $isNew = empty($row['is_notified']);
                            $ticketHref = '/?route=admin/ticket&id=' . (int) $row['id'];
                            $urgency = (string) ($row['urgency'] ?? '');
                            $badge = (string) ($row['rma_badge'] ?? '');
                            $updated = (string) ($row['updated_at'] ?? '');
                            ?>
                            <tr class="ticket-row<?= $isNew ? ' is-new' : '' ?>">
                                <td>
                                    <a class="ticket-row__link" href="<?= e($ticketHref) ?>" aria-label="<?= e(__('dashboard.open_ticket', ['protocol' => (string) $row['protocol']])) ?>">
                                        <span class="font-mono"><?= e((string) $row['protocol']) ?></span>
                                        <?php if ($isNew): ?>
                                            <span class="tag-new" data-i18n="status.new_badge"><?= e(__('status.new_badge')) ?></span>
                                        <?php endif; ?>
                                    </a>
                                </td>
                                <td>
                                    <div><?= e((string) ($row['company_name'] ?? '')) ?></div>
                                    <div class="dashboard-sub"><?= e((string) ($row['contact_person'] ?? '')) ?></div>
                                </td>
                                <td><?= e((string) ($row['product_name'] ?? '')) ?></td>
                                <td class="font-mono"><?= e((string) ($row['serial_number'] ?? '')) ?></td>
                                <td>
                                    <span class="status-pill" data-status="<?= e($rowCode) ?>"><?= e(__('tickets.status.' . $rowCode)) ?></span>
                                    <?php if ($badge !== ''): ?>
                                        <span class="tag-new" data-i18n="dashboard.rma_badge.<?= e($badge) ?>"><?= e(__('dashboard.rma_badge.' . $badge)) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $urgency !== '' ? e(__('portal.urgency.' . $urgency)) : e(__('dashboard.none')) ?></td>
                                <td><?= e((string) (($row['assigned_to'] ?? '') !== '' ? $row['assigned_to'] : __('dashboard.none'))) ?></td>
                                <td title="<?= e(format_date($updated)) ?>"><?= e(format_date($updated, 'relative')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($total > 0): ?>
            <p class="dashboard-pager">
                <span><?= e(__('dashboard.range', ['from' => (string) $rangeFrom, 'to' => (string) $rangeTo, 'total' => (string) $total])) ?></span>
                <?php if ($page > 1): ?>
                    <a class="btn btn-ghost" href="<?= e($isDistributorPortal ? '/?route=admin&page=' . ($page - 1) : $href(['page' => $page - 1])) ?>" data-i18n="dashboard.prev"><?= e(__('dashboard.prev')) ?></a>
                <?php endif; ?>
                <span><?= e(__('dashboard.page', ['page' => (string) $page, 'pages' => (string) $pages])) ?></span>
                <?php if ($page < $pages): ?>
                    <a class="btn btn-ghost" href="<?= e($isDistributorPortal ? '/?route=admin&page=' . ($page + 1) : $href(['page' => $page + 1])) ?>" data-i18n="dashboard.next"><?= e(__('dashboard.next')) ?></a>
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </div>
</section>
