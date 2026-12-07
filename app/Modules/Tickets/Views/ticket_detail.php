<?php
declare(strict_types=1);

/** @var array<string, mixed> $ticket */
/** @var list<array<string, mixed>> $messages */
/** @var list<array<string, mixed>> $attachments */
/** @var list<string> $statuses */
/** @var list<string> $agents */
/** @var list<array<string, mixed>> $staffUsers */
/** @var bool $canClaim */
/** @var int $newCount */
/** @var list<array<string, mixed>> $rmaRecords */
/** @var list<array<string, mixed>> $participants */
/** @var list<array<string, mixed>> $organizations */
/** @var list<array<string, mixed>> $events */
/** @var list<array<string, mixed>> $invites */
/** @var list<string> $participantRoles */
/** @var list<string> $visibilityOptions */
/** @var bool $isDistributorPortal */
/** @var mixed $flash */
/** @var array<string, bool> $errors */

$ticket = $ticket ?? [];
$messages = $messages ?? [];
$attachments = $attachments ?? [];
$rmaRecords = $rmaRecords ?? [];
$participants = $participants ?? [];
$organizations = $organizations ?? [];
$events = $events ?? [];
$invites = $invites ?? [];
$participantRoles = $participantRoles ?? \App\Models\TicketParticipant::ROLES;
$visibilityOptions = $visibilityOptions ?? \App\Helpers\Visibility::ALL;
$statuses = $statuses ?? \App\Models\Ticket::STATUSES;
$agents = $agents ?? \App\Models\Ticket::AGENTS;
$staffUsers = $staffUsers ?? [];
$canClaim = !empty($canClaim);
$newCount = $newCount ?? 0;
$errors = $errors ?? [];
$isDistributorPortal = !empty($isDistributorPortal);
$successKey = match ($flash ?? null) {
    'status' => 'admin.success.status',
    'reply' => 'admin.success.reply',
    'note' => 'admin.success.note',
    'assigned' => 'admin.success.assigned',
    'claimed' => 'admin.success.claimed',
    'participant', 'participant_removed' => 'org.success.participant',
    'invite' => 'admin.success.invite',
    'invite_revoked' => 'admin.success.invite_revoked',
    default => $flash ? 'admin.success.generic' : null,
};
?>
<section class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="/?route=admin" class="link text-sm" data-i18n="common.back">Voltar</a>
            <h1 class="page-head" data-i18n="admin.ticket_detail">Detalhe do chamado</h1>
        </div>
        <div class="flex flex-wrap items-center gap-3">
            <?php if (!$isDistributorPortal): ?>
                <div class="notice-new">
                    <span data-i18n="admin.new_tickets">Novos tickets</span>
                    <span class="badge-count"><?= (int) $newCount ?></span>
                </div>
                <a href="/?route=rma/create&amp;ticket_id=<?= (int) $ticket['id'] ?>"
                   class="btn btn-accent"
                   data-i18n="admin.generate_rma">Gerar RMA</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e($key) ?>"><?= e($key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($successKey): ?>
        <div class="alert alert-success" data-i18n="<?= e($successKey) ?>">OK</div>
    <?php endif; ?>

    <div class="grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <article class="card space-y-6 p-6">
            <header class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-4">
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.protocol">Protocolo</p>
                    <p class="font-mono text-xl font-semibold"><?= e((string) $ticket['protocol']) ?></p>
                    <p class="mt-1 text-sm text-slate-600"><?= e((string) $ticket['company_name']) ?> — <?= e((string) $ticket['contact_person']) ?></p>
                </div>
                <?php $ticketCode = status_code($ticket); ?>
                <span class="status-pill" data-status="<?= e($ticketCode) ?>" data-i18n="tickets.status.<?= e($ticketCode) ?>"><?= e(__('tickets.status.' . $ticketCode)) ?></span>
            </header>

            <div class="grid gap-4 text-sm sm:grid-cols-2">
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.email">E-mail</p>
                    <p class="mt-1"><?= e((string) $ticket['email']) ?></p>
                </div>
                <div>
                    <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="client.phone">Telefone</p>
                    <p class="mt-1"><?= e(format_phone((string) $ticket['phone'])) ?></p>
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

            <?php if ($events !== []): ?>
                <section>
                    <h2 class="mb-3 text-base font-medium text-slate-900" data-i18n="client.events">Eventos</h2>
                    <ol class="space-y-2 text-sm text-slate-700">
                        <?php foreach ($events as $ev): ?>
                            <?php $eventVis = \App\Helpers\Visibility::normalize((string) ($ev['visibility'] ?? '')); ?>
                            <li>
                                <time class="text-xs text-slate-400" title="<?= e(format_date($ev['created_at'] ?? '')) ?>"><?= e(format_date($ev['created_at'] ?? '')) ?></time>
                                — <?= e(event_text($ev)) ?>
                                <span class="text-xs text-slate-400" data-i18n="visibility.<?= e($eventVis) ?>">(<?= e(__('visibility.' . $eventVis)) ?>)</span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </section>
            <?php endif; ?>

            <section>
                <h2 class="mb-3 text-base font-medium text-slate-900" data-i18n="client.timeline">Histórico do chamado</h2>
                <ol class="space-y-3 border-l-2 border-slate-200 pl-4">
                    <?php if ($messages === []): ?>
                        <li class="text-sm text-slate-500" data-i18n="client.timeline_empty">Nenhuma mensagem ainda.</li>
                    <?php else: ?>
                        <?php foreach ($messages as $msg): ?>
                            <?php
                            $msgVis = \App\Helpers\Visibility::normalize((string) ($msg['visibility'] ?? ''));
                            $isInternal = !empty($msg['is_internal']) || $msgVis === 'internal';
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
                                            · <span data-i18n="visibility.<?= e($msgVis) ?>"><?= e(__('visibility.' . $msgVis)) ?></span>
                                        </span>
                                        <time title="<?= e(format_date($msg['created_at'] ?? '')) ?>"><?= e(format_date($msg['created_at'] ?? '')) ?></time>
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
                                <a class="link" href="/?route=file/download&amp;id=<?= (int) $file['id'] ?>" rel="noopener">
                                    <?= e((string) $file['file_name']) ?>
                                </a>
                                <span class="text-slate-400">· <?= e((string) ($file['file_type'] ?: '')) ?> · <time title="<?= e(format_date($file['uploaded_at'] ?? '')) ?>"><?= e(format_date($file['uploaded_at'] ?? '')) ?></time></span>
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
                                <a class="link font-mono" href="/?route=rma/print&amp;id=<?= (int) $rmaRow['id'] ?>">
                                    RMA <?= e((string) $rmaRow['rma_number']) ?>
                                </a>
                                <span class="text-slate-400">· <?= e(format_date($rmaRow['date_issued'] ?? '', 'date')) ?> · <?= e((string) $rmaRow['action_required']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <section>
                <h2 class="mb-3 text-base font-medium text-slate-900" data-i18n="org.participants">Participantes do chamado</h2>
                <?php if (!empty($ticket['sales_channel'])): ?>
                    <p class="mb-3 text-xs text-slate-500">
                        <span data-i18n="org.sales_channel">Canal comercial</span>:
                        <span data-i18n="org.channel.<?= e((string) $ticket['sales_channel']) ?>"><?= e(__('org.channel.' . (string) $ticket['sales_channel'])) ?></span>
                        <?php if (!empty($ticket['opened_by_channel'])): ?>
                            · <span data-i18n="client.opened_by_channel">Canal de abertura</span>:
                            <span data-i18n="client.channel.<?= e((string) $ticket['opened_by_channel']) ?>"><?= e(__('client.channel.' . (string) $ticket['opened_by_channel'])) ?></span>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>
                <ul class="space-y-2 text-sm">
                    <?php if ($participants === []): ?>
                        <li class="text-slate-500" data-i18n="org.participants_empty">Nenhum participante vinculado.</li>
                    <?php else: ?>
                        <?php foreach ($participants as $p): ?>
                            <li class="flex flex-wrap items-center justify-between gap-2 rounded border border-slate-100 px-3 py-2">
                                <span>
                                    <strong data-i18n="org.role.<?= e((string) $p['participant_role']) ?>"><?= e(__('org.role.' . (string) $p['participant_role'])) ?></strong>
                                    · <?= e((string) ($p['organization_name'] ?: '—')) ?>
                                    <?php if (!empty($p['contact_name'])): ?> · <?= e((string) $p['contact_name']) ?><?php endif; ?>
                                </span>
                                <?php if (!$isDistributorPortal): ?>
                                    <form method="post" action="/?route=admin/participant/remove">
                                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                                        <input type="hidden" name="participant_id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="link text-xs" data-i18n="org.detach">Desvincular</button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
                <?php if (!$isDistributorPortal): ?>
                    <form method="post" action="/?route=admin/participant/add" class="mt-4 grid gap-3 sm:grid-cols-3">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                        <select name="organization_id" class="form-input" required>
                            <option value="" data-i18n="tickets.org_placeholder"><?= e(__('tickets.org_placeholder')) ?></option>
                            <?php foreach ($organizations as $org): ?>
                                <option value="<?= (int) $org['id'] ?>"><?= e((string) $org['name']) ?> (<?= e(__('org.type.' . (string) $org['type'])) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <select name="participant_role" class="form-input" required>
                            <?php foreach ($participantRoles as $role): ?>
                                <option value="<?= e($role) ?>" data-i18n="org.role.<?= e($role) ?>"><?= e(__('org.role.' . $role)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-ghost" data-i18n="org.add_participant">Adicionar participante</button>
                    </form>
                <?php endif; ?>
            </section>

            <?php if (!$isDistributorPortal): ?>
                <section>
                    <h2 class="mb-3 text-base font-medium text-slate-900" data-i18n="admin.invites">Convites de acesso</h2>
                    <ul class="space-y-2 text-sm">
                        <?php if ($invites === []): ?>
                            <li class="text-slate-500" data-i18n="admin.invites_empty">Nenhum convite emitido.</li>
                        <?php else: ?>
                            <?php foreach ($invites as $inv): ?>
                                <li class="flex flex-wrap items-center justify-between gap-2 rounded border border-slate-100 px-3 py-2">
                                    <span>
                                        <?= e((string) ($inv['email'] ?: '—')) ?>
                                        · <span data-i18n="client.channel.<?= e((string) ($inv['viewer_role'] ?? 'end_customer')) ?>"><?= e(__('client.channel.' . (string) ($inv['viewer_role'] ?? 'end_customer'))) ?></span>
                                        · <time title="<?= e(format_date($inv['expires_at'] ?? '')) ?>"><?= e(format_date($inv['expires_at'] ?? '')) ?></time>
                                        <?php if (!empty($inv['revoked_at'])): ?>
                                            · <span class="text-amber-700" data-i18n="admin.invite_revoked">Revogado</span>
                                        <?php endif; ?>
                                    </span>
                                    <?php if (empty($inv['revoked_at'])): ?>
                                        <form method="post" action="/?route=admin/invite/revoke">
                                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                                            <input type="hidden" name="token_id" value="<?= (int) $inv['id'] ?>">
                                            <button type="submit" class="link text-xs" data-i18n="admin.revoke_invite">Revogar</button>
                                        </form>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </ul>
                    <form method="post" action="/?route=admin/invite" class="mt-4 grid gap-3 sm:grid-cols-3">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                        <input type="email" name="invite_email" required class="form-input" placeholder="email@exemplo.com">
                        <select name="viewer_role" class="form-input">
                            <option value="end_customer" data-i18n="client.channel.end_customer">Cliente final</option>
                            <option value="distributor" data-i18n="client.channel.distributor">Distribuidor</option>
                        </select>
                        <button type="submit" class="btn btn-ghost" data-i18n="admin.create_invite">Criar convite</button>
                    </form>
                </section>
            <?php endif; ?>
        </article>

        <aside class="space-y-6">
            <?php if (!$isDistributorPortal): ?>
                <form method="post" action="/?route=admin/status" class="card space-y-4 p-5">
                    <h2 class="text-base font-medium text-slate-900" data-i18n="admin.change_status">Alterar status</h2>
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="common.status">Status</span>
                        <select name="status" class="form-input" required>
                            <?php foreach ($statuses as $st): ?>
                                <option value="<?= e($st) ?>" <?= $ticketCode === $st ? 'selected' : '' ?> data-i18n="tickets.status.<?= e($st) ?>"><?= e(__('tickets.status.' . $st)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="tickets.close_reason_label"><?= e(__('tickets.close_reason_label')) ?></span>
                        <select name="close_reason" class="form-input">
                            <?php foreach (\App\Modules\Tickets\Services\TicketStatus::CLOSE_REASONS as $reason): ?>
                                <option value="<?= e($reason) ?>" <?= (\App\Modules\Tickets\Services\TicketStatus::reasonOf($ticket) ?? '') === $reason ? 'selected' : '' ?> data-i18n="tickets.close_reason.<?= e($reason) ?>"><?= e(__('tickets.close_reason.' . $reason)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" class="btn btn-primary" data-i18n="common.save">Salvar</button>
                </form>

                <form method="post" action="/?route=admin/assign" class="card space-y-4 p-5">
                    <h2 class="text-base font-medium text-slate-900" data-i18n="admin.assign_ticket">Atribuir responsável</h2>
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.assigned_to">Atendente responsável</span>
                        <select name="assigned_user_id" class="form-input">
                            <option value="0">—</option>
                            <?php foreach ($staffUsers as $staff): ?>
                                <option value="<?= (int) $staff['id'] ?>"
                                    <?= (int) ($ticket['assigned_to_user_id'] ?? 0) === (int) $staff['id'] ? 'selected' : '' ?>>
                                    <?= e((string) $staff['name']) ?> (<?= e((string) $staff['email']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php if (!empty($ticket['assigned_at'])): ?>
                        <p class="text-xs text-slate-500">
                            <span data-i18n="admin.assigned_at">Atribuído em</span>:
                            <time title="<?= e(format_date($ticket['assigned_at'] ?? '')) ?>"><?= e(format_date($ticket['assigned_at'] ?? '')) ?></time>
                        </p>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary" data-i18n="admin.save_assignment">Salvar atribuição</button>
                </form>

                <?php if ($canClaim): ?>
                    <form method="post" action="/?route=admin/claim" class="card space-y-3 p-5"
                          onsubmit="return confirm(window.I18n ? I18n.t('tickets.confirm.claim') : 'Assumir este chamado?');">
                        <h2 class="text-base font-medium text-slate-900" data-i18n="admin.claim_ticket">Assumir chamado</h2>
                        <p class="text-sm text-slate-600" data-i18n="admin.claim_help">
                            Este chamado está sem responsável. Você pode assumi-lo agora.
                        </p>
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                        <button type="submit" class="btn btn-accent" data-i18n="admin.claim_now">Assumir agora</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <form method="post" action="/?route=admin/reply" class="card space-y-4 p-5">
                <h2 class="text-base font-medium text-slate-900" data-i18n="<?= $isDistributorPortal ? 'admin.reply_distributor' : 'admin.reply_client' ?>">
                    <?= $isDistributorPortal ? 'Enviar mensagem' : 'Responder ao cliente' ?>
                </h2>
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="ticket_id" value="<?= (int) $ticket['id'] ?>">
                <?php if (!$isDistributorPortal): ?>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.assigned_to">Atendente responsável</span>
                        <select name="agent_name" class="form-input" required>
                            <?php foreach ($agents as $agent): ?>
                                <option value="<?= e($agent) ?>" <?= ($ticket['assigned_to'] ?? '') === $agent ? 'selected' : '' ?>><?= e($agent) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                <?php endif; ?>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="client.new_message">Mensagem</span>
                    <textarea name="message" rows="4" required minlength="3" class="form-input"></textarea>
                </label>
                <?php if (!$isDistributorPortal): ?>
                    <label class="block">
                        <span class="mb-1 block text-sm font-medium text-slate-700" data-i18n="admin.visibility">Visibilidade</span>
                        <select name="visibility" class="form-input">
                            <?php foreach ($visibilityOptions as $vis): ?>
                                <option value="<?= e($vis) ?>" <?= \App\Helpers\Visibility::normalize($vis) === 'all' ? 'selected' : '' ?> data-i18n="visibility.<?= e(\App\Helpers\Visibility::normalize($vis)) ?>"><?= e(__('visibility.' . \App\Helpers\Visibility::normalize($vis))) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="checkbox" name="is_internal" value="1" class="rounded border-slate-300">
                        <span data-i18n="admin.internal_note">Nota interna</span>
                    </label>
                    <p class="text-xs text-slate-500" data-i18n="admin.internal_hint">Notas internas ficam visíveis apenas para a equipe Prime Life Science.</p>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary" data-i18n="common.submit">Enviar</button>
            </form>
        </aside>
    </div>
</section>
