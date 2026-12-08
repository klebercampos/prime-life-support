<?php
declare(strict_types=1);

/** @var array<string, mixed> $rma */
/** @var list<array<string, mixed>> $items */
/** @var list<array<string, mixed>> $versions */
/** @var array<int, string> $reasonCodes */
/** @var list<string> $statuses */
/** @var array<string, mixed> $company */
/** @var mixed $flash */
/** @var array<string, bool> $errors */
/** @var bool $previewMode */
/** @var bool $canEditFinance */

$rma = $rma ?? [];
$items = $items ?? [];
$versions = $versions ?? [];
$reasonCodes = $reasonCodes ?? \App\Models\Rma::REASON_CODES;
$statuses = $statuses ?? \App\Models\Rma::STATUSES;
$company = $company ?? [];
$errors = $errors ?? [];
$previewMode = !empty($previewMode);
$canEditFinance = !empty($canEditFinance);
$defaultReturnAddress = trim((string) ($company['address'] ?? ''));
if ($defaultReturnAddress === '') {
    $defaultReturnAddress = '5550 Glades Rd, Boca Raton, FL 33431, Suite 300';
}
$defaultReturnAttention = trim((string) ($company['attention'] ?? ''));
if ($defaultReturnAttention === '') {
    $defaultReturnAttention = 'Decio Júnior';
}
$defaultReturnPhone = trim((string) ($company['phone'] ?? ''));
if ($defaultReturnPhone === '') {
    $defaultReturnPhone = '346 6260672';
}
$reasonCodesInUse = [];

