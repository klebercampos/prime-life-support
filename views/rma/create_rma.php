<?php
declare(strict_types=1);

/** @var array<string, mixed> $ticket */
/** @var list<array<string, mixed>> $existing */
/** @var string $previewNumber */
/** @var array<int, string> $reasonCodes */
/** @var list<string> $actions */
/** @var list<string> $agents */
/** @var array<string, mixed> $company */
/** @var array<string, bool> $errors */
/** @var array<string, mixed> $old */

$ticket = $ticket ?? [];
$existing = $existing ?? [];
$previewNumber = $previewNumber ?? '1001';
$reasonCodes = $reasonCodes ?? \App\Models\Rma::REASON_CODES;
$actions = $actions ?? \App\Models\Rma::ACTIONS;
$agents = $agents ?? \App\Models\Ticket::AGENTS;
$company = $company ?? [];
$errors = $errors ?? [];
$old = $old ?? [];
$val = static fn(string $key, string $default = ''): string => e((string) ($old[$key] ?? $default));
?>
<section class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="/?route=admin/ticket&amp;id=<?= (int) $ticket['id'] ?>" class="text-sm text-sky-700 hover:underline" data-i18n="common.back">Voltar</a>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900" data-i18n="admin.generate_rma">Gerar RMA</h1>
            <p class="mt-1 text-slate-600">
                <span data-i18n="client.protocol">Protocolo</span>:
                <span class="font-mono font-medium"><?= e((string) $ticket['protocol']) ?></span>
                — <?= e((string) $ticket['company_name']) ?>
            </p>
        </div>
        <div class="rounded border border-slate-200 bg-white px-4 py-2 text-sm">
            <span class="text-slate-500" data-i18n="rma.number">RMA Number</span>:
            <strong class="font-mono text-lg"><?= e($previewNumber) ?></strong>
            <span class="text-xs text-slate-400" data-i18n="rma.preview_hint">(prévia)</span>
        </div>
    </div>

    <?php if ($existing !== []): ?>
        <div class="rounded border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
            <p data-i18n="rma.existing_notice">Já existem RMAs para este ticket:</p>
            <ul class="mt-2 list-disc pl-5">
                <?php foreach ($existing as $row): ?>
                    <li>
                        <a class="font-mono text-sky-800 underline" href="/?route=rma/print&amp;id=<?= (int) $row['id'] ?>">
                            RMA <?= e((string) $row['rma_number']) ?>
                        </a>
                        — <?= e((string) $row['date_issued']) ?> / <?= e((string) $row['action_required']) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/?route=rma/store" class="space-y-6 rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.date_issued">Date RMA Issued</span>
                <input type="date" name="date_issued" required class="form-input" value="<?= $val('date_issued', date('Y-m-d')) ?>">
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
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.quantity">Quantity</span>
                <input type="number" min="1" name="quantity" class="form-input" value="<?= $val('quantity', '1') ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.po_number">PO Number</span>
                <input name="po_number" class="form-input" value="<?= $val('po_number') ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.action_required">Credit, Replace or Repair?</span>
                <select name="action_required" class="form-input" required>
                    <?php foreach ($actions as $action): ?>
                        <option value="<?= e($action) ?>" <?= ($old['action_required'] ?? 'Repair') === $action ? 'selected' : '' ?> data-i18n="rma.action.<?= e(strtolower($action)) ?>"><?= e($action) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="block sm:col-span-2 lg:col-span-3">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.reason_codes">Return Reason Codes</span>
                <select name="reason_code" class="form-input" required>
                    <option value="">—</option>
                    <?php foreach ($reasonCodes as $code => $label): ?>
                        <option value="<?= (int) $code ?>" <?= (int) ($old['reason_code'] ?? 0) === (int) $code ? 'selected' : '' ?> data-i18n="rma.reason.<?= (int) $code ?>"><?= (int) $code ?>. <?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>

        <fieldset class="grid gap-4 border-t border-slate-100 pt-6 sm:grid-cols-2 lg:grid-cols-3">
            <legend class="mb-2 text-sm font-semibold uppercase tracking-wide text-slate-500" data-i18n="rma.office_use">For Office Use Only</legend>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.item_returned">Item Returned</span>
                <select name="item_returned" class="form-input">
                    <option value="No" <?= ($old['item_returned'] ?? 'No') === 'No' ? 'selected' : '' ?> data-i18n="common.no">No</option>
                    <option value="Yes" <?= ($old['item_returned'] ?? '') === 'Yes' ? 'selected' : '' ?> data-i18n="common.yes">Yes</option>
                </select>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.date_received">Date Received</span>
                <input type="date" name="date_received" class="form-input" value="<?= $val('date_received') ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.credit_issued">Credit Issued</span>
                <select name="credit_issued" class="form-input">
                    <option value="No" <?= ($old['credit_issued'] ?? 'No') === 'No' ? 'selected' : '' ?> data-i18n="common.no">No</option>
                    <option value="Yes" <?= ($old['credit_issued'] ?? '') === 'Yes' ? 'selected' : '' ?> data-i18n="common.yes">Yes</option>
                </select>
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.credit_amount">Credit Amount</span>
                <input type="number" step="0.01" min="0" name="credit_amount" class="form-input" value="<?= $val('credit_amount') ?>">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.transaction_number">Transaction Number</span>
                <input name="transaction_number" class="form-input" value="<?= $val('transaction_number') ?>">
            </label>
            <label class="block sm:col-span-2 lg:col-span-3">
                <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="rma.comments">Comments</span>
                <textarea name="comments" rows="3" class="form-input"><?= $val('comments', (string) ($ticket['issue_description'] ?? '')) ?></textarea>
            </label>
        </fieldset>

        <div class="rounded border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">
            <p class="font-medium" data-i18n="rma.return_address_title">Endereço obrigatório de envio</p>
            <p class="mt-1">Prime Life — 5550 Glades Rd, Boca Raton, FL 33431, Suite 300</p>
            <p>Contact Person: Décio Júnior | 346 6260672 | Mon - Fri 9 AM - 5 PM</p>
        </div>

        <div class="flex flex-wrap gap-3">
            <button type="submit" class="rounded bg-sky-700 px-5 py-2.5 text-sm font-medium text-white hover:bg-sky-800" data-i18n="rma.issue">Emitir RMA</button>
            <a href="/?route=admin/ticket&amp;id=<?= (int) $ticket['id'] ?>" class="rounded border border-slate-300 px-5 py-2.5 text-sm text-slate-700 hover:bg-slate-50" data-i18n="common.cancel">Cancelar</a>
        </div>
    </form>
</section>
