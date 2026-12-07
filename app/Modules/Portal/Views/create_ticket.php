<?php
declare(strict_types=1);

/** @var array<string, bool> $errors */
/** @var array<string, string> $old */
/** @var list<string> $origins */

$errors = $errors ?? [];
$old = $old ?? [];
$origins = $origins ?? \App\Models\Product::PURCHASE_ORIGINS;
$val = static fn(string $key): string => e($old[$key] ?? '');
?>
<section class="space-y-6">
    <div class="page-head">
        <p class="kicker" data-i18n="brand.support">Suporte &amp; RMA</p>
        <h1 data-i18n="client.create_title">Abrir Chamado de Suporte</h1>
        <p data-i18n="client.create_subtitle">Preencha seus dados, do equipamento e descreva o problema.</p>
    </div>

    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/?route=ticket/store" enctype="multipart/form-data" class="card space-y-8 p-6 md:p-8">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

        <fieldset class="space-y-4">
            <legend class="text-lg font-medium text-slate-900" data-i18n="client.section.channel">Quem está abrindo o chamado</legend>
            <label class="block max-w-md">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.opened_by_channel">Canal de abertura</span>
                <select name="opened_by_channel" class="form-input" required>
                    <?php
                    $channel = $old['opened_by_channel'] ?? 'end_customer';
                    $channels = [
                        'end_customer' => 'Cliente final',
                        'distributor' => 'Distribuidor',
                        'prime' => 'Equipe Prime',
                    ];
                    foreach ($channels as $value => $label):
                    ?>
                        <option value="<?= e($value) ?>" <?= $channel === $value ? 'selected' : '' ?> data-i18n="client.channel.<?= e($value) ?>"><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </fieldset>

        <fieldset class="space-y-4 border-t border-slate-100 pt-6">
            <legend class="text-lg font-medium text-slate-900" data-i18n="client.section.customer">Dados do Cliente</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.company_name">Instituição / Empresa</span>
                    <input required name="company_name" value="<?= $val('company_name') ?>" class="form-input" autocomplete="organization">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.account_number">Account Number</span>
                    <input name="account_number" value="<?= $val('account_number') ?>" class="form-input">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.contact_person">Nome do solicitante</span>
                    <input required name="contact_person" value="<?= $val('contact_person') ?>" class="form-input" autocomplete="name">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.email">E-mail</span>
                    <input required type="email" name="email" value="<?= $val('email') ?>" class="form-input" autocomplete="email">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.phone">Telefone</span>
                    <input required name="phone" value="<?= $val('phone') ?>" class="form-input" autocomplete="tel">
                </label>
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.address">Endereço</span>
                    <input required name="address" value="<?= $val('address') ?>" class="form-input" autocomplete="street-address">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.city">Cidade</span>
                    <input required name="city" value="<?= $val('city') ?>" class="form-input" autocomplete="address-level2">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.state">Estado</span>
                    <input required name="state" value="<?= $val('state') ?>" class="form-input" autocomplete="address-level1">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.zip_code">CEP / Zip Code</span>
                    <input required name="zip_code" value="<?= $val('zip_code') ?>" class="form-input" autocomplete="postal-code">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.fax">Fax</span>
                    <input name="fax" value="<?= $val('fax') ?>" class="form-input">
                </label>
            </div>
        </fieldset>

        <fieldset class="space-y-4 border-t border-slate-100 pt-6">
            <legend class="text-lg font-medium text-slate-900" data-i18n="client.section.product">Dados do Equipamento</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.product_name">Nome do produto</span>
                    <input required name="product_name" value="<?= $val('product_name') ?>" class="form-input">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.brand">Marca</span>
                    <input required name="brand" value="<?= $val('brand') ?>" class="form-input">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.model">Modelo</span>
                    <input required name="model" value="<?= $val('model') ?>" class="form-input">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.item_number">Item Number</span>
                    <input name="item_number" value="<?= $val('item_number') ?>" class="form-input">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.serial_number">Número de série</span>
                    <input required name="serial_number" value="<?= $val('serial_number') ?>" class="form-input">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.purchase_date">Data da compra</span>
                    <input type="date" name="purchase_date" value="<?= $val('purchase_date') ?>" class="form-input">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.purchase_origin">Origem da compra</span>
                    <select required name="purchase_origin" class="form-input">
                        <option value="">—</option>
                        <?php foreach ($origins as $origin): ?>
                            <?php
                            $i18nKey = match ($origin) {
                                'Nikon' => 'client.origin.nikon',
                                'Biolab' => 'client.origin.biolab',
                                'Nexcope' => 'client.origin.nexcope',
                                'Prime Life Science' => 'client.origin.prime',
                                default => 'client.origin.other',
                            };
                            $selected = ($old['purchase_origin'] ?? '') === $origin ? 'selected' : '';
                            ?>
                            <option value="<?= e($origin) ?>" <?= $selected ?> data-i18n="<?= e($i18nKey) ?>"><?= e($origin) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>
        </fieldset>

        <fieldset class="space-y-4 border-t border-slate-100 pt-6">
            <legend class="text-lg font-medium text-slate-900" data-i18n="client.section.issue">Descrição do Problema</legend>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.issue_description">Descreva o problema</span>
                <textarea required name="issue_description" rows="5" class="form-input" minlength="10"><?= $val('issue_description') ?></textarea>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.attachments">Anexos (fotos / PDF)</span>
                <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/*,application/pdf" class="form-input">
                <span class="mt-1 block text-xs text-slate-500" data-i18n="client.attachments_hint">Até 5 arquivos · máx. 5 MB cada · JPG, PNG, GIF, WEBP ou PDF</span>
            </label>
        </fieldset>

        <div class="flex flex-wrap gap-3 border-t border-slate-100 pt-6">
            <button type="submit" class="btn btn-primary" data-i18n="common.submit">Enviar</button>
            <a href="/?route=ticket/track" class="btn btn-ghost" data-i18n="nav.track_ticket">Acompanhar Chamado</a>
        </div>
    </form>
</section>
