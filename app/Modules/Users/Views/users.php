<?php
declare(strict_types=1);

/** @var list<array<string, mixed>> $users */
/** @var array<string, bool> $errors */
/** @var mixed $flash */
/** @var ?array $authUser */
/** @var string $backHref */

$users = $users ?? [];
$errors = $errors ?? [];
$backHref = $backHref ?? '/?route=admin';
$flashKey = match ((string) ($flash ?? '')) {
    'finance_added' => 'auth.success.finance_added',
    'finance_removed' => 'auth.success.finance_removed',
    'reset_sent' => 'auth.success.reset_sent',
    'force_password' => 'auth.success.force_password',
    'user_created', 'user_updated' => 'auth.success.saved',
    default => $flash ? 'auth.success.saved' : null,
};
$staffRoles = \App\Modules\Users\Repositories\User::STAFF_ROLES;
?>
<section class="space-y-6">
    <div class="team-page-head">
        <a href="<?= e($backHref) ?>" class="link text-sm team-back" data-i18n="common.back"><?= e(__('common.back')) ?></a>
        <h1 class="mt-1 text-2xl font-semibold" data-i18n="auth.users_title"><?= e(__('auth.users_title')) ?></h1>
        <p class="mt-1 text-slate-600" data-i18n="auth.users_subtitle"><?= e(__('auth.users_subtitle')) ?></p>
    </div>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e(__($key)) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($flashKey !== null): ?>
        <div class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" data-i18n="<?= e($flashKey) ?>"><?= e(__($flashKey)) ?></div>
    <?php endif; ?>

    <form method="post" action="/?route=admin/users/store" class="card-panel space-y-4">
        <h2 class="text-base font-semibold" data-i18n="auth.user_create"><?= e(__('auth.user_create')) ?></h2>
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="auth.name"><?= e(__('auth.name')) ?></span>
                <input required name="name" class="form-input" autocomplete="name">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.email"><?= e(__('client.email')) ?></span>
                <input required type="email" name="email" class="form-input" autocomplete="email">
            </label>
            <fieldset class="block sm:col-span-2">
                <legend class="mb-1 block text-sm font-medium" data-i18n="auth.roles"><?= e(__('auth.roles')) ?></legend>
                <div class="flex flex-wrap gap-4 text-sm">
                    <?php foreach ($staffRoles as $role): ?>
                        <label class="inline-flex items-center gap-2">
                            <input type="checkbox" name="roles[]" value="<?= e($role) ?>" <?= $role === 'agent' ? 'checked' : '' ?>>
                            <span data-i18n="auth.role_<?= e($role) ?>"><?= e(__('auth.role_' . $role)) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="auth.password"><?= e(__('auth.password')) ?></span>
                <input required type="password" name="password" minlength="8" class="form-input" autocomplete="new-password">
            </label>
            <label class="flex items-center gap-2 text-sm self-end">
                <input type="checkbox" name="is_active" value="1" checked>
                <span data-i18n="auth.active"><?= e(__('auth.active')) ?></span>
                <span class="text-slate-500">(<span data-i18n="common.yes"><?= e(__('common.yes')) ?></span>/<span data-i18n="common.no"><?= e(__('common.no')) ?></span>)</span>
            </label>
        </div>
        <button type="submit" class="btn btn-primary" data-i18n="common.save"><?= e(__('common.save')) ?></button>
    </form>

    <section class="card-panel space-y-3">
        <h2 class="text-base font-semibold" data-i18n="auth.finance_quick"><?= e(__('auth.finance_quick')) ?></h2>
        <p class="text-sm text-slate-600" data-i18n="auth.finance_quick_hint"><?= e(__('auth.finance_quick_hint')) ?></p>
        <ul class="divide-y divide-slate-100 text-sm">
            <?php foreach ($users as $u): ?>
                <?php $hasFinance = in_array('finance', $u['roles'] ?? [], true) || in_array('admin', $u['roles'] ?? [], true); ?>
                <li class="flex flex-wrap items-center justify-between gap-3 py-2">
                    <span>
                        <?= e((string) $u['name']) ?>
                        <span class="text-slate-500">(<?= e((string) $u['email']) ?>)</span>
                        <?php if (in_array('admin', $u['roles'] ?? [], true)): ?>
                            <span class="text-xs text-slate-500" data-i18n="auth.finance_via_admin"><?= e(__('auth.finance_via_admin')) ?></span>
                        <?php endif; ?>
                    </span>
                    <?php if (!in_array('admin', $u['roles'] ?? [], true)): ?>
                        <form method="post" action="/?route=admin/users/finance">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                            <?php if ($hasFinance): ?>
                                <input type="hidden" name="enable" value="0">
                                <button type="submit" class="btn btn-ghost" data-i18n="auth.remove_finance"><?= e(__('auth.remove_finance')) ?></button>
                            <?php else: ?>
                                <input type="hidden" name="enable" value="1">
                                <button type="submit" class="btn btn-primary" data-i18n="auth.add_finance"><?= e(__('auth.add_finance')) ?></button>
                            <?php endif; ?>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <div class="space-y-4">
        <?php foreach ($users as $u): ?>
            <?php $roles = $u['roles'] ?? []; ?>
            <form method="post" action="/?route=admin/users/update" class="card-panel space-y-4">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium" data-i18n="auth.name"><?= e(__('auth.name')) ?></span>
                        <input name="name" value="<?= e((string) $u['name']) ?>" class="form-input" required>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium" data-i18n="client.email"><?= e(__('client.email')) ?></span>
                        <input type="email" name="email" value="<?= e((string) $u['email']) ?>" class="form-input" required>
                    </label>
                    <fieldset class="block sm:col-span-2">
                        <legend class="mb-1 block text-sm font-medium" data-i18n="auth.roles"><?= e(__('auth.roles')) ?></legend>
                        <div class="flex flex-wrap gap-4 text-sm">
                            <?php foreach ($staffRoles as $role): ?>
                                <label class="inline-flex items-center gap-2">
                                    <input type="checkbox" name="roles[]" value="<?= e($role) ?>" <?= in_array($role, $roles, true) ? 'checked' : '' ?>>
                                    <span data-i18n="auth.role_<?= e($role) ?>"><?= e(__('auth.role_' . $role)) ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <label class="flex items-center gap-2 text-sm">
                        <input type="checkbox" name="is_active" value="1" <?= !empty($u['is_active']) ? 'checked' : '' ?>>
                        <span data-i18n="auth.active"><?= e(__('auth.active')) ?></span>
                        —
                        <span data-i18n="<?= !empty($u['is_active']) ? 'common.yes' : 'common.no' ?>"><?= e(__(!empty($u['is_active']) ? 'common.yes' : 'common.no')) ?></span>
                    </label>
                    <p class="text-sm text-slate-600">
                        <span data-i18n="auth.last_login"><?= e(__('auth.last_login')) ?></span>:
                        <?= !empty($u['last_login_at']) ? e(format_date($u['last_login_at'], 'datetime')) : '—' ?>
                    </p>
                    <label class="block sm:col-span-2">
                        <span class="mb-1 block text-sm font-medium" data-i18n="auth.password_optional"><?= e(__('auth.password_optional')) ?></span>
                        <input type="password" name="password" class="form-input" minlength="8" autocomplete="new-password">
                    </label>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-primary" data-i18n="common.save"><?= e(__('common.save')) ?></button>
                </div>
            </form>
            <div class="flex flex-wrap gap-2 px-1 -mt-2 mb-2">
                <form method="post" action="/?route=admin/users/reset">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                    <button type="submit" class="btn btn-ghost" data-i18n="auth.send_reset"><?= e(__('auth.send_reset')) ?></button>
                </form>
                <form method="post" action="/?route=admin/users/force-password">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                    <button type="submit" class="btn btn-ghost" data-i18n="auth.force_password"><?= e(__('auth.force_password')) ?></button>
                </form>
                <?php if (!empty($u['must_change_password'])): ?>
                    <span class="text-sm text-amber-700 self-center" data-i18n="auth.must_change_flag"><?= e(__('auth.must_change_flag')) ?></span>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
</section>
