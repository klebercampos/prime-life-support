<?php
declare(strict_types=1);

/** @var array<string, mixed> $rma */
/** @var array<int, string> $reasonCodes */
/** @var array<string, mixed> $company */

$rma = $rma ?? [];
$reasonCodes = $reasonCodes ?? \App\Models\Rma::REASON_CODES;
$company = $company ?? [];
$reasonCode = (int) ($rma['reason_code'] ?? 0);
$description = trim((string) ($rma['product_name'] ?? ''));
if (!empty($rma['brand']) || !empty($rma['model'])) {
    $description .= ' (' . trim(($rma['brand'] ?? '') . ' ' . ($rma['model'] ?? '')) . ')';
}
?>
<section class="space-y-4">
    <div class="no-print flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap gap-3">
            <a href="/?route=admin/ticket&amp;id=<?= (int) $rma['ticket_id'] ?>" class="link text-sm" data-i18n="common.back">Voltar</a>
            <a href="/?route=rma/create&amp;ticket_id=<?= (int) $rma['ticket_id'] ?>" class="link text-sm" data-i18n="admin.generate_rma">Gerar RMA</a>
        </div>
        <button type="button" onclick="window.print()" class="btn btn-primary" data-i18n="rma.print">Imprimir / Salvar PDF</button>
    </div>

    <article class="rma-doc" id="rma-document">
        <header class="rma-doc__header">
            <div class="rma-doc__brand">
                <img src="/assets/img/prime-life-science-logo.png" alt="Prime Life Science Corp." class="rma-doc__logo" width="674" height="261">
                <h1 data-i18n="brand.name">Prime Life Science Corp.</h1>
                <p class="rma-doc__website">www.primelifescience.com</p>
                <p class="rma-doc__title" data-i18n="rma.title">Return Merchandise Authorization</p>
                <p class="rma-doc__rev">REV-01</p>
            </div>
            <div class="rma-doc__contacts">
                <p><span data-i18n="client.email">E-mail</span>: support@primelifescience.com</p>
                <p><span data-i18n="rma.attention">Attention</span>: <?= e((string) ($rma['attention_to'] ?: ($company['attention'] ?? 'Decio Júnior'))) ?></p>
                <p><span data-i18n="client.phone">Phone</span>: 346 6260672</p>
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
                    <span class="rma-doc__value"><?= e((string) $rma['date_issued']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.processed_by">Processed By</span>
                    <span class="rma-doc__value"><?= e((string) $rma['processed_by']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.item_returned">Item Returned (Yes/No)</span>
                    <span class="rma-doc__value"><?= e((string) $rma['item_returned']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.date_received">Date Received</span>
                    <span class="rma-doc__value"><?= e((string) ($rma['date_received'] ?: '—')) ?></span>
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
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><?= (int) $rma['quantity'] ?></td>
                        <td><?= e((string) ($rma['item_number'] ?: '—')) ?></td>
                        <td><?= e($description) ?></td>
                        <td><?= e((string) ($rma['po_number'] ?: '—')) ?></td>
                        <td><?= e((string) $rma['serial_number']) ?></td>
                        <td><?= $reasonCode ?></td>
                        <td><?= e((string) $rma['action_required']) ?></td>
                    </tr>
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
                    <span class="rma-doc__value"><?= e((string) $rma['phone']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="client.fax">Fax</span>
                    <span class="rma-doc__value"><?= e((string) ($rma['fax'] ?: '—')) ?></span>
                </div>
            </div>
        </section>

        <section class="rma-doc__block">
            <h2 data-i18n="rma.reason_codes">Return Reason Codes</h2>
            <ol class="rma-doc__reasons">
                <?php foreach ($reasonCodes as $code => $label): ?>
                    <li class="<?= $reasonCode === (int) $code ? 'is-selected' : '' ?>">
                        <span data-i18n="rma.reason.<?= (int) $code ?>"><?= (int) $code ?>. <?= e($label) ?></span>
                        <?php if ($reasonCode === (int) $code): ?>
                            <span class="rma-doc__selected" data-i18n="rma.selected">← selected</span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </section>

        <section class="rma-doc__ship">
            <h2 data-i18n="rma.ship_to">Ship-to / Return Address</h2>
            <p><strong>Prime Life</strong> — 5550 Glades Rd, Boca Raton, FL 33431, Suite 300</p>
            <p>
                <span data-i18n="rma.contact_person">Contact Person</span>: Décio Júnior
                |
                <span data-i18n="rma.contact_info">Contact Information</span>: 346 6260672
                |
                <span data-i18n="rma.receiving_hours">Receiving Hours</span>: Mon - Fri 9 AM - 5 PM
            </p>
            <p class="rma-doc__protocol">
                <span data-i18n="client.protocol">Protocolo</span>: <?= e((string) $rma['protocol']) ?>
            </p>
        </section>

        <section class="rma-doc__block">
            <h2 data-i18n="rma.office_use">For Office Use Only</h2>
            <div class="rma-doc__grid rma-doc__grid--3">
                <div>
                    <span class="rma-doc__label" data-i18n="rma.credit_issued">Credit Issued (Yes/No)</span>
                    <span class="rma-doc__value"><?= e((string) $rma['credit_issued']) ?></span>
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
                    <span class="rma-doc__label" data-i18n="rma.date_issued">Date Issued</span>
                    <span class="rma-doc__value"><?= e((string) $rma['date_issued']) ?></span>
                </div>
                <div>
                    <span class="rma-doc__label" data-i18n="rma.issued_by">Issued By</span>
                    <span class="rma-doc__value"><?= e((string) $rma['processed_by']) ?></span>
                </div>
                <div class="rma-span-3">
                    <span class="rma-doc__label" data-i18n="rma.comments">Comments</span>
                    <span class="rma-doc__value rma-doc__value--wrap"><?= e((string) ($rma['comments'] ?: '—')) ?></span>
                </div>
            </div>
        </section>
    </article>
</section>
