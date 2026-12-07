<?php

declare(strict_types=1);

/** @var string $mode */
/** @var array{ok: true, product_name: string, brand: string, model: string, item_number: string, serial_number: string}|null $equipment */
/** @var bool $duplicate */
/** @var string $code */
/** @var array<string, bool> $errors */
/** @var array<string, string> $old */
/** @var list<string> $origins */

$mode = $mode ?? 'missing';
$equipment = $equipment ?? null;
$duplicate = $duplicate ?? false;
$code = $code ?? '';
$errors = $errors ?? [];
$old = $old ?? [];
$origins = $origins ?? [];
$field = static function (string $key, string $fromEquipment = '') use ($old, $equipment): string {
    if (isset($old[$key]) && (string) $old[$key] !== '') {
        return (string) $old[$key];
    }
    if ($equipment !== null && $fromEquipment !== '' && isset($equipment[$fromEquipment])) {
        return (string) $equipment[$fromEquipment];
    }

    return '';
};
?>
<section class="space-y-6">
    <div class="page-head">
        <h1><?= e(__('equipment.open.title')) ?></h1>
        <?php if ($mode === 'form'): ?>
            <p><?= e(__('equipment.open.intro')) ?></p>
        <?php elseif ($mode === 'limited'): ?>
            <p role="alert"><?= e(__('equipment.open.rate_limited')) ?></p>
        <?php elseif ($mode === 'unavailable'): ?>
            <p><?= e(__('equipment.open.unavailable')) ?></p>
        <?php else: ?>
            <p role="status"><?= e(__('equipment.open.not_found')) ?></p>
        <?php endif; ?>
    </div>

    <?php if ($mode !== 'form'): ?>
        <p><a class="link" href="/?route=ticket/create"><?= e(__('equipment.open.title')) ?></a></p>
    <?php else: ?>
        <?php if ($errors !== []): ?>
            <div class="alert alert-error" role="alert">
                <?php foreach (array_keys($errors) as $key): ?>
                    <p><?= e(__((string) $key)) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($duplicate): ?>
            <div class="alert" role="status">
                <p><?= e(__('equipment.open.duplicate')) ?></p>
            </div>
        <?php endif; ?>

        <form method="post" action="/?route=ticket/store" class="card space-y-8 p-6">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="equipment_code" value="<?= e($code) ?>">
            <input type="hidden" name="opened_by_channel" value="end_customer">

            <fieldset class="space-y-4">
                <legend class="text-lg font-medium"><?= e(__('equipment.open.section_equipment')) ?></legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block sm:col-span-2">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.product_name')) ?></span>
                        <input name="product_name" required class="form-input" value="<?= e($field('product_name', 'product_name')) ?>" readonly>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.brand')) ?></span>
                        <input name="brand" required class="form-input" value="<?= e($field('brand', 'brand')) ?>" readonly>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.model')) ?></span>
                        <input name="model" required class="form-input" value="<?= e($field('model', 'model')) ?>" readonly>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.item_number')) ?></span>
                        <input name="item_number" class="form-input" value="<?= e($field('item_number', 'item_number')) ?>" readonly>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.serial_number')) ?></span>
                        <input name="serial_number" class="form-input font-mono" value="<?= e($field('serial_number', 'serial_number')) ?>" <?= $field('serial_number', 'serial_number') === '' ? '' : 'readonly' ?>>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.origin')) ?></span>
                        <select name="purchase_origin" class="form-input" required>
                            <option value=""><?= e(__('equipment.origin_empty')) ?></option>
                            <?php
                            $selectedOrigin = $field('purchase_origin', 'purchase_origin');
                            if ($selectedOrigin !== '' && !in_array($selectedOrigin, $origins, true)) {
                                $origins[] = $selectedOrigin;
                            }
                            foreach ($origins as $origin):
                            ?>
                                <option value="<?= e($origin) ?>" <?= $selectedOrigin === $origin ? 'selected' : '' ?>><?= e($origin) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.field.purchase_date')) ?></span>
                        <input type="date" name="purchase_date" class="form-input" value="<?= e($field('purchase_date', 'purchase_date')) ?>">
                    </label>
                </div>
            </fieldset>

            <fieldset class="space-y-4 border-t border-slate-100 pt-6">
                <legend class="text-lg font-medium"><?= e(__('equipment.open.section_you')) ?></legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block sm:col-span-2">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.company')) ?></span>
                        <input required name="company_name" autocomplete="organization" class="form-input" value="<?= e($field('company_name')) ?>">
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.contact')) ?></span>
                        <input required name="contact_person" autocomplete="name" class="form-input" value="<?= e($field('contact_person')) ?>">
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.email')) ?></span>
                        <input required type="email" name="email" autocomplete="email" class="form-input" value="<?= e($field('email')) ?>">
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.phone')) ?></span>
                        <input required name="phone" autocomplete="tel" inputmode="tel" class="form-input" value="<?= e($field('phone')) ?>" placeholder="<?= e(__('equipment.phone_hint')) ?>">
                    </label>
                    <label class="block sm:col-span-2">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.address')) ?></span>
                        <input required name="address" autocomplete="street-address" class="form-input" value="<?= e($field('address')) ?>">
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.city')) ?></span>
                        <input required name="city" autocomplete="address-level2" class="form-input" value="<?= e($field('city')) ?>">
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.address_state')) ?></span>
                        <input required name="state" autocomplete="address-level1" class="form-input" value="<?= e($field('state')) ?>">
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.zip')) ?></span>
                        <input required name="zip_code" autocomplete="postal-code" class="form-input" value="<?= e($field('zip_code')) ?>">
                    </label>
                </div>
            </fieldset>

            <label class="block">
                <span class="mb-1 block text-sm font-medium"><?= e(__('equipment.open.issue')) ?></span>
                <textarea required name="issue_description" rows="5" class="form-input" minlength="10"><?= e($field('issue_description')) ?></textarea>
            </label>

            <?php if ($duplicate): ?>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="confirm_duplicate" value="1" required>
                    <span><?= e(__('equipment.open.confirm_duplicate')) ?></span>
                </label>
            <?php endif; ?>

            <button type="submit" class="btn btn-primary"><?= e(__('equipment.open.submit')) ?></button>
        </form>
    <?php endif; ?>
</section>
