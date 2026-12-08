<?php
declare(strict_types=1);

/** @var array<string, mixed> $ticket */
/** @var list<array<string, mixed>> $existing */
/** @var list<array<string, mixed>> $organizations */
/** @var string $previewNumber */
/** @var array<int, string> $reasonCodes */
/** @var list<string> $actions */
/** @var list<string> $agents */
/** @var array<string, mixed> $company */
/** @var array<string, bool> $errors */
/** @var array<string, mixed> $old */
/** @var int $suggestedOrgId */

$ticket = $ticket ?? [];
$existing = $existing ?? [];
$organizations = $organizations ?? [];
$previewNumber = $previewNumber ?? '1001';
$reasonCodes = $reasonCodes ?? \App\Models\Rma::REASON_CODES;
$actions = $actions ?? \App\Models\Rma::ACTIONS;
$agents = $agents ?? \App\Models\Ticket::AGENTS;
$company = $company ?? [];
$errors = $errors ?? [];
$old = $old ?? [];
$suggestedOrgId = $suggestedOrgId ?? 0;
$val = static fn(string $key, string $default = ''): string => e((string) ($old[$key] ?? $default));

$oldItems = is_array($old['items'] ?? null) ? $old['items'] : [[
    'quantity' => 1,
    'item_number' => (string) ($ticket['item_number'] ?? ''),
    'description' => trim(($ticket['product_name'] ?? '') . ' (' . trim(($ticket['brand'] ?? '') . ' ' . ($ticket['model'] ?? '')) . ')'),
    'po_number' => '',
    'serial_number' => (string) ($ticket['serial_number'] ?? ''),
    'reason_code' => 0,
    'action_required' => 'Repair',
    'replacement_serial_number' => '',
]];
$selectedOrg = (int) ($old['company_organization_id'] ?? $suggestedOrgId);
$returnAddress = trim((string) ($company['address'] ?? ''));
if ($returnAddress === '') {
    $returnAddress = '5550 Glades Rd, Boca Raton, FL 33431, Suite 300';
}
$returnAttention = trim((string) ($company['attention'] ?? ''));
if ($returnAttention === '') {
    $returnAttention = 'Decio Júnior';
}
$returnPhone = trim((string) ($company['phone'] ?? ''));
if ($returnPhone === '') {
    $returnPhone = '346 6260672';
}
?>
<section class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="/?route=admin/ticket&amp;id=<?= (int) $ticket['id'] ?>" class="link text-sm" data-i18n="common.back">Voltar</a>
            <h1 class="page-head" data-i18n="admin.generate_rma">Gerar RMA</h1>
            <p class="mt-1 text-slate-600">
                <span data-i18n="client.protocol">Protocolo</span>:
                <span class="font-mono font-medium"><?= e((string) $ticket['protocol']) ?></span>
                — <?= e((string) $ticket['company_name']) ?>
            </p>
        </div>
        <div class="card px-4 py-2 text-sm">
            <span class="text-slate-500" data-i18n="rma.number">RMA Number</span>:
            <strong class="font-mono text-lg"><?= e($previewNumber) ?></strong>
            <span class="text-xs text-slate-400" data-i18n="rma.preview_hint">(prévia)</span>
        </div>
    </div>

    <?php if ($existing !== []): ?>
        <div class="alert alert-info">
            <p data-i18n="rma.existing_notice">Já existem RMAs para este ticket:</p>
            <ul class="mt-2 list-disc pl-5">
                <?php foreach ($existing as $row): ?>
                    <li>
                        <a class="link font-mono" href="/?route=rma/print&amp;id=<?= (int) $row['id'] ?>">
                            RMA <?= e((string) $row['rma_number']) ?>
                        </a>
                        — <?= e(format_date((string) $row['date_issued'], 'date')) ?> / <span data-i18n="rma.status.<?= e((string) ($row['status'] ?? 'issued')) ?>"><?= e(__('rma.status.' . (string) ($row['status'] ?? 'issued'))) ?></span>
                        <?php if (!empty($row['version'])): ?> v<?= (int) $row['version'] ?><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/?route=rma/store" class="card space-y-6 p-6" id="rma-create-form">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">

        <fieldset class="space-y-4">
            <legend class="text-base font-medium text-slate-900" data-i18n="rma.company_section">Company Name no documento</legend>
            <p class="text-sm text-slate-500" data-i18n="rma.company_hint">Selecione a organização impressa neste RMA (cliente final, distribuidor ou outra). Os dados são gravados em snapshot.</p>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.company_org">Organização</span>
                <select name="company_organization_id" id="company_organization_id" class="form-input">
                    <option value="0" data-i18n="rma.company_ticket">Usar dados do ticket (cliente)</option>
                    <?php foreach ($organizations as $org): ?>
                        <option value="<?= (int) $org['id'] ?>"
                            <?= $selectedOrg === (int) $org['id'] ? 'selected' : '' ?>
                            data-name="<?= e((string) $org['name']) ?>"
                            data-account="<?= e((string) ($org['account_number'] ?? '')) ?>"
                            data-email="<?= e((string) ($org['email'] ?? '')) ?>"
                            data-phone="<?= e((string) ($org['phone'] ?? '')) ?>"
                            data-address="<?= e((string) ($org['address'] ?? '')) ?>"
                            data-city="<?= e((string) ($org['city'] ?? '')) ?>"
                            data-state="<?= e((string) ($org['state'] ?? '')) ?>"
                            data-zip="<?= e((string) ($org['zip_code'] ?? '')) ?>">
                            <?= e((string) $org['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <label class="block sm:col-span-2">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.company_name">Company Name</span>
                <input required name="snapshot_company_name" id="snapshot_company_name" class="form-input" value="<?= $val('company_name', (string) $ticket['company_name']) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.account_number">Account Number</span>
                    <input name="snapshot_account_number" id="snapshot_account_number" class="form-input" value="<?= $val('account_number', (string) ($ticket['account_number'] ?? '')) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.requested_by">Requested By</span>
                    <input name="snapshot_requested_by" class="form-input" value="<?= $val('requested_by', (string) $ticket['contact_person']) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.email">Email</span>
                    <input name="snapshot_email" id="snapshot_email" class="form-input" value="<?= $val('email', (string) $ticket['email']) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.phone">Phone</span>
                    <input name="snapshot_phone" id="snapshot_phone" class="form-input" inputmode="tel" autocomplete="tel" placeholder="+55 11 99999-9999" data-i18n="client.phone_placeholder" data-i18n-attr="placeholder" value="<?= $val('phone', (string) $ticket['phone']) ?>">
                </label>
                <label class="block sm:col-span-2 lg:col-span-3">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.ship_to_address">Ship To Address</span>
                    <input name="snapshot_address" id="snapshot_address" class="form-input" value="<?= $val('address', (string) $ticket['address']) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.city">City</span>
                    <input name="snapshot_city" id="snapshot_city" class="form-input" value="<?= $val('city', (string) $ticket['city']) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.state">State</span>
                    <input name="snapshot_state" id="snapshot_state" class="form-input" value="<?= $val('state', (string) $ticket['state']) ?>">
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.zip_code">Zip Code</span>
                    <input name="snapshot_zip_code" id="snapshot_zip_code" class="form-input" value="<?= $val('zip_code', (string) $ticket['zip_code']) ?>">
                </label>
            </div>
        </fieldset>

        <div class="grid gap-4 border-t border-slate-100 pt-6 sm:grid-cols-2 lg:grid-cols-3">
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.date_issued">Date RMA Issued</span>
                <input type="date" name="date_issued" required class="form-input" readonly value="<?= e(gmdate('Y-m-d')) ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.processed_by">Processed By</span>
                <select name="processed_by" class="form-input" required>
                    <?php foreach ($agents as $agent): ?>
                        <option value="<?= e($agent) ?>" <?= ($old['processed_by'] ?? ($ticket['assigned_to'] ?? 'Kleber Campos')) === $agent ? 'selected' : '' ?>><?= e($agent) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.attention">Attention</span>
                <input name="attention_to" class="form-input" value="<?= $val('attention_to', (string) ($company['attention'] ?? 'Decio Júnior')) ?>">
            </label>
        </div>

        <fieldset class="space-y-4 border-t border-slate-100 pt-6">
            <legend class="text-base font-medium text-slate-900" data-i18n="rma.items">Itens do RMA</legend>
            <div id="rma-items" class="space-y-4">
                <?php foreach ($oldItems as $idx => $item): ?>
                    <div class="rma-item-row grid gap-3 rounded border border-slate-100 p-4 sm:grid-cols-2 lg:grid-cols-4">
                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-slate-600" data-i18n="rma.quantity">Quantity</span>
                            <input type="number" min="1" name="item_quantity[]" class="form-input" value="<?= e((string) ($item['quantity'] ?? 1)) ?>">
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-slate-600" data-i18n="client.item_number">Item Number</span>
                            <input name="item_number[]" class="form-input" value="<?= e((string) ($item['item_number'] ?? '')) ?>">
                        </label>
                        <label class="block sm:col-span-2">
                            <span class="mb-1 block text-xs font-medium text-slate-600" data-i18n="rma.description">Description</span>
                            <input name="item_description[]" class="form-input" required value="<?= e((string) ($item['description'] ?? '')) ?>">
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-slate-600" data-i18n="rma.po_number">PO Number</span>
                            <input name="item_po_number[]" class="form-input" value="<?= e((string) ($item['po_number'] ?? '')) ?>">
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-slate-600" data-i18n="client.serial_number">Serial Number</span>
                            <input name="item_serial_number[]" class="form-input" value="<?= e((string) ($item['serial_number'] ?? '')) ?>">
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-slate-600" data-i18n="rma.reason_code">Reason Code</span>
                            <select name="item_reason_code[]" class="form-input" required>
                                <option value="">—</option>
                                <?php foreach ($reasonCodes as $code => $label): ?>
                                    <option value="<?= (int) $code ?>" <?= (int) ($item['reason_code'] ?? 0) === (int) $code ? 'selected' : '' ?>><?= (int) $code ?>. <?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="block">
                            <span class="mb-1 block text-xs font-medium text-slate-600" data-i18n="rma.action_required">Credit, Replace or Repair?</span>
                            <select name="item_action[]" class="form-input rma-item-action" required>
                                <option value="">—</option>
                                <?php foreach ($actions as $action): ?>
                                    <option value="<?= e($action) ?>" <?= ($item['action_required'] ?? '') === $action ? 'selected' : '' ?>><?= e($action) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="block sm:col-span-2 rma-replacement-row">
                            <span class="mb-1 block text-xs font-medium text-slate-600" data-i18n="rma.replacement_serial">Replacement Serial</span>
                            <input name="item_replacement_serial[]" class="form-input" value="<?= e((string) ($item['replacement_serial_number'] ?? '')) ?>">
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
            <button type="button" class="btn btn-ghost" id="rma-add-item" data-i18n="rma.add_item">Adicionar item</button>
        </fieldset>

        <fieldset class="grid gap-4 border-t border-slate-100 pt-6 sm:grid-cols-2">
            <legend class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500" data-i18n="rma.comments_section">Comentários</legend>
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.special_comments">Comments / Special Instructions</span>
                <textarea name="special_comments" rows="3" class="form-input"><?= $val('special_comments', '') ?></textarea>
            </label>
        </fieldset>

        <fieldset class="grid gap-4 border-t border-slate-100 pt-6 sm:grid-cols-2">
            <legend class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500" data-i18n="rma.shipping_section">Remessa (opcional)</legend>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700">Declared Value</span>
                <input type="number" step="0.01" min="0" name="declared_value" class="form-input" value="<?= $val('declared_value') ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700">Freight Payer</span>
                <input name="freight_payer" class="form-input" value="<?= $val('freight_payer') ?>">
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium text-slate-700">Customs Notes</span>
                <textarea name="customs_notes" rows="2" class="form-input"><?= $val('customs_notes') ?></textarea>
            </label>
        </fieldset>

        <div class="alert alert-info">
            <p class="font-medium" data-i18n="rma.return_address_title">Endereço obrigatório de envio</p>
            <p class="mt-1"><?= e($returnAddress) ?></p>
            <p>Contact Person: <?= e($returnAttention) ?> | <?= e(format_phone($returnPhone)) ?></p>
            <p class="mt-2 text-sm" data-i18n="rma.no_auto_close">A emissão do RMA não encerra o chamado automaticamente.</p>
        </div>
        <fieldset class="grid gap-4 border-t border-slate-100 pt-6 sm:grid-cols-2">
            <legend class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500">Endereço alternativo (somente neste RMA)</legend>
            <label class="flex items-center gap-2 sm:col-span-2">
                <input type="checkbox" name="use_alternate_return_address" value="1" <?= !empty($old['use_alternate_return_address']) ? 'checked' : '' ?>>
                <span>Usar endereço alternativo</span>
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium text-slate-700">Justificativa (obrigatória com endereço alternativo)</span>
                <input name="alternate_return_reason" class="form-input" value="<?= $val('alternate_return_reason') ?>">
            </label>
            <label class="block sm:col-span-2">
                <span class="mb-1 block text-sm font-medium text-slate-700">Address</span>
                <input name="alternate_return_address_line1" class="form-input" value="<?= $val('alternate_return_address_line1') ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700">Attention</span>
                <input name="alternate_return_attention" class="form-input" value="<?= $val('alternate_return_attention') ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700">Phone (+country code)</span>
                <input name="alternate_return_phone" class="form-input" value="<?= $val('alternate_return_phone') ?>">
            </label>
        </fieldset>

        <div class="flex flex-wrap gap-3">
            <button type="submit" formaction="/?route=rma/preview" class="btn btn-primary">Pré-visualizar</button>
            <button type="submit" class="btn btn-accent" data-i18n="rma.issue">Emitir RMA</button>
            <a href="/?route=admin/ticket&amp;id=<?= (int) $ticket['id'] ?>" class="btn btn-ghost" data-i18n="common.cancel">Cancelar</a>
        </div>
    </form>
</section>
<template id="rma-item-template">
    <div class="rma-item-row grid gap-3 rounded border border-slate-100 p-4 sm:grid-cols-2 lg:grid-cols-4">
        <label class="block"><span class="mb-1 block text-xs font-medium text-slate-600">Quantity</span><input type="number" min="1" name="item_quantity[]" class="form-input" value="1"></label>
        <label class="block"><span class="mb-1 block text-xs font-medium text-slate-600">Item Number</span><input name="item_number[]" class="form-input"></label>
        <label class="block sm:col-span-2"><span class="mb-1 block text-xs font-medium text-slate-600">Description</span><input name="item_description[]" class="form-input" required></label>
        <label class="block"><span class="mb-1 block text-xs font-medium text-slate-600">PO Number</span><input name="item_po_number[]" class="form-input"></label>
        <label class="block"><span class="mb-1 block text-xs font-medium text-slate-600">Serial Number</span><input name="item_serial_number[]" class="form-input"></label>
        <label class="block"><span class="mb-1 block text-xs font-medium text-slate-600">Reason Code</span>
            <select name="item_reason_code[]" class="form-input" required>
                <option value="">—</option>
                <?php foreach ($reasonCodes as $code => $label): ?>
                    <option value="<?= (int) $code ?>"><?= (int) $code ?>. <?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="block"><span class="mb-1 block text-xs font-medium text-slate-600">Action</span>
            <select name="item_action[]" class="form-input rma-item-action" required>
                <option value="">—</option>
                <?php foreach ($actions as $action): ?>
                    <option value="<?= e($action) ?>"><?= e($action) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label class="block sm:col-span-2 rma-replacement-row"><span class="mb-1 block text-xs font-medium text-slate-600">Replacement Serial</span><input name="item_replacement_serial[]" class="form-input"></label>
    </div>
</template>
<script>
(function () {
  var addBtn = document.getElementById('rma-add-item');
  var wrap = document.getElementById('rma-items');
  var tpl = document.getElementById('rma-item-template');
  if (addBtn && wrap && tpl) {
    addBtn.addEventListener('click', function () {
      wrap.appendChild(tpl.content.cloneNode(true));
    });
  }
  function toggleReplacement(root) {
    var action = root.querySelector('.rma-item-action');
    var row = root.querySelector('.rma-replacement-row');
    if (!action || !row) return;
    row.style.display = action.value === 'Replace' ? '' : 'none';
  }
  wrap.querySelectorAll('.rma-item-row').forEach(function (row) {
    toggleReplacement(row);
    var action = row.querySelector('.rma-item-action');
    if (action) action.addEventListener('change', function () { toggleReplacement(row); });
  });
  addBtn && addBtn.addEventListener('click', function () {
    setTimeout(function () {
      var rows = wrap.querySelectorAll('.rma-item-row');
      var row = rows[rows.length - 1];
      if (!row) return;
      toggleReplacement(row);
      var action = row.querySelector('.rma-item-action');
      if (action) action.addEventListener('change', function () { toggleReplacement(row); });
    }, 0);
  });
  var sel = document.getElementById('company_organization_id');
  if (!sel) return;
  var ticketDefaults = {
    name: <?= json_encode((string) $ticket['company_name'], JSON_UNESCAPED_UNICODE) ?>,
    account: <?= json_encode((string) ($ticket['account_number'] ?? ''), JSON_UNESCAPED_UNICODE) ?>,
    email: <?= json_encode((string) $ticket['email'], JSON_UNESCAPED_UNICODE) ?>,
    phone: <?= json_encode((string) $ticket['phone'], JSON_UNESCAPED_UNICODE) ?>,
    address: <?= json_encode((string) $ticket['address'], JSON_UNESCAPED_UNICODE) ?>,
    city: <?= json_encode((string) $ticket['city'], JSON_UNESCAPED_UNICODE) ?>,
    state: <?= json_encode((string) $ticket['state'], JSON_UNESCAPED_UNICODE) ?>,
    zip: <?= json_encode((string) $ticket['zip_code'], JSON_UNESCAPED_UNICODE) ?>
  };
  function fillFrom(opt) {
    var map = {
      snapshot_company_name: 'name',
      snapshot_account_number: 'account',
      snapshot_email: 'email',
      snapshot_phone: 'phone',
      snapshot_address: 'address',
      snapshot_city: 'city',
      snapshot_state: 'state',
      snapshot_zip_code: 'zip'
    };
    var src = (!opt || opt.value === '0') ? ticketDefaults : {
      name: opt.getAttribute('data-name') || '',
      account: opt.getAttribute('data-account') || '',
      email: opt.getAttribute('data-email') || '',
      phone: opt.getAttribute('data-phone') || '',
      address: opt.getAttribute('data-address') || '',
      city: opt.getAttribute('data-city') || '',
      state: opt.getAttribute('data-state') || '',
      zip: opt.getAttribute('data-zip') || ''
    };
    Object.keys(map).forEach(function (id) {
      var el = document.getElementById(id);
      if (el) el.value = src[map[id]] || '';
    });
  }
  sel.addEventListener('change', function () {
    fillFrom(sel.options[sel.selectedIndex]);
  });
})();
</script>
