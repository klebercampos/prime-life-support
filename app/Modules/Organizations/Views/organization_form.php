<?php
declare(strict_types=1);

/** @var array<string, mixed> $old */
/** @var array<string, bool> $errors */
/** @var string $backHref */

$old = is_array($old ?? null) ? $old : [];
$errors = $errors ?? [];
$backHref = $backHref ?? '/?route=admin/organizations';
$val = static function (string $key, string $default = '') use ($old): string {
    return (string) ($old[$key] ?? $default);
};
?>
<section class="space-y-6">
    <div class="team-page-head">
        <a href="<?= e($backHref) ?>" class="link text-sm team-back" data-i18n="common.back"><?= e(__('common.back')) ?></a>
        <h1 class="mt-1 text-2xl font-semibold" data-i18n="org.create"><?= e(__('org.create')) ?></h1>
        <p class="mt-1 text-slate-600" data-i18n="org.create_hint"><?= e(__('org.create_hint')) ?></p>
    </div>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e(__($key)) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/?route=admin/organizations/store" class="card-panel space-y-4">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="is_active" value="1">
        <div class="grid gap-4 sm:grid-cols-2">
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium" data-i18n="org.name"><?= e(__('org.name')) ?></span>
                <input required name="name" class="form-input" value="<?= e($val('name')) ?>" autocomplete="organization">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="org.type"><?= e(__('org.type')) ?></span>
                <select name="type" class="form-input" required>
                    <?php foreach (\App\Modules\Organizations\Repositories\Organization::CREATABLE_TYPES as $t): ?>
                        <option value="<?= e($t) ?>" <?= $val('type', 'distributor') === $t ? 'selected' : '' ?> data-i18n="org.type.<?= e($t) ?>"><?= e(__('org.type.' . $t)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.account_number"><?= e(__('client.account_number')) ?></span>
                <input name="account_number" class="form-input" value="<?= e($val('account_number')) ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.email"><?= e(__('client.email')) ?></span>
                <input type="email" name="email" class="form-input" value="<?= e($val('email')) ?>" autocomplete="email">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.phone"><?= e(__('client.phone')) ?></span>
                <input name="phone" class="form-input" inputmode="tel" autocomplete="tel" value="<?= e($val('phone')) ?>">
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium" data-i18n="client.address"><?= e(__('client.address')) ?></span>
                <input name="address" class="form-input" value="<?= e($val('address')) ?>">
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium" data-i18n="org.notes"><?= e(__('org.notes')) ?></span>
                <textarea name="notes" rows="2" class="form-input"><?= e($val('notes')) ?></textarea>
            </label>
        </div>
        <button type="submit" class="btn btn-primary" data-i18n="common.save"><?= e(__('common.save')) ?></button>
    </form>
</section>
