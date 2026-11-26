<?php
declare(strict_types=1);

/** @var array<string, mixed> $ticket */
/** @var list<array<string, mixed>> $messages */
/** @var list<array<string, mixed>> $attachments */
/** @var list<string> $statuses */
/** @var list<string> $agents */
/** @var int $newCount */
/** @var list<array<string, mixed>> $rmaRecords */
/** @var mixed $flash */
/** @var array<string, bool> $errors */

$ticket = $ticket ?? [];
$messages = $messages ?? [];
$attachments = $attachments ?? [];
$rmaRecords = $rmaRecords ?? [];
$statuses = $statuses ?? \App\Models\Ticket::STATUSES;
$agents = $agents ?? \App\Models\Ticket::AGENTS;
$newCount = $newCount ?? 0;
$errors = $errors ?? [];
$successKey = match ($flash ?? null) {
    'status' => 'admin.success.status',
    'reply' => 'admin.success.reply',
    'note' => 'admin.success.note',
    default => $flash ? 'admin.success.generic' : null,
};
?>
<section class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="/?route=admin" class="text-sm text-sky-700 hover:underline" data-i18n="common.back">Voltar</a>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-slate-900" data-i18n="admin.ticket_detail">Detalhe do chamado</h1>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-sm">
                <span data-i18n="admin.new_tickets">Novos tickets</span>
                <span class="rounded-full bg-amber-500 px-2 py-0.5 text-xs font-bold text-white"><?= (int) $newCount ?></span>
            </div>
            <a href="/?route=rma/create&amp;ticket_id=<?= (int) $ticket['id'] ?>"
               class="rounded bg-sky-700 px-4 py-2 text-sm font-medium text-white hover:bg-sky-800"
               data-i18n="admin.generate_rma">Gerar RMA</a>
        </div>
    </div>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($successKey): ?>
        <div class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800" data-i18n="<?= e($successKey) ?>">OK</div>
    <?php endif; ?>

    <div class="grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <article class="space-y-6 rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
            <header class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.protocol">Protocolo</p>
                    <p class="font-mono text-xl font-semibold"><?= e((string) $ticket['protocol']) ?></p>
                    <p class="mt-1 text-sm text-slate-600"><?= e((string) $ticket['company_name']) ?> — <?= e((string) $ticket['contact_person']) ?></p>
                </div>
                <span class="status-pill" data-i18n="status.<?= e((string) $ticket['status']) ?>"><?= e((string) $ticket['status']) ?></span>
            </header>

            <div class="grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.email">E-mail</p>
                    <p class="mt-1"><?= e((string) $ticket['email']) ?></p>
                </div>
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.phone">Telefone</p>
                    <p class="mt-1"><?= e((string) $ticket['phone']) ?></p>
                </div>
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.product_name">Nome do produto</p>
                    <p class="mt-1"><?= e((string) $ticket['product_name']) ?> (<?= e((string) $ticket['brand']) ?> / <?= e((string) $ticket['model']) ?>)</p>
                </div>
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.serial_number">Número de série</p>
                    <p class="mt-1 font-mono"><?= e((string) $ticket['serial_number']) ?></p>
                </div>
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.item_number">Item Number</p>
                    <p class="mt-1"><?= e((string) ($ticket['item_number'] ?: '—')) ?></p>
                </div>
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.purchase_origin">Origem da compra</p>
                    <p class="mt-1"><?= e((string) $ticket['purchase_origin']) ?></p>
                </div>
                <div class="sm:col-span-2">
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.issue_description">Descreva o problema</p>
                    <p class="mt-1 whitespace-pre-wrap"><?= e((string) $ticket['issue_description']) ?></p>
                </div>
            </div>

            <section>
                <h2 class="mb-3 text-base font-medium text-slate-900" data-i18n="client.timeline">Histórico do chamado</h2>
                <ol class="space-y-3 border-l-2 border-slate-200 pl-4">
                    <?php if ($messages === []): ?>
                        <li class="text-sm text-slate-500" data-i18n="client.timeline_empty">Nenhuma mensagem ainda.</li>
                    <?php else: ?>
                        <?php foreach ($messages as $msg): ?>
                            <?php
                            $isInternal = !empty($msg['is_internal']);
                            $dot = $isInternal ? 'bg-amber-500' : ($msg['sender_type'] === 'AGENT' ? 'bg-sky-600' : 'bg-slate-400');
                            ?>
                            <li class="relative">
                                <span class="absolute -left-[1.35rem] top-1.5 h-2.5 w-2.5 rounded-full <?= $dot ?>"></span>
                                <div class="rounded border px-3 py-2 <?= $isInternal ? 'border-amber-200 bg-amber-50' : 'border-slate-100 bg-slate-50' ?>">
                                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                                        <span>
                                            <?= e((string) $msg['sender_name']) ?>
                                            ·
                                            <?php if ($isInternal): ?>
                                                <span class="font-semibold text-amber-700" data-i18n="admin.internal_badge">Nota interna</span>
                                            <?php else: ?>
                                                <span data-i18n="<?= $msg['sender_type'] === 'AGENT' ? 'client.sender_agent' : 'client.sender_client' ?>">
                                                    <?= $msg['sender_type'] === 'AGENT' ? 'Atendente' : 'Cliente' ?>
                                                </span>
                                            <?php endif; ?>
                                        </span>
                                        <time datetime="<?= e((string) $msg['created_at']) ?>"><?= e((string) $msg['created_at']) ?></time>
                                    </div>
                                    <p class="mt-2 whitespace-pre-wrap text-sm text-slate-800"><?= e((string) $msg['message']) ?></p>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ol>
            </section>

            <?php if ($attachments !== []): ?>
                <section>
                    <h2 class="mb-3 text-base font-medium text-slate-900" data-i18n="client.attachments_list">Anexos</h2>
                    <ul class="space-y-2 text-sm">
                        <?php foreach ($attachments as $file): ?>
                            <li>
                                <a class="text-sky-700 hover:underline" href="/<?= e(ltrim((string) $file['file_path'], '/')) ?>" target="_blank" rel="noopener">
                                    <?= e((string) $file['file_name']) ?>
                                </a>
                                <span class="text-slate-400">· <?= e((string) ($file['file_type'] ?: '')) ?> · <?= e((string) $file['uploaded_at']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <?php if ($rmaRecords !== []): ?>
                <section>
                    <h2 class="mb-3 text-base font-medium text-slate-900" data-i18n="rma.linked_list">RMAs vinculados</h2>
                    <ul class="space-y-2 text-sm">
                        <?php foreach ($rmaRecords as $rmaRow): ?>
                            <li>
                                <a class="font-mono text-sky-700 hover:underline" href="/?route=rma/print&amp;id=<?= (int) $rmaRow['id'] ?>">
                                    RMA <?= e((string) $rmaRow['rma_number']) ?>
                                </a>
                                <span class="text-slate-400">· <?= e((string) $rmaRow['date_issued']) ?> · <?= e((string) $rmaRow['action_required']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>
        </article>

        <aside class="space-y-6">
            <form method="post" action="/?route=admin/status" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm space-y-4">
                <h2 class="text-base font-medium text-slate-900" data-i18n="admin.change_status">Alterar status</h2>
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="common.status">Status</span>
                    <select name="status" class="form-input" required>
                        <?php foreach ($statuses as $st): ?>
                            <option value="<?= e($st) ?>" <?= ($ticket['status'] ?? '') === $st ? 'selected' : '' ?> data-i18n="status.<?= e($st) ?>"><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.assigned_to">Atendente responsável</span>
                    <select name="assigned_to" class="form-input">
                        <option value="">—</option>
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?= e($agent) ?>" <?= ($ticket['assigned_to'] ?? '') === $agent ? 'selected' : '' ?>><?= e($agent) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800" data-i18n="common.save">Salvar</button>
            </form>

            <form method="post" action="/?route=admin/reply" class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm space-y-4">
                <h2 class="text-base font-medium text-slate-900" data-i18n="admin.reply_client">Responder ao cliente</h2>
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.assigned_to">Atendente responsável</span>
                    <select name="agent_name" class="form-input" required>
                        <?php foreach ($agents as $agent): ?>
                            <option value="<?= e($agent) ?>" <?= ($ticket['assigned_to'] ?? '') === $agent ? 'selected' : '' ?>><?= e($agent) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.new_message">Mensagem</span>
                    <textarea name="message" rows="4" required minlength="3" class="form-input"></textarea>
                </label>
                <label class="flex items-center gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="is_internal" value="1" class="rounded border-slate-300">
                    <span data-i18n="admin.internal_note">Nota interna</span>
                </label>
                <p class="text-xs text-slate-500" data-i18n="admin.internal_hint">Notas internas ficam visíveis apenas para a equipe Prime Life Science.</p>
                <button type="submit" class="rounded bg-sky-700 px-4 py-2 text-sm font-medium text-white hover:bg-sky-800" data-i18n="common.submit">Enviar</button>
            </form>
        </aside>
    </div>
</section>