if ($items === []) {
    $description = trim((string) ($rma['product_name'] ?? ''));
    if (!empty($rma['brand']) || !empty($rma['model'])) {
        $description .= ' (' . trim(($rma['brand'] ?? '') . ' ' . ($rma['model'] ?? '')) . ')';
    }
    $items = [[
        'quantity' => (int) ($rma['quantity'] ?? 1),
        'item_number' => $rma['item_number'] ?? null,
        'description' => $description,
        'po_number' => $rma['po_number'] ?? null,
        'serial_number' => $rma['serial_number'] ?? null,
        'reason_code' => (int) ($rma['reason_code'] ?? 0),
        'action_required' => $rma['action_required'] ?? 'Repair',
        'replacement_serial_number' => null,
    ]];
}
foreach ($items as $it) {
    $reasonCodesInUse[(int) ($it['reason_code'] ?? 0)] = true;
}
?>
<section class="space-y-4">
    <div class="no-print flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-3">
            <a href="/?route=admin/ticket&amp;id=<?= (int) $rma['ticket_id'] ?>" class="link text-sm" data-i18n="common.back">Voltar</a>
            <?php if (!$previewMode): ?>
                <a href="/?route=rma/create&amp;ticket_id=<?= (int) $rma['ticket_id'] ?>" class="link text-sm" data-i18n="admin.generate_rma">Gerar RMA</a>
            <?php endif; ?>
        </div>
        <?php if (!$previewMode): ?>
            <button type="button" onclick="window.print()" class="btn btn-primary" data-i18n="rma.print">Imprimir / Salvar PDF</button>
        <?php endif; ?>
    </div>
    <?php if ($previewMode): ?>
        <form method="post" action="/?route=rma/store" class="no-print card p-4 flex flex-wrap gap-3">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="ticket_id" value="<?= (int) $rma['ticket_id'] ?>">
            <p class="text-sm">Pré-visualização do documento. Revise e confirme a emissão.</p>
            <button type="button" onclick="window.history.back()" class="btn btn-ghost">Editar</button>
            <button type="submit" class="btn btn-accent">Confirmar e emitir</button>
        </form>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="no-print alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($flash): ?>
        <div class="no-print alert alert-success" data-i18n="admin.success.generic">OK</div>
    <?php endif; ?>

    <article class="rma-doc" id="rma-document">
        <header class="rma-doc__header">
            <div class="rma-doc__brand">
                <img src="/assets/img/prime-life-science-logo.png" alt="Prime Life Science Corp." class="rma-doc__logo" width="674" height="261">
                <h1 data-i18n="brand.name">Prime Life Science Corp.</h1>
                <p class="rma-doc__website">www.primelifescience.com</p>
                <p class="rma-doc__title" data-i18n="rma.title">Return Merchandise Authorization</p>
                <p class="rma-doc__rev">REV-01<?php if (!empty($rma['version']) && (int) $rma['version'] > 1): ?> · v<?= (int) $rma['version'] ?><?php endif; ?></p>
            </div>
            <div class="rma-doc__contacts">
                <p><span data-i18n="client.email">E-mail</span>: support@primelifescience.com</p>
                <p><span data-i18n="rma.attention">Attention</span>: <?= e((string) ($rma['attention_to'] ?: $defaultReturnAttention)) ?></p>
                <p><span data-i18n="client.phone">Phone</span>: <?= e(format_phone($defaultReturnPhone)) ?></p>
            </div>
        </header>

        <p class="rma-doc__steps">
            <strong data-i18n="rma.steps_label">RMA Steps</strong>:
            <span data-i18n="rma.steps_text">1. Fill out this form completely 2. Prepare a copy of the sales invoice(s) for defective good(s) 3. Email per above</span>
        </p>

        <section class="rma-doc__block">
            <h2 data-i18n="rma.office_use">For Office Use Only</h2>
            <div class="rma-doc__grid rma-doc__grid--5">
                <div>
                    <span class="rma-doc__label" data-i18n="rma.number">RMA Number</span>
                    <strong class="rma-doc__value"><?= e((string) $rma['rma_number']) ?></strong>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.date_issued">Date RMA Issued</span>
                    <span class="rma-doc__value"><?= e(format_date((string) ($rma['date_issued'] ?? ''), 'date')) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.processed_by">Processed By</span>
                    <span class="rma-doc__value"><?= e((string) $rma['processed_by']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.item_returned">Item Returned</span>
                    <?php $returnedKey = ((string) ($rma['item_returned'] ?? '')) === 'Yes' ? 'common.yes' : 'common.no'; ?>
                    <span class="rma-doc__value" data-i18n="<?= e($returnedKey) ?>"><?= e(__($returnedKey)) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.date_received">Date Received</span>
                    <span class="rma-doc__value"><?= ($rma['date_received'] ?? '') !== '' ? e(format_date($rma['date_received'], 'date')) : '—' ?></span>
                </div>
            </div>
        </section>

        <section class="rma-doc__block">
            <table class="rma-doc__table">
                <thead>
                    <tr>
                        <th data-i18n="rma.quantity">Quantity</th>
                        <th data-i18n="client.item_number">Item Number</th>
                        <th data-i18n="rma.description">Description</th>
                        <th data-i18n="rma.po_number">PO Number</th>
                        <th data-i18n="client.serial_number">Serial Number</th>
                        <th data-i18n="rma.reason_code">Reason Code</th>
                        <th data-i18n="rma.action_required">Credit, Replace or Repair?</th>
                        <th data-i18n="rma.replacement_serial">Replacement Serial</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <tr>
                            <td><?= (int) ($item['quantity'] ?? 1) ?></td>
                            <td><?= e((string) ($item['item_number'] ?: '—')) ?></td>
                            <td><?= e((string) ($item['description'] ?? '—')) ?></td>
                            <td><?= e((string) ($item['po_number'] ?: '—')) ?></td>
                            <td><?= e((string) ($item['serial_number'] ?: '—')) ?></td>
                            <td><?= (int) ($item['reason_code'] ?? 0) ?></td>
                            <td><?= e((string) ($item['action_required'] ?? '—')) ?></td>
                            <td><?= e((string) ($item['replacement_serial_number'] ?: '—')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <section class="rma-doc__block">
            <h2 data-i18n="client.section.customer">Customer Information</h2>
            <div class="rma-doc__grid rma-doc__grid--3">
                <div>
                    <span class="rma-doc__label" data-i18n="rma.company_name">Company Name</span>
                    <span class="rma-doc__value"><?= e((string) $rma['company_name']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="client.account_number">Account Number</span>
                    <span class="rma-doc__value"><?= e((string) ($rma['account_number'] ?: '—')) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.requested_by">Requested By</span>
                    <span class="rma-doc__value"><?= e((string) $rma['contact_person']) ?></span>
                </div>
                <div class="rma-span-2">
                    <span class="rma-doc__label" data-i18n="rma.ship_to_address">Ship To Address</span>
                    <span class="rma-doc__value"><?= e((string) $rma['address']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="client.city">City</span>
                    <span class="rma-doc__value"><?= e((string) $rma['city']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="client.state">State</span>
                    <span class="rma-doc__value"><?= e((string) $rma['state']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="client.zip_code">Zip Code</span>
                    <span class="rma-doc__value"><?= e((string) $rma['zip_code']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="client.email">Email</span>
                    <span class="rma-doc__value"><?= e((string) $rma['email']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="client.phone">Phone</span>
                    <span class="rma-doc__value"><?= e(format_phone((string) $rma['phone'])) ?></span>
                </div>
            </div>
        </section>

        <section class="rma-doc__block">
            <h2 data-i18n="rma.reason_codes">Return Reason Codes</h2>
            <ol class="rma-doc__reasons">
                <?php foreach ($reasonCodes as $code => $label): ?>
                    <li class="<?= !empty($reasonCodesInUse[(int) $code]) ? 'is-selected' : '' ?>">
                        <span data-i18n="rma.reason.<?= (int) $code ?>"><?= (int) $code ?>. <?= e($label) ?></span>
                        <?php if (!empty($reasonCodesInUse[(int) $code])): ?>
                            <span class="rma-doc__selected" data-i18n="rma.selected">← selected</span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>

        <section class="rma-doc__ship">
            <h2 data-i18n="rma.ship_to">Ship-to / Return Address</h2>
            <?php $ship = is_array($rma['snapshot']['return_address'] ?? null) ? $rma['snapshot']['return_address'] : []; ?>
            <p><strong>Prime Life</strong> — <?= e((string) (($ship['line1'] ?? '') !== '' ? $ship['line1'] : $defaultReturnAddress)) ?></p>
            <p>
                <span data-i18n="rma.contact_person">Contact Person</span>: <?= e((string) (($ship['attention'] ?? '') !== '' ? $ship['attention'] : $defaultReturnAttention)) ?>
                |
                <span data-i18n="rma.contact_info">Contact Information</span>: <?= e((string) (($ship['phone'] ?? '') !== '' ? $ship['phone'] : $defaultReturnPhone)) ?>
                |
                <span data-i18n="rma.receiving_hours">Receiving Hours</span>: Mon - Fri 9 AM - 5 PM
            </p>
            <?php if (!empty($rma['snapshot']['return_address_reason'])): ?>
                <p><strong>Justification:</strong> <?= e((string) $rma['snapshot']['return_address_reason']) ?></p>
            <?php endif; ?>
            <p class="rma-doc__protocol">
                <span data-i18n="client.protocol">Protocolo</span>: <?= e((string) $rma['protocol']) ?>
            </p>
            <?php if (!empty($rma['tracking_number'])): ?>
                <p>
                    <span data-i18n="rma.tracking">Tracking</span>:
                    <?= e((string) ($rma['shipping_carrier'] ?: '')) ?>
                    <?= e((string) $rma['tracking_number']) ?>
                </p>
            <?php endif; ?>
        </section>

        <section class="rma-doc__block">
            <h2 data-i18n="rma.special_comments">Comments / Special Instructions</h2>
            <p class="rma-doc__value rma-doc__value--wrap"><?= e((string) (($rma['special_comments'] ?? $rma['comments']) ?: '—')) ?></p>
        </section>
        <section class="rma-doc__block">
            <h2>Shipment</h2>
            <div class="rma-doc__grid rma-doc__grid--3">
                <div><span class="rma-doc__label">Declared Value</span><span class="rma-doc__value"><?= e((string) (($rma['declared_value'] ?? '') !== '' ? $rma['declared_value'] : ($rma['snapshot']['shipping']['declared_value'] ?? '—'))) ?></span></div>
                <div><span class="rma-doc__label">Freight Payer</span><span class="rma-doc__value"><?= e((string) (($rma['freight_payer'] ?? '') !== '' ? $rma['freight_payer'] : ($rma['snapshot']['shipping']['freight_payer'] ?? '—'))) ?></span></div>
                <div class="rma-span-3"><span class="rma-doc__label">Customs Notes</span><span class="rma-doc__value rma-doc__value--wrap"><?= e((string) (($rma['customs_notes'] ?? '') !== '' ? $rma['customs_notes'] : ($rma['snapshot']['shipping']['customs_notes'] ?? '—'))) ?></span></div>
            </div>
        </section>

        <section class="rma-doc__block">
            <h2 data-i18n="rma.office_use">For Office Use Only</h2>
            <div class="rma-doc__grid rma-doc__grid--3">
                <div>
                    <span class="rma-doc__label" data-i18n="rma.credit_issued">Credit Issued</span>
                    <?php $creditKey = ((string) ($rma['credit_issued'] ?? '')) === 'Yes' ? 'common.yes' : 'common.no'; ?>
                    <span class="rma-doc__value" data-i18n="<?= e($creditKey) ?>"><?= e(__($creditKey)) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.credit_amount">Credit Amount</span>
                    <span class="rma-doc__value"><?= $rma['credit_amount'] !== null && $rma['credit_amount'] !== '' ? e(number_format((float) $rma['credit_amount'], 2, '.', ',')) : '—' ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.transaction_number">Transaction Number</span>
                    <span class="rma-doc__value"><?= e((string) ($rma['transaction_number'] ?: '—')) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.credit_date_issued">Credit Date Issued</span>
                    <span class="rma-doc__value"><?= ($rma['credit_date_issued'] ?? '') !== '' ? e(format_date($rma['credit_date_issued'], 'date')) : '—' ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.issued_by">Issued By</span>
                    <span class="rma-doc__value"><?= e((string) (($rma['credit_issued_by'] ?? '') ?: ($rma['processed_by'] ?? '—'))) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="common.status">Status</span>
                    <span class="rma-doc__value" data-i18n="rma.status.<?= e((string) ($rma['status'] ?? 'issued')) ?>"><?= e(__('rma.status.' . (string) ($rma['status'] ?? 'issued'))) ?></span>
                </div>
                <div class="rma-span-3">
                    <span class="rma-doc__label" data-i18n="rma.financial_comments">Financial Comments</span>
                    <span class="rma-doc__value rma-doc__value--wrap"><?= e((string) (($rma['financial_comments'] ?? '') ?: '—')) ?></span>
                </div>
            </div>
        </section>
    </article>

    <aside class="no-print space-y-6">
        <?php if (count($versions) > 1): ?>
            <section class="card p-5">
                <h2 class="mb-3 text-base font-medium" data-i18n="rma.versions">Histórico de versões</h2>
                <ul class="space-y-2 text-sm">
                    <?php foreach ($versions as $ver): ?>
                        <li>
                            <a class="link font-mono" href="/?route=rma/print&amp;id=<?= (int) $ver['id'] ?>">
                                <?= e((string) $ver['rma_number']) ?> · v<?= (int) $ver['version'] ?>
                            </a>
                            — <?= e(format_date((string) ($ver['date_issued'] ?? ''), 'date')) ?>
                            <?php if (!empty($ver['revision_reason'])): ?>
                                · <?= e((string) $ver['revision_reason']) ?>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>

        <form method="post" action="/?route=rma/lifecycle" class="card space-y-4 p-5">
            <h2 class="text-base font-medium" data-i18n="rma.lifecycle">Ciclo de troca / devolução</h2>
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="rma_id" value="<?= (int) $rma['id'] ?>">
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="common.status">Status</span>
                    <select name="status" class="form-input">
                        <?php foreach ($statuses as $st): ?>
                            <option value="<?= e($st) ?>" <?= ($rma['status'] ?? '') === $st ? 'selected' : '' ?> data-i18n="rma.status.<?= e($st) ?>"><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php if ($canEditFinance): ?>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="rma.item_returned">Item Returned</span>
                    <select name="item_returned" class="form-input">
                        <option value="No" <?= ($rma['item_returned'] ?? '') === 'No' ? 'selected' : '' ?> data-i18n="common.no"><?= e(__('common.no')) ?></option>
                        <option value="Yes" <?= ($rma['item_returned'] ?? '') === 'Yes' ? 'selected' : '' ?> data-i18n="common.yes"><?= e(__('common.yes')) ?></option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="rma.shipping_carrier">Carrier</span>
                    <input name="shipping_carrier" class="form-input" value="<?= e((string) ($rma['shipping_carrier'] ?? '')) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="rma.tracking">Tracking</span>
                    <input name="tracking_number" class="form-input" value="<?= e((string) ($rma['tracking_number'] ?? '')) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="rma.shipped_at">Shipped At</span>
                    <input type="datetime-local" name="shipped_at" class="form-input" value="<?= e(str_replace(' ', 'T', substr((string) ($rma['shipped_at'] ?? ''), 0, 16))) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="rma.date_received">Date Received</span>
                    <input type="date" name="date_received" class="form-input" value="<?= e((string) ($rma['date_received'] ?? '')) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="rma.evaluated_at">Evaluated At</span>
                    <input type="datetime-local" name="evaluated_at" class="form-input" value="<?= e(str_replace(' ', 'T', substr((string) ($rma['evaluated_at'] ?? ''), 0, 16))) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="rma.credit_issued">Credit Issued</span>
                    <select name="credit_issued" class="form-input">
                        <option value="No" <?= ($rma['credit_issued'] ?? '') === 'No' ? 'selected' : '' ?> data-i18n="common.no"><?= e(__('common.no')) ?></option>
                        <option value="Yes" <?= ($rma['credit_issued'] ?? '') === 'Yes' ? 'selected' : '' ?> data-i18n="common.yes"><?= e(__('common.yes')) ?></option>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="rma.credit_amount">Credit Amount</span>
                    <input type="number" step="0.01" name="credit_amount" class="form-input" value="<?= e((string) ($rma['credit_amount'] ?? '')) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium" data-i18n="rma.credit_date_issued">Credit Date Issued</span>
                    <input type="date" name="credit_date_issued" class="form-input" value="<?= e((string) ($rma['credit_date_issued'] ?? '')) ?>">
                </label>
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium" data-i18n="rma.evaluation_notes">Evaluation Notes</span>
                    <textarea name="evaluation_notes" rows="2" class="form-input"><?= e((string) ($rma['evaluation_notes'] ?? '')) ?></textarea>
                </label>
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium" data-i18n="rma.financial_comments">Financial Comments</span>
                    <textarea name="financial_comments" rows="2" class="form-input"><?= e((string) ($rma['financial_comments'] ?? '')) ?></textarea>
                </label>
                <?php endif; ?>
            </div>
            <?php if ($items !== []): ?>
                <div class="space-y-2">
                    <p class="text-sm font-medium" data-i18n="rma.replacement_serial">Replacement Serial</p>
                    <?php foreach ($items as $item): ?>
                        <?php if (empty($item['id'])) { continue; } ?>
                        <label class="block text-sm">
                            <span class="text-slate-500"><?= e((string) ($item['serial_number'] ?: $item['description'])) ?></span>
                            <input name="replacement_serial[<?= (int) $item['id'] ?>]" class="form-input mt-1" value="<?= e((string) ($item['replacement_serial_number'] ?? '')) ?>">
                        </label>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary" data-i18n="common.save">Salvar</button>
        </form>

        <form method="post" action="/?route=rma/revise" class="card space-y-4 p-5">
            <h2 class="text-base font-medium" data-i18n="rma.revise">Nova revisão</h2>
            <p class="text-sm text-slate-500" data-i18n="rma.revise_hint">Preserva a versão anterior e cria uma nova revisão do documento.</p>
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="rma_id" value="<?= (int) $rma['id'] ?>">
            <label class="block">
                <span class="mb-1 block text-sm font-medium" data-i18n="rma.revision_reason">Justificativa</span>
                <input required name="revision_reason" class="form-input" maxlength="500">
            </label>
            <button type="submit" class="btn btn-ghost" data-i18n="rma.create_revision">Criar revisão</button>
        </form>
    </aside>
</section>
