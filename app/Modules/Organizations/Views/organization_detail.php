<?php
declare(strict_types=1);

/** @var array<string, mixed> $organization */
/** @var list<array<string, mixed>> $contacts */
/** @var list<array<string, mixed>> $members */
/** @var list<array<string, mixed>> $users */
/** @var array<string, bool> $errors */
/** @var mixed $flash */

$organization = $organization ?? [];
$contacts = $contacts ?? [];
$members = $members ?? [];
$users = $users ?? [];
$errors = $errors ?? [];
?>
<section class="space-y-6">
    <div>
        <a href="/?route=admin/organizations" class="link text-sm" data-i18n="common.back">Voltar</a>
        <h1 class="mt-1 text-2xl font-semibold"><?= e((string) $organization['name']) ?></h1>
        <p class="mt-1 text-slate-600">
            <span data-i18n="org.type.<?= e((string) $organization['type']) ?>"><?= e(__('org.type.' . (string) $organization['type'])) ?></span>
        </p>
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

    <form method="post" action="/?route=admin/organizations/update" class="card-panel space-y-4">
        <h2 class="text-base font-semibold" data-i18n="org.edit">Editar organização</h2>
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="organization_id" value="<?= (int) $organization['id'] ?>">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium" data-i18n="org.name">Nome</span>
                <input required name="name" class="form-input" value="<?= e((string) $organization['name']) ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="org.type">Tipo</span>
                <select name="type" class="form-input" required>
                    <?php foreach (\App\Models\Organization::TYPES as $t): ?>
                        <option value="<?= e($t) ?>" <?= $organization['type'] === $t ? 'selected' : '' ?> data-i18n="org.type.<?= e($t) ?>"><?= e(__('org.type.' . $t)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.account_number">Account Number</span>
                <input name="account_number" class="form-input" value="<?= e((string) ($organization['account_number'] ?? '')) ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.email">E-mail</span>
                <input type="email" name="email" class="form-input" value="<?= e((string) ($organization['email'] ?? '')) ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.phone">Telefone</span>
                <input name="phone" class="form-input" inputmode="tel" autocomplete="tel" placeholder="+55 11 99999-9999" data-i18n="client.phone_placeholder" data-i18n-attr="placeholder" value="<?= e((string) ($organization['phone'] ?? '')) ?>">
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.address">Endereço</span>
                <input name="address" class="form-input" value="<?= e((string) ($organization['address'] ?? '')) ?>">
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium" data-i18n="rma.comments">Comments</span>
                <textarea name="notes" rows="2" class="form-input"><?= e((string) ($organization['notes'] ?? '')) ?></textarea>
            </label>
        </div>
        <label class="flex items-center gap-2 text-sm">
            <input type="checkbox" name="is_active" value="1" <?= !empty($organization['is_active']) ? 'checked' : '' ?>>
            <span data-i18n="auth.active">Ativo</span>
        </label>
        <button type="submit" class="btn btn-primary" data-i18n="common.save">Salvar</button>
    </form>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card-panel space-y-4">
            <h2 class="text-base font-semibold" data-i18n="org.contacts">Contatos</h2>
            <ul class="space-y-2 text-sm">
                <?php if ($contacts === []): ?>
                    <li class="text-slate-500" data-i18n="org.contacts_empty">Nenhum contato cadastrado.</li>
                <?php else: ?>
                    <?php foreach ($contacts as $c): ?>
                        <li class="rounded border border-slate-100 px-3 py-2">
                            <strong><?= e((string) $c['name']) ?></strong>
                            <?php if (!empty($c['is_primary'])): ?><span class="text-xs text-sky-700" data-i18n="org.primary">Principal</span><?php endif; ?>
                            <div class="text-slate-500"><?= e((string) ($c['email'] ?: '—')) ?> · <?= e(($c['phone'] ?? '') !== '' ? format_phone((string) $c['phone']) : '—') ?></div>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
            <form method="post" action="/?route=admin/organizations/contact" class="space-y-3 border-t border-slate-100 pt-4">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="organization_id" value="<?= (int) $organization['id'] ?>">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="auth.name">Nome</span>
                    <input required name="name" class="form-input">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="client.email">E-mail</span>
                    <input type="email" name="email" class="form-input">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="client.phone">Telefone</span>
                    <input name="phone" class="form-input" inputmode="tel" autocomplete="tel" placeholder="+55 11 99999-9999" data-i18n="client.phone_placeholder" data-i18n-attr="placeholder">
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="is_primary" value="1">
                    <span data-i18n="org.primary">Principal</span>
                </label>
                <button type="submit" class="btn btn-ghost" data-i18n="org.add_contact">Adicionar contato</button>
            </form>
        </section>

        <section class="card-panel space-y-4">
            <h2 class="text-base font-semibold" data-i18n="org.members">Usuários vinculados</h2>
            <ul class="space-y-2 text-sm">
                <?php if ($members === []): ?>
                    <li class="text-slate-500" data-i18n="org.members_empty">Nenhum usuário vinculado.</li>
                <?php else: ?>
                    <?php foreach ($members as $m): ?>
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded border border-slate-100 px-3 py-2">
                            <span><?= e((string) $m['user_name']) ?> · <?= e((string) $m['user_email']) ?> (<?= e((string) $m['member_role']) ?>)</span>
                            <form method="post" action="/?route=admin/organizations/detach-user">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="organization_id" value="<?= (int) $organization['id'] ?>">
                                <input type="hidden" name="user_id" value="<?= (int) $m['user_id'] ?>">
                                <button type="submit" class="link text-sm" data-i18n="org.detach">Desvincular</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
            <form method="post" action="/?route=admin/organizations/attach-user" class="space-y-3 border-t border-slate-100 pt-4">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="organization_id" value="<?= (int) $organization['id'] ?>">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="nav.users">Usuários</span>
                    <select name="user_id" class="form-input" required>
                        <option value="">—</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u['id'] ?>"><?= e((string) $u['name']) ?> (<?= e((string) $u['email']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="auth.role">Perfil</span>
                    <input name="member_role" class="form-input" value="member">
                </label>
                <button type="submit" class="btn btn-ghost" data-i18n="org.attach">Vincular usuário</button>
            </form>
        </section>
    </div>
</section>
