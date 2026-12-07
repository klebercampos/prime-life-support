<?php
declare(strict_types=1);

/** @var list<array<string, mixed>> $users */
/** @var array<string, bool> $errors */
/** @var mixed $flash */
/** @var ?array $authUser */

$users = $users ?? [];
$errors = $errors ?? [];
?>
<section class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="/?route=admin" class="link text-sm" data-i18n="common.back">Voltar</a>
            <h1 class="mt-1 text-2xl font-semibold" data-i18n="auth.users_title">Usuários da equipe</h1>
            <p class="mt-1 text-slate-600" data-i18n="auth.users_subtitle">Administradores e agentes autorizados do painel Prime Life Science.</p>
        </div>
    </div>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($flash): ?>
        <div class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" data-i18n="auth.success.saved">Usuário salvo com sucesso.</div>
    <?php endif; ?>

    <form method="post" action="/?route=admin/users/store" class="card-panel space-y-4">
        <h2 class="text-base font-semibold" data-i18n="auth.user_create">Novo usuário</h2>
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="auth.name">Nome</span>
                <input required name="name" class="form-input">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.email">E-mail</span>
                <input required type="email" name="email" class="form-input">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="auth.role">Perfil</span>
                <select name="role" class="form-input">
                    <option value="agent" data-i18n="auth.role_agent">Equipe Prime</option>
                    <option value="admin" data-i18n="auth.role_admin">Administrador Prime</option>
                    <option value="distributor" data-i18n="auth.role_distributor">Distribuidor</option>
                </select>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="auth.password">Senha</span>
                <input required type="password" name="password" minlength="8" class="form-input">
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
                    <th class="px-4 py-3" data-i18n="auth.name">Nome</th>
                    <th class="px-4 py-3" data-i18n="client.email">E-mail</th>
                    <th class="px-4 py-3" data-i18n="auth.role">Perfil</th>
                    <th class="px-4 py-3" data-i18n="auth.active">Ativo</th>
                    <th class="px-4 py-3" data-i18n="common.actions">Ações</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td class="px-4 py-3" colspan="5">
                            <form method="post" action="/?route=admin/users/update" class="grid gap-3 sm:grid-cols-5 sm:items-end">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <label class="block">
                                    <span class="sr-only" data-i18n="auth.name">Nome</span>
                                    <input name="name" value="<?= e((string) $u['name']) ?>" class="form-input" required>
                                </label>
                                <label class="block">
                                    <span class="sr-only" data-i18n="client.email">E-mail</span>
                                    <input type="email" name="email" value="<?= e((string) $u['email']) ?>" class="form-input" required>
                                </label>
                                <label class="block">
                                    <select name="role" class="form-input">
                                        <option value="agent" <?= $u['role'] === 'agent' ? 'selected' : '' ?> data-i18n="auth.role_agent"><?= e(__('auth.role_agent')) ?></option>
                                        <option value="admin" <?= $u['role'] === 'admin' ? 'selected' : '' ?> data-i18n="auth.role_admin"><?= e(__('auth.role_admin')) ?></option>
                                        <option value="distributor" <?= $u['role'] === 'distributor' ? 'selected' : '' ?> data-i18n="auth.role_distributor"><?= e(__('auth.role_distributor')) ?></option>
                                    </select>
                                </label>
                                <label class="flex items-center gap-2 text-sm px-1">
                                    <input type="checkbox" name="is_active" value="1" <?= !empty($u['is_active']) ? 'checked' : '' ?>>
                                    <span data-i18n="auth.active">Ativo</span>
                                </label>
                                <div class="flex flex-wrap gap-2">
                                    <input type="password" name="password" class="form-input" placeholder="Nova senha (opc.)" minlength="8" data-i18n="auth.password_optional" data-i18n-attr="placeholder">
                                    <button type="submit" class="btn btn-ghost" data-i18n="common.save">Salvar</button>
                                </div>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
