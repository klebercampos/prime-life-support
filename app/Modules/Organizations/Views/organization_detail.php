<?php
declare(strict_types=1);

/** @var array<string, mixed> $organization */
/** @var list<array<string, mixed>> $contacts */
/** @var list<array<string, mixed>> $members */
/** @var list<array<string, mixed>> $users */
/** @var int $openTickets */
/** @var array<string, bool> $errors */
/** @var mixed $flash */
/** @var string $backHref */

$organization = $organization ?? [];
$contacts = $contacts ?? [];
$members = $members ?? [];
$users = $users ?? [];
$openTickets = (int) ($openTickets ?? 0);
$errors = $errors ?? [];
$backHref = $backHref ?? '/?route=admin/organizations';
$isPrime = (string) ($organization['type'] ?? '') === \App\Modules\Organizations\Repositories\Organization::TYPE_PRIME;
$isDistributor = (string) ($organization['type'] ?? '') === \App\Modules\Organizations\Repositories\Organization::TYPE_DISTRIBUTOR;
$isActive = !empty($organization['is_active']);
?>
<section class="space-y-6">
    <div class="team-page-head">
        <a href="<?= e($backHref) ?>" class="link text-sm team-back" data-i18n="common.back"><?= e(__('common.back')) ?></a>
        <h1 class="mt-1 text-2xl font-semibold"><?= e((string) $organization['name']) ?></h1>
        <p class="mt-1 text-slate-600">
            <span data-i18n="org.type.<?= e((string) $organization['type']) ?>"><?= e(__('org.type.' . (string) $organization['type'])) ?></span>
            ·
            <span data-i18n="<?= $isActive ? 'common.yes' : 'common.no' ?>"><?= e(__($isActive ? 'common.yes' : 'common.no')) ?></span>
        </p>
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

    <?php if (!$isPrime): ?>
        <div class="card-panel flex flex-wrap items-center justify-between gap-3">
            <div class="text-sm text-slate-600">
                <?php if ($openTickets > 0): ?>
                    <p data-i18n="org.open_tickets_hint"><?= e(__('org.open_tickets_hint', ['count' => (string) $openTickets])) ?></p>
                <?php else: ?>
                    <p data-i18n="org.deactivate_hint"><?= e(__('org.deactivate_hint')) ?></p>
                <?php endif; ?>
            </div>
            <?php if ($isActive): ?>
                <form method="post" action="/?route=admin/organizations/deactivate">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="organization_id" value="<?= (int) $organization['id'] ?>">
                    <button type="submit" class="btn btn-ghost" <?= $openTickets > 0 ? 'disabled' : '' ?> data-i18n="org.deactivate"><?= e(__('org.deactivate')) ?></button>
                </form>
            <?php else: ?>
                <form method="post" action="/?route=admin/organizations/activate">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="organization_id" value="<?= (int) $organization['id'] ?>">
                    <button type="submit" class="btn btn-primary" data-i18n="org.activate"><?= e(__('org.activate')) ?></button>
                </form>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/?route=admin/organizations/update" class="card-panel space-y-4">
        <h2 class="text-base font-semibold" data-i18n="org.edit"><?= e(__('org.edit')) ?></h2>
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="organization_id" value="<?= (int) $organization['id'] ?>">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium" data-i18n="org.name"><?= e(__('org.name')) ?></span>
                <input required name="name" class="form-input" value="<?= e((string) $organization['name']) ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="org.type"><?= e(__('org.type')) ?></span>
                <?php if ($isPrime): ?>
                    <input type="hidden" name="type" value="prime">
                    <input class="form-input" value="<?= e(__('org.type.prime')) ?>" disabled>
                <?php else: ?>
                    <select name="type" class="form-input" required>
                        <?php foreach (\App\Modules\Organizations\Repositories\Organization::CREATABLE_TYPES as $t): ?>
                            <option value="<?= e($t) ?>" <?= $organization['type'] === $t ? 'selected' : '' ?> data-i18n="org.type.<?= e($t) ?>"><?= e(__('org.type.' . $t)) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.account_number"><?= e(__('client.account_number')) ?></span>
                <input name="account_number" class="form-input" value="<?= e((string) ($organization['account_number'] ?? '')) ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.email"><?= e(__('client.email')) ?></span>
                <input type="email" name="email" class="form-input" value="<?= e((string) ($organization['email'] ?? '')) ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.phone"><?= e(__('client.phone')) ?></span>
                <input name="phone" class="form-input" inputmode="tel" autocomplete="tel" value="<?= e((string) ($organization['phone'] ?? '')) ?>">
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.address"><?= e(__('client.address')) ?></span>
                <input name="address" class="form-input" value="<?= e((string) ($organization['address'] ?? '')) ?>">
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium" data-i18n="org.notes"><?= e(__('org.notes')) ?></span>
                <textarea name="notes" rows="2" class="form-input"><?= e((string) ($organization['notes'] ?? '')) ?></textarea>
            </label>
        </div>
        <button type="submit" class="btn btn-primary" data-i18n="common.save"><?= e(__('common.save')) ?></button>
    </form>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="card-panel space-y-4">
            <h2 class="text-base font-semibold" data-i18n="org.contacts"><?= e(__('org.contacts')) ?></h2>
            <?php if ($isDistributor): ?>
                <p class="text-sm text-slate-600" data-i18n="org.distributor_primary_hint"><?= e(__('org.distributor_primary_hint')) ?></p>
            <?php endif; ?>
            <ul class="space-y-2 text-sm">
                <?php if ($contacts === []): ?>
                    <li class="text-slate-500" data-i18n="org.contacts_empty"><?= e(__('org.contacts_empty')) ?></li>
                <?php else: ?>
                    <?php foreach ($contacts as $c): ?>
                        <li class="rounded border border-slate-100 px-3 py-2">
                            <strong><?= e((string) $c['name']) ?></strong>
                            <?php if (!empty($c['is_primary'])): ?><span class="text-xs text-sky-700" data-i18n="org.primary"><?= e(__('org.primary')) ?></span><?php endif; ?>
                            <?php if (($c['job_title'] ?? '') !== ''): ?>
                                <div class="text-slate-500"><?= e((string) $c['job_title']) ?></div>
                            <?php endif; ?>
                            <div class="text-slate-500"><?= e((string) ($c['email'] ?: '—')) ?> · <?= e(($c['phone'] ?? '') !== '' ? format_phone((string) $c['phone']) : '—') ?></div>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
            <form method="post" action="/?route=admin/organizations/contact" class="space-y-3 border-t border-slate-100 pt-4">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="organization_id" value="<?= (int) $organization['id'] ?>">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="auth.name"><?= e(__('auth.name')) ?></span>
                    <input required name="name" class="form-input">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="client.email"><?= e(__('client.email')) ?></span>
                    <input type="email" name="email" class="form-input" <?= $isDistributor ? '' : '' ?>>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="client.phone"><?= e(__('client.phone')) ?></span>
                    <input name="phone" class="form-input" inputmode="tel" autocomplete="tel">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="org.job_title"><?= e(__('org.job_title')) ?></span>
                    <input name="job_title" class="form-input">
                </label>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="is_primary" value="1">
                    <span data-i18n="org.primary"><?= e(__('org.primary')) ?></span>
                </label>
                <button type="submit" class="btn btn-ghost" data-i18n="org.add_contact"><?= e(__('org.add_contact')) ?></button>
            </form>
        </section>

        <section class="card-panel space-y-4">
            <h2 class="text-base font-semibold" data-i18n="org.members"><?= e(__('org.members')) ?></h2>
            <ul class="space-y-2 text-sm">
                <?php if ($members === []): ?>
                    <li class="text-slate-500" data-i18n="org.members_empty"><?= e(__('org.members_empty')) ?></li>
                <?php else: ?>
                    <?php foreach ($members as $m): ?>
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded border border-slate-100 px-3 py-2">
                            <span><?= e((string) $m['user_name']) ?> · <?= e((string) $m['user_email']) ?> (<?= e((string) $m['member_role']) ?>)</span>
                            <form method="post" action="/?route=admin/organizations/detach-user">
                                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="organization_id" value="<?= (int) $organization['id'] ?>">
                                <input type="hidden" name="user_id" value="<?= (int) $m['user_id'] ?>">
                                <button type="submit" class="link text-sm" data-i18n="org.detach"><?= e(__('org.detach')) ?></button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
            <form method="post" action="/?route=admin/organizations/attach-user" class="space-y-3 border-t border-slate-100 pt-4">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="organization_id" value="<?= (int) $organization['id'] ?>">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="nav.users"><?= e(__('nav.users')) ?></span>
                    <select name="user_id" class="form-input" required>
                        <option value="">—</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int) $u['id'] ?>"><?= e((string) $u['name']) ?> (<?= e((string) $u['email']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="auth.role"><?= e(__('auth.role')) ?></span>
                    <input name="member_role" class="form-input" value="member">
                </label>
                <button type="submit" class="btn btn-ghost" data-i18n="org.attach"><?= e(__('org.attach')) ?></button>
            </form>
        </section>
    </div>
</section>
