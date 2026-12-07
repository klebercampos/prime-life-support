<?php

declare(strict_types=1);

/** @var string $query */
/** @var list<array<string, mixed>> $matches */
/** @var array<string, mixed>|null $detail */
/** @var list<array{item: array<string, mixed>, label: string}> $lines */
/** @var list<array<string, mixed>> $organizations */
/** @var list<array<string, mixed>> $conflicts */
/** @var array<string, bool> $errors */
/** @var mixed $flash */
/** @var string $labelWidth */
/** @var string $labelHeight */

$query = $query ?? '';
$matches = $matches ?? [];
$detail = $detail ?? null;
$lines = $lines ?? [];
$organizations = $organizations ?? [];
$conflicts = $conflicts ?? [];
$errors = $errors ?? [];
$equipment = is_array($detail['equipment'] ?? null) ? $detail['equipment'] : null;
?>
<section class="space-y-6">
    <div>
        <a href="/?route=admin" class="link text-sm"><?= e(__('equipment.back')) ?></a>
        <h1 class="page-head"><?= e(__('equipment.title')) ?></h1>
        <p class="mt-1 text-slate-600"><?= e(__('equipment.subtitle')) ?></p>
    </div>

    <?php if (is_string($flash) && $flash !== ''): ?>
        <div class="alert alert-success" role="status"><?= e(__($flash)) ?></div>
    <?php endif; ?>
    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p><?= e(__((string) $key)) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="get" action="/" class="card p-4 flex flex-wrap gap-3 items-end" role="search">
        <input type="hidden" name="route" value="admin/equipment">
        <label class="block grow" for="equipment-serial">
            <span class="mb-1 block text-sm font-medium text-slate-700"><?= e(__('equipment.serial')) ?></span>
            <input id="equipment-serial" name="q" value="<?= e($query) ?>" class="form-input font-mono" list="equipment-suggestions" data-equipment-search autocomplete="off">
            <datalist id="equipment-suggestions"></datalist>
        </label>
        <button type="submit" class="btn btn-primary"><?= e(__('equipment.search')) ?></button>
    </form>

    <?php if ($query !== '' && $equipment === null): ?>
        <section class="card p-5 space-y-3">
            <h2 class="text-base font-medium"><?= e(__('equipment.matches')) ?></h2>
            <?php if ($matches === []): ?>
                <p class="text-sm text-slate-500"><?= e(__('equipment.empty')) ?></p>
            <?php else: ?>
                <form method="post" action="/?route=admin/equipment/labels" class="space-y-3">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <ul class="space-y-2 text-sm">
                        <?php foreach ($matches as $match): ?>
                            <li class="flex flex-wrap items-center gap-3 rounded border border-slate-100 px-3 py-2">
                                <input type="checkbox" name="ids[]" value="<?= (int) $match['id'] ?>" aria-label="<?= e(__('equipment.select')) ?>">
                                <a class="link font-mono" href="/?route=admin/equipment&amp;id=<?= (int) $match['id'] ?>"><?= e((string) ($match['serial_number'] ?? '')) ?></a>
                                <span><?= e((string) $match['product_name']) ?></span>
                                <span class="text-slate-500"><?= e((string) $match['model']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <button type="submit" class="btn btn-ghost"><?= e(__('equipment.labels_submit')) ?></button>
                </form>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($equipment !== null): ?>
        <?php $revoked = ($equipment['public_code_revoked_at'] ?? null) !== null; ?>
        <section class="card p-5 space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-lg font-medium"><?= e((string) $equipment['product_name']) ?></h2>
                    <p class="text-sm text-slate-600">
                        <?= e((string) $equipment['brand']) ?>
                        · <?= e((string) $equipment['model']) ?>
                        <?php if ((string) ($equipment['item_number'] ?? '') !== ''): ?>
                            · <?= e((string) $equipment['item_number']) ?>
                        <?php endif; ?>
                    </p>
                    <p class="mt-1 font-mono text-sm"><?= e((string) ($equipment['serial_number'] ?? '')) ?></p>
                </div>
                <p class="text-sm">
                    <span class="text-slate-500"><?= e(__('equipment.public_code')) ?>:</span>
                    <span class="font-mono"><?= e((string) $equipment['public_code']) ?></span>
                    · <?= e($revoked ? __('equipment.revoked') : __('equipment.active')) ?>
                </p>
            </div>

            <p class="text-sm">
                <span class="font-medium"><?= e(__('equipment.current')) ?>:</span>
                <?= e(__((string) ($detail['state_key'] ?? 'equipment.state.none'))) ?>
            </p>

            <div class="flex flex-wrap gap-2">
                <form method="post" action="/?route=admin/equipment/labels">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="ids[]" value="<?= (int) $equipment['id'] ?>">
                    <button type="submit" class="btn btn-ghost" <?= $revoked ? 'disabled' : '' ?>><?= e(__('equipment.labels_one')) ?></button>
                </form>
                <form method="post" action="/?route=admin/equipment/regenerate" data-confirm="<?= e(__('equipment.confirm.regenerate')) ?>" onsubmit="return confirm(this.dataset.confirm);">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="id" value="<?= (int) $equipment['id'] ?>">
                    <button type="submit" class="btn btn-ghost"><?= e(__('equipment.regenerate')) ?></button>
                </form>
                <?php if (!$revoked): ?>
                    <form method="post" action="/?route=admin/equipment/revoke" data-confirm="<?= e(__('equipment.confirm.revoke')) ?>" onsubmit="return confirm(this.dataset.confirm);">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="id" value="<?= (int) $equipment['id'] ?>">
                        <button type="submit" class="btn btn-accent"><?= e(__('equipment.revoke')) ?></button>
                    </form>
                <?php endif; ?>
            </div>

            <form method="post" action="/?route=admin/equipment/organization" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="id" value="<?= (int) $equipment['id'] ?>">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700"><?= e(__('equipment.organization')) ?></span>
                    <select name="organization_id" class="form-input">
                        <option value=""><?= e(__('equipment.organization_none')) ?></option>
                        <?php foreach ($organizations as $org): ?>
                            <option value="<?= (int) $org['id'] ?>" <?= (int) ($equipment['organization_id'] ?? 0) === (int) $org['id'] ? 'selected' : '' ?>>
                                <?= e((string) $org['name']) ?> (<?= e(__('org.type.' . (string) $org['type'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="btn btn-ghost"><?= e(__('equipment.save_organization')) ?></button>
            </form>
        </section>

        <section class="card p-5 space-y-3">
            <h2 class="text-base font-medium"><?= e(__('equipment.timeline')) ?></h2>
            <?php if ($lines === []): ?>
                <p class="text-sm text-slate-500"><?= e(__('equipment.timeline.empty')) ?></p>
            <?php else: ?>
                <ol class="space-y-2 text-sm">
                    <?php foreach ($lines as $line): ?>
                        <?php $item = $line['item']; ?>
                        <li class="flex flex-wrap items-center justify-between gap-2 rounded border border-slate-100 px-3 py-2">
                            <a class="link" href="<?= e((string) $item['href']) ?>"><?= e($line['label']) ?></a>
                            <time class="text-xs text-slate-500" datetime="<?= e((string) $item['at']) ?>"><?= e(format_date((string) $item['at'])) ?></time>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="card p-5 space-y-3">
        <h2 class="text-base font-medium"><?= e(__('equipment.label_size')) ?></h2>
        <form method="post" action="/?route=admin/equipment/label-size" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700"><?= e(__('equipment.label_width')) ?></span>
                <input name="label_width_mm" type="number" min="30" max="100" step="0.1" required value="<?= e((string) $labelWidth) ?>" class="form-input w-28">
            </label>
            <label class="block">
                <span class="mb-1 block text-sm font-medium text-slate-700"><?= e(__('equipment.label_height')) ?></span>
                <input name="label_height_mm" type="number" min="20" max="70" step="0.1" required value="<?= e((string) $labelHeight) ?>" class="form-input w-28">
            </label>
            <button type="submit" class="btn btn-ghost"><?= e(__('equipment.label_save')) ?></button>
        </form>
    </section>

    <section class="card p-5 space-y-3">
        <h2 class="text-base font-medium"><?= e(__('equipment.conflicts')) ?></h2>
        <?php if ($conflicts === []): ?>
            <p class="text-sm text-slate-500"><?= e(__('equipment.conflict.empty')) ?></p>
        <?php else: ?>
            <ul class="space-y-2 text-sm">
                <?php foreach ($conflicts as $conflict): ?>
                    <?php
                    $type = (string) $conflict['conflict_type'];
                    $fields = array_filter(explode(',', (string) ($conflict['detail'] ?? '')));
                    $fieldLabels = [];
                    foreach ($fields as $field) {
                        $fieldKey = 'equipment.field.' . $field;
                        $fieldLabels[] = __($fieldKey) === $fieldKey ? $field : __($fieldKey);
                    }
                    ?>
                    <li class="rounded border border-slate-100 px-3 py-2">
                        <p><?= e(__('equipment.conflict.' . $type, [
                            'serial' => (string) ($conflict['serial_number'] ?? ''),
                            'product' => (string) ($conflict['product_id'] ?? ''),
                        ])) ?></p>
                        <?php if ($fieldLabels !== []): ?>
                            <p class="text-xs text-slate-500"><?= e(implode(', ', $fieldLabels)) ?></p>
                        <?php endif; ?>
                        <p class="text-xs text-slate-400"><?= e(format_date((string) ($conflict['created_at'] ?? ''))) ?></p>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</section>
<script>
(function () {
    var input = document.querySelector('[data-equipment-search]');
    var list = document.getElementById('equipment-suggestions');
    if (!input || !list) return;
    var timer = null;
    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
            var q = input.value.trim();
            if (q.length < 2) return;
            fetch('/?route=admin/equipment/suggest&q=' + encodeURIComponent(q), {headers: {Accept: 'application/json'}})
                .then(function (res) { return res.ok ? res.json() : null; })
                .then(function (data) {
                    if (!data) return;
                    list.innerHTML = '';
                    (data.suggestions || []).forEach(function (row) {
                        var opt = document.createElement('option');
                        opt.value = row.serial_number || '';
                        opt.label = row.product_name || '';
                        list.appendChild(opt);
                    });
                })
                .catch(function () {});
        }, 200);
    });
})();
</script>
