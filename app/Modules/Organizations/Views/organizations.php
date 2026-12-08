<?php
declare(strict_types=1);

/** @var list<array<string, mixed>> $organizations */
/** @var string $type */
/** @var string $status */
/** @var string $q */
/** @var int $page */
/** @var int $pages */
/** @var int $total */
/** @var array<string, bool> $errors */
/** @var mixed $flash */
/** @var string $backHref */

$organizations = $organizations ?? [];
$type = $type ?? 'all';
$status = $status ?? 'all';
$q = $q ?? '';
$page = (int) ($page ?? 1);
$pages = (int) ($pages ?? 1);
$total = (int) ($total ?? 0);
$errors = $errors ?? [];
$backHref = $backHref ?? '/?route=admin';

$href = static function (array $overrides = []) use ($type, $status, $q, $page): string {
    $params = array_merge([
        'route' => 'admin/organizations',
        'type' => $type,
        'status' => $status,
        'q' => $q,
        'page' => $page,
    ], $overrides);
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null || $v === 'all' && in_array($k, ['type', 'status'], true)) {
            if ($k !== 'route' && ($v === '' || $v === null)) {
                unset($params[$k]);
            }
        }
    }
    if (($params['type'] ?? 'all') === 'all') {
        unset($params['type']);
    }
    if (($params['status'] ?? 'all') === 'all') {
        unset($params['status']);
    }
    if (($params['q'] ?? '') === '') {
        unset($params['q']);
    }
    if ((int) ($params['page'] ?? 1) <= 1) {
        unset($params['page']);
    }

    return '/?' . http_build_query($params);
};
?>
<section class="space-y-6">
    <div class="team-page-head">
        <a href="<?= e($backHref) ?>" class="link text-sm team-back" data-i18n="common.back"><?= e(__('common.back')) ?></a>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="mt-1 text-2xl font-semibold" data-i18n="org.title"><?= e(__('org.title')) ?></h1>
                <p class="mt-1 text-slate-600" data-i18n="org.subtitle"><?= e(__('org.subtitle')) ?></p>
            </div>
            <a class="btn btn-primary" href="/?route=admin/organizations/create" data-i18n="org.create"><?= e(__('org.create')) ?></a>
        </div>
    </div>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e(__($key)) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($flash): ?>
        <div class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" data-i18n="org.success.saved"><?= e(__('org.success.saved')) ?></div>
    <?php endif; ?>

    <form method="get" action="/" class="card-panel grid gap-4 sm:grid-cols-4 sm:items-end">
        <input type="hidden" name="route" value="admin/organizations">
        <label class="block sm:col-span-2">
            <span class="mb-1 block text-sm font-medium" data-i18n="org.search"><?= e(__('org.search')) ?></span>
            <input type="search" name="q" value="<?= e($q) ?>" class="form-input" autocomplete="organization">
        </label>
        <label class="block">
            <span class="mb-1 block text-sm font-medium" data-i18n="org.filter_type"><?= e(__('org.filter_type')) ?></span>
            <select name="type" class="form-input">
                <option value="all" <?= $type === 'all' ? 'selected' : '' ?> data-i18n="admin.filter_all"><?= e(__('admin.filter_all')) ?></option>
                <?php foreach (\App\Modules\Organizations\Repositories\Organization::TYPES as $t): ?>
                    <option value="<?= e($t) ?>" <?= $type === $t ? 'selected' : '' ?> data-i18n="org.type.<?= e($t) ?>"><?= e(__('org.type.' . $t)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="block">
            <span class="mb-1 block text-sm font-medium" data-i18n="org.filter_status"><?= e(__('org.filter_status')) ?></span>
            <select name="status" class="form-input">
                <option value="all" <?= $status === 'all' ? 'selected' : '' ?> data-i18n="admin.filter_all"><?= e(__('admin.filter_all')) ?></option>
                <option value="active" <?= $status === 'active' ? 'selected' : '' ?> data-i18n="org.status.active"><?= e(__('org.status.active')) ?></option>
                <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?> data-i18n="org.status.inactive"><?= e(__('org.status.inactive')) ?></option>
            </select>
        </label>
        <div class="sm:col-span-4">
            <button type="submit" class="btn btn-ghost" data-i18n="org.apply_filters"><?= e(__('org.apply_filters')) ?></button>
        </div>
    </form>

    <div class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3" data-i18n="org.name"><?= e(__('org.name')) ?></th>
                    <th class="px-4 py-3" data-i18n="org.type"><?= e(__('org.type')) ?></th>
                    <th class="px-4 py-3" data-i18n="client.account_number"><?= e(__('client.account_number')) ?></th>
                    <th class="px-4 py-3" data-i18n="auth.active"><?= e(__('auth.active')) ?></th>
                    <th class="px-4 py-3" data-i18n="common.actions"><?= e(__('common.actions')) ?></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($organizations === []): ?>
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500" data-i18n="org.empty"><?= e(__('org.empty')) ?></td></tr>
                <?php else: ?>
                    <?php foreach ($organizations as $org): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium"><?= e((string) $org['name']) ?></td>
                            <td class="px-4 py-3" data-i18n="org.type.<?= e((string) $org['type']) ?>"><?= e(__('org.type.' . (string) $org['type'])) ?></td>
                            <td class="px-4 py-3"><?= e((string) (($org['account_number'] ?? '') !== '' ? $org['account_number'] : '—')) ?></td>
                            <td class="px-4 py-3" data-i18n="<?= !empty($org['is_active']) ? 'common.yes' : 'common.no' ?>"><?= e(__(!empty($org['is_active']) ? 'common.yes' : 'common.no')) ?></td>
                            <td class="px-4 py-3">
                                <a class="link" href="/?route=admin/organizations/view&amp;id=<?= (int) $org['id'] ?>" data-i18n="admin.open"><?= e(__('admin.open')) ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pages > 1): ?>
        <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
            <?php if ($page > 1): ?>
                <a class="btn btn-ghost" href="<?= e($href(['page' => $page - 1])) ?>" data-i18n="org.prev"><?= e(__('org.prev')) ?></a>
            <?php else: ?><span></span><?php endif; ?>
            <span><?= e(__('org.page', ['page' => (string) $page, 'pages' => (string) $pages, 'total' => (string) $total])) ?></span>
            <?php if ($page < $pages): ?>
                <a class="btn btn-ghost" href="<?= e($href(['page' => $page + 1])) ?>" data-i18n="org.next"><?= e(__('org.next')) ?></a>
            <?php else: ?><span></span><?php endif; ?>
        </div>
    <?php endif; ?>
</section>
