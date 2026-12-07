<?php

declare(strict_types=1);

use App\Modules\Portal\Services\PortalForm;

/** @var array<string, bool> $errors */
/** @var array<string, string> $old */
/** @var list<string> $origins */
/** @var array<string, string>|null $prefill */
/** @var string $qrNotice */
/** @var string $token */
/** @var int $openStep */
/** @var bool $askDuplicate */
/** @var string $focus */

$errors = $errors ?? [];
$old = $old ?? [];
$origins = $origins ?? [];
$prefill = $prefill ?? null;
$qrNotice = $qrNotice ?? '';
$token = $token ?? '';
$openStep = $openStep ?? 1;
$askDuplicate = $askDuplicate ?? isset($errors['portal.duplicate.question']);
$focus = $focus ?? '';

$field = static function (string $key, string $fromPrefill = '') use ($old, $prefill): string {
    if (array_key_exists($key, $old) && (string) $old[$key] !== '') {
        return (string) $old[$key];
    }
    if ($prefill !== null && $fromPrefill !== '' && isset($prefill[$fromPrefill])) {
        return (string) $prefill[$fromPrefill];
    }

    return '';
};
$channel = $old['opened_by_channel'] ?? 'end_customer';
if (!in_array($channel, PortalForm::CHANNELS, true)) {
    $channel = 'end_customer';
}
$country = $old['phone_country'] ?? '+55';
if (!in_array($country, PortalForm::COUNTRIES, true)) {
    $country = '+55';
}
$mark = static function (string $id) use ($focus): string {
    return $focus === $id ? ' aria-invalid="true"' : '';
};
?>
<section class="space-y-6 portal-form">
    <div class="page-head">
        <p class="kicker"><?= e(__('brand.support')) ?></p>
        <h1><?= e(__('nav.new_ticket')) ?></h1>
        <p><?= e(__('client.create_subtitle')) ?></p>
    </div>

    <ol class="portal-steps" aria-label="<?= e(__('portal.step.contact')) ?>">
        <?php foreach ([1 => 'portal.step.contact', 2 => 'portal.step.equipment', 3 => 'portal.step.problem'] as $number => $key): ?>
            <li <?= $openStep === $number ? 'aria-current="step"' : '' ?>><?= e((string) $number) ?>. <?= e(__($key)) ?></li>
        <?php endforeach; ?>
    </ol>

    <?php if ($qrNotice !== ''): ?>
        <p class="alert" role="status"><?= e(__($qrNotice)) ?></p>
    <?php elseif ($prefill !== null): ?>
        <p class="alert alert-success" role="status"><?= e(__('portal.qr.ready')) ?></p>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert" id="portal-errors">
            <?php foreach ($errors as $key => $on): ?>
                <?php if ($key === 'portal.focus' || !$on) { continue; } ?>
                <p><?= e(__((string) $key)) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/?route=ticket/store" enctype="multipart/form-data" class="card space-y-8 p-6" id="portal-open" data-open-step="<?= e((string) $openStep) ?>" data-duplicate-url="/?route=ticket/duplicate">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="portal_token" value="<?= e($token) ?>">
        <input type="hidden" name="equipment_code" value="<?= e($field('equipment_code', 'equipment_code')) ?>">
        <input type="hidden" name="confirm_duplicate" value="<?= e($old['confirm_duplicate'] ?? '') ?>" data-confirm-duplicate>
        <div class="portal-hp" aria-hidden="true">
            <label><?= e(__('portal.website')) ?> <input type="text" name="website" tabindex="-1" autocomplete="off" value=""></label>
        </div>

        <fieldset data-portal-step="1" class="space-y-4">
            <legend class="text-lg font-medium"><?= e(__('portal.step.contact')) ?></legend>
            <label class="block">
                <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.channel.label')) ?></span>
                <select name="opened_by_channel" class="form-input" required>
                    <?php foreach (PortalForm::CHANNELS as $value): ?>
                        <option value="<?= e($value) ?>" <?= $channel === $value ? 'selected' : '' ?>><?= e(__('portal.channel.' . $value)) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium req" id="label-company"><?= e(__('portal.company')) ?></span>
                <input id="company_name" name="company_name" required class="form-input" autocomplete="organization" value="<?= e($field('company_name')) ?>" aria-labelledby="label-company"<?= $mark('company_name') ?>>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.contact')) ?></span>
                <input id="contact_person" name="contact_person" required class="form-input" autocomplete="name" value="<?= e($field('contact_person')) ?>"<?= $mark('contact_person') ?>>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.email')) ?></span>
                <input id="email" type="email" name="email" required class="form-input" autocomplete="email" inputmode="email" value="<?= e($field('email')) ?>"<?= $mark('email') ?>>
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.phone.country')) ?></span>
                    <select name="phone_country" class="form-input" required autocomplete="tel-country-code">
                        <?php foreach (PortalForm::COUNTRIES as $code): ?>
                            <option value="<?= e($code) ?>" <?= $country === $code ? 'selected' : '' ?>><?= e(__(PortalForm::countryKey($code))) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.phone')) ?></span>
                    <input id="phone_national" name="phone_national" required class="form-input" autocomplete="tel-national" inputmode="tel" value="<?= e($field('phone_national')) ?>"<?= $mark('phone_national') ?>>
                </label>
            </div>
            <button type="button" class="btn btn-primary" data-step-next><?= e(__('portal.step.next')) ?></button>
        </fieldset>

        <fieldset data-portal-step="2" class="space-y-4">
            <legend class="text-lg font-medium"><?= e(__('portal.step.equipment')) ?></legend>
            <label class="block">
                <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.product_name')) ?></span>
                <input id="product_name" name="product_name" required class="form-input" value="<?= e($field('product_name', 'product_name')) ?>"<?= $mark('product_name') ?>>
            </label>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.brand')) ?></span>
                    <input id="brand" name="brand" required class="form-input" value="<?= e($field('brand', 'brand')) ?>"<?= $mark('brand') ?>>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.model')) ?></span>
                    <input id="model" name="model" required class="form-input" value="<?= e($field('model', 'model')) ?>"<?= $mark('model') ?>>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium"><?= e(__('portal.item_number')) ?></span>
                    <input id="item_number" name="item_number" class="form-input" value="<?= e($field('item_number', 'item_number')) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.serial_number')) ?></span>
                    <input id="serial_number" name="serial_number" required class="form-input" value="<?= e($field('serial_number', 'serial_number')) ?>"<?= $mark('serial_number') ?>>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium"><?= e(__('portal.purchase_date')) ?></span>
                    <input id="purchase_date" type="date" name="purchase_date" class="form-input" value="<?= e($field('purchase_date')) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.purchase_origin')) ?></span>
                    <select id="purchase_origin" name="purchase_origin" class="form-input" required<?= $mark('purchase_origin') ?>>
                        <option value=""><?= e(__('portal.origin.empty')) ?></option>
                        <?php foreach ($origins as $origin): ?>
                            <option value="<?= e($origin) ?>" <?= $field('purchase_origin') === $origin ? 'selected' : '' ?>><?= e($origin) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <div class="alert" role="dialog" aria-modal="true" data-duplicate-dialog <?= $askDuplicate ? '' : 'hidden' ?>>
                <p><?= e(__('portal.duplicate.question')) ?></p>
                <div class="mt-3 flex flex-wrap gap-3">
                    <button type="button" class="btn btn-primary" data-duplicate-continue><?= e(__('portal.duplicate.continue')) ?></button>
                    <button type="button" class="btn btn-ghost" data-duplicate-back><?= e(__('portal.duplicate.back')) ?></button>
                </div>
            </div>
            <?php if ($askDuplicate): ?>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="confirm_duplicate" value="1" <?= ($old['confirm_duplicate'] ?? '') === '1' ? 'checked' : '' ?>>
                    <span><?= e(__('portal.duplicate.confirm')) ?></span>
                </label>
            <?php endif; ?>

            <div class="flex flex-wrap gap-3">
                <button type="button" class="btn btn-ghost" data-step-back><?= e(__('portal.step.back')) ?></button>
                <button type="button" class="btn btn-primary" data-step-next><?= e(__('portal.step.next')) ?></button>
            </div>
        </fieldset>

        <fieldset data-portal-step="3" class="space-y-4">
            <legend class="text-lg font-medium"><?= e(__('portal.step.problem')) ?></legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.category')) ?></span>
                    <select id="category" name="category" class="form-input" required<?= $mark('category') ?>>
                        <option value=""><?= e(__('portal.origin.empty')) ?></option>
                        <?php foreach (PortalForm::CATEGORIES as $value): ?>
                            <option value="<?= e($value) ?>" <?= $field('category') === $value ? 'selected' : '' ?>><?= e(__('portal.category.' . $value)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.urgency')) ?></span>
                    <select id="urgency" name="urgency" class="form-input" required<?= $mark('urgency') ?>>
                        <?php foreach (PortalForm::URGENCIES as $value): ?>
                            <option value="<?= e($value) ?>" <?= ($field('urgency') !== '' ? $field('urgency') : 'normal') === $value ? 'selected' : '' ?>><?= e(__('portal.urgency.' . $value)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
            <label class="block">
                <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.issue')) ?></span>
                <textarea id="issue_description" name="issue_description" required class="form-input" rows="5" minlength="10"<?= $mark('issue_description') ?>><?= e($field('issue_description')) ?></textarea>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium"><?= e(__('portal.attachments')) ?></span>
                <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/jpeg,image/png,image/gif,image/webp,application/pdf" class="form-input">
                <span class="mt-1 block text-xs"><?= e(__('portal.attachments_hint')) ?></span>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium"><?= e(__('portal.colleagues')) ?></span>
                <textarea name="also_notify" class="form-input" rows="3" autocomplete="off"><?= e($field('also_notify')) ?></textarea>
                <span class="mt-1 block text-xs"><?= e(__('portal.colleagues_hint')) ?></span>
            </label>
            <label class="flex items-start gap-2 text-sm">
                <input id="privacy_ok" type="checkbox" name="privacy_ok" value="1" required <?= ($old['privacy_ok'] ?? '') === '1' ? 'checked' : '' ?><?= $mark('privacy_ok') ?>>
                <span><?= e(__('portal.privacy')) ?> <a class="link" href="/?route=ticket/privacy"><?= e(__('portal.privacy_link')) ?></a></span>
            </label>
            <div class="flex flex-wrap gap-3">
                <button type="button" class="btn btn-ghost" data-step-back><?= e(__('portal.step.back')) ?></button>
                <button type="submit" class="btn btn-primary" data-submit><?= e(__('portal.submit')) ?></button>
            </div>
        </fieldset>
    </form>
</section>
<script src="/js/portal-open.js"></script>
