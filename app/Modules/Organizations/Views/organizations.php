<?php
declare(strict_types=1);

/** @var list<array<string, mixed>> $organizations */
/** @var string $type */
/** @var array<string, bool> $errors */
/** @var mixed $flash */

$organizations = $organizations ?? [];
$type = $type ?? 'all';
$errors = $errors ?? [];
?>
<section class="space-y-6">
    <div>
        <a href="/?route=admin" class="link text-sm" data-i18n="common.back">Voltar</a>
        <h1 class="mt-1 text-2xl font-semibold" data-i18n="org.title">Organizações</h1>
        <p class="mt-1 text-slate-600" data-i18n="org.subtitle">Distribuidores, clientes finais e a própria Prime Life Science.</p>
    </div>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($flash): ?>
        <div class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" data-i18n="org.success.saved">Organização salva.</div>
    <?php endif; ?>

    <form method="get" action="/" class="card-panel">
        <input type="hidden" name="route" value="admin/organizations">
        <label class="block max-w-xs">
            <span class="mb-1 block text-sm font-medium" data-i18n="org.filter_type">Filtrar por tipo</span>
            <select name="type" class="form-input" onchange="this.form.submit()">
                <option value="all" <?= $type === 'all' ? 'selected' : '' ?> data-i18n="admin.filter_all">Todos</option>
                <option value="prime" <?= $type === 'prime' ? 'selected' : '' ?> data-i18n="org.type.prime">Prime</option>
                <option value="distributor" <?= $type === 'distributor' ? 'selected' : '' ?> data-i18n="org.type.distributor">Distribuidor</option>
                <option value="end_customer" <?= $type === 'end_customer' ? 'selected' : '' ?> data-i18n="org.type.end_customer">Cliente final</option>
            </select>
        </label>
    </form>

    <form method="post" action="/?route=admin/organizations/store" class="card-panel space-y-4">
        <h2 class="text-base font-semibold" data-i18n="org.create">Nova organização</h2>
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium" data-i18n="org.name">Nome</span>
                <input required name="name" class="form-input">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="org.type">Tipo</span>
                <select name="type" class="form-input" required>
                    <option value="distributor" data-i18n="org.type.distributor">Distribuidor</option>
                    <option value="end_customer" data-i18n="org.type.end_customer">Cliente final</option>
                    <option value="prime" data-i18n="org.type.prime">Prime</option>
                </select>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.account_number">Account Number</span>
                <input name="account_number" class="form-input">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.email">E-mail</span>
                <input type="email" name="email" class="form-input">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.phone">Telefone</span>
                <input name="phone" class="form-input">
            </label>
        </div>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="is_active" value="1" checked>
            <span data-i18n="auth.active">Ativo</span>
        </label>
        <button type="submit" class="btn btn-primary" data-i18n="common.save">Salvar</button>
    </form>

    <div class="overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
        <table class="min-w-full text-left text-sm">
            <thead class="border-b bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3" data-i18n="org.name">Nome</th>
                    <th class="px-4 py-3" data-i18n="org.type">Tipo</th>
                    <th class="px-4 py-3" data-i18n="client.email">E-mail</th>
                    <th class="px-4 py-3" data-i18n="auth.active">Ativo</th>
                    <th class="px-4 py-3" data-i18n="common.actions">Ações</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if ($organizations === []): ?>
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500" data-i18n="org.empty">Nenhuma organização encontrada.</td></tr>
                <?php else: ?>
                    <?php foreach ($organizations as $org): ?>
                        <tr>
                            <td class="px-4 py-3 font-medium"><?= e((string) $org['name']) ?></td>
                            <td class="px-4 py-3" data-i18n="org.type.<?= e((string) $org['type']) ?>"><?= e(__('org.type.' . (string) $org['type'])) ?></td>
                            <td class="px-4 py-3"><?= e((string) ($org['email'] ?: '—')) ?></td>
                            <td class="px-4 py-3" data-i18n="<?= !empty($org['is_active']) ? 'common.yes' : 'common.no' ?>"><?= e(__(!empty($org['is_active']) ? 'common.yes' : 'common.no')) ?></td>
                            <td class="px-4 py-3">
                                <a class="link" href="/?route=admin/organizations/view&amp;id=<?= (int) $org['id'] ?>" data-i18n="admin.open">Abrir</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>
