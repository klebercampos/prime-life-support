<?php
declare(strict_types=1);

/** @var array<string, mixed> $ticket */
/** @var list<array<string, mixed>> $messages */
/** @var list<array<string, mixed>> $attachments */
/** @var list<array<string, mixed>> $staffUsers */
/** @var bool $canClaim */
/** @var bool $canAssign */
/** @var bool $canStatus */
/** @var bool $canMerge */
/** @var bool $canIssueRma */
/** @var string $rmaIssueReason */
/** @var bool $canUndo */
/** @var bool $canReply */
/** @var bool $canNote */
/** @var list<string> $statusOptions */
/** @var list<array<string, mixed>> $replyRecipients */
/** @var string $itemNumber */
/** @var array{id: int, protocol: string}|null $duplicateTicket */
/** @var array{id: int, protocol: string}|null $mergedInto */
/** @var list<array{id: int, protocol: string}> $mergedSources */
/** @var array<int, string> $originProtocols */
/** @var string $activeTab */
/** @var bool $openMerge */
/** @var list<array<string, mixed>> $rmaRecords */
/** @var list<array<string, mixed>> $participants */
/** @var list<array<string, mixed>> $events */
/** @var list<array<string, mixed>> $invites */
/** @var list<string> $participantRoles */
/** @var bool $isDistributorPortal */
/** @var mixed $flash */
/** @var array<string, bool> $errors */

$ticket = $ticket ?? [];
$messages = $messages ?? [];
$attachments = $attachments ?? [];
$rmaRecords = $rmaRecords ?? [];
$participants = $participants ?? [];
$events = $events ?? [];
$invites = $invites ?? [];
$participantRoles = $participantRoles ?? ['requester', 'end_customer', 'distributor', 'observer'];
$staffUsers = $staffUsers ?? [];
$statusOptions = $statusOptions ?? [];
$replyRecipients = $replyRecipients ?? [];
$mergedSources = $mergedSources ?? [];
$originProtocols = $originProtocols ?? [];
$itemNumber = $itemNumber ?? '';
$activeTab = $activeTab ?? 'conversation';
$errors = $errors ?? [];
$canClaim = !empty($canClaim);
$canAssign = !empty($canAssign);
$canStatus = !empty($canStatus);
$canMerge = !empty($canMerge);
$canIssueRma = !empty($canIssueRma);
$rmaIssueReason = (string) ($rmaIssueReason ?? '');
$canUndo = !empty($canUndo);
$canReply = !empty($canReply);
$canNote = !empty($canNote);
$openMerge = !empty($openMerge);
$isDistributorPortal = !empty($isDistributorPortal);
$ticketId = (int) ($ticket['id'] ?? 0);
$ticketCode = status_code($ticket);
$assigneeName = trim((string) ($ticket['assigned_to'] ?? ''));
$successKey = match ($flash ?? null) {
    'status' => 'tickets.success.status',
    'reply' => 'tickets.success.reply',
    'note' => 'tickets.success.note',
    'assigned' => 'tickets.success.assigned',
    'claimed' => 'tickets.success.claimed',
    'participant' => 'tickets.success.participant',
    'participant_removed' => 'tickets.success.participant_removed',
    'invite' => 'tickets.success.invite',
    'invite_revoked' => 'tickets.success.invite_revoked',
    'merged' => 'tickets.success.merged',
    'undone' => 'tickets.success.undone',
    default => null,
};
$tabs = ['conversation', 'details', 'attachments', 'activity', 'rma', 'participants'];
$translated = static function (string $key): string {
    $text = __($key);

    return $text === $key ? '' : $text;
};
$bytes = static function (int $size): string {
    if ($size < 1024) {
        return $size . ' B';
    }
    if ($size < 1048576) {
        return number_format($size / 1024, 1, '.', '') . ' KB';
    }

    return number_format($size / 1048576, 1, '.', '') . ' MB';
};
$originOf = static function (array $row) use ($originProtocols): string {
    $originId = (int) ($row['origin_ticket_id'] ?? 0);
    $protocol = $originProtocols[$originId] ?? '';
    if ($protocol === '') {
        return '';
    }

    return str_replace('{protocol}', $protocol, __('tickets.origin'));
};
?>
<section class="ticket-page space-y-4">
    <p><a href="/?route=admin" class="link text-sm" data-i18n="tickets.back"><?= e(__('tickets.back')) ?></a></p>

    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e((string) $key) ?>"><?= e(__((string) $key)) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($successKey): ?>
        <div class="alert alert-success" role="status" data-i18n="<?= e($successKey) ?>"><?= e(__($successKey)) ?></div>
    <?php endif; ?>

    <?php if (is_array($duplicateTicket ?? null)): ?>
        <div class="alert alert-warning" role="status">
            <p data-i18n="tickets.duplicate.banner"><?= e(__('tickets.duplicate.banner')) ?></p>
            <p class="mt-2 flex flex-wrap gap-3">
                <a class="link" href="/?route=admin/ticket&amp;id=<?= (int) $duplicateTicket['id'] ?>" data-i18n="tickets.duplicate.open"><?= e(__('tickets.duplicate.open')) ?></a>
                <span class="font-mono"><?= e((string) $duplicateTicket['protocol']) ?></span>
                <?php if ($canMerge): ?>
                    <a class="btn btn-ghost" href="/?route=admin/ticket&amp;id=<?= $ticketId ?>&amp;merge=1#ticket-merge" data-i18n="tickets.action.merge"><?= e(__('tickets.action.merge')) ?></a>
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if (is_array($mergedInto ?? null)): ?>
        <div class="alert alert-info" role="status">
            <p><?= e(str_replace('{protocol}', (string) $mergedInto['protocol'], __('tickets.merged.banner'))) ?></p>
            <p class="mt-2 flex flex-wrap items-center gap-3">
                <a class="link" href="/?route=admin/ticket&amp;id=<?= (int) $mergedInto['id'] ?>" data-i18n="tickets.merged.open"><?= e(__('tickets.merged.open')) ?></a>
                <?php if ($canUndo): ?>
                    <form method="post" action="/?route=admin/merge/undo" data-confirm="<?= e(__('tickets.action.undo')) ?>">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                        <input type="hidden" name="source_ticket_id" value="<?= $ticketId ?>">
                        <button type="submit" class="btn btn-ghost" data-i18n="tickets.action.undo"><?= e(__('tickets.action.undo')) ?></button>
                    </form>
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>

    <header class="ticket-head card">
        <div class="ticket-head__main">
            <div>
                <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="tickets.field.protocol"><?= e(__('tickets.field.protocol')) ?></p>
                <p class="ticket-protocol font-mono">
                    <span id="ticket-protocol"><?= e((string) ($ticket['protocol'] ?? '')) ?></span>
                    <button type="button" class="btn btn-ghost" data-copy-target="ticket-protocol" data-copied-label="<?= e(__('tickets.copied')) ?>" data-i18n="tickets.copy"><?= e(__('tickets.copy')) ?></button>
                </p>
            </div>
            <span class="status-pill" data-status="<?= e($ticketCode) ?>" data-i18n="tickets.status.<?= e($ticketCode) ?>"><?= e(__('tickets.status.' . $ticketCode)) ?></span>
        </div>
        <div class="ticket-head__meta">
            <div>
                <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="tickets.field.assignee"><?= e(__('tickets.field.assignee')) ?></p>
                <?php if ($canAssign): ?>
                    <form method="post" action="/?route=admin/assign" class="ticket-assign">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                        <label class="sr-only" for="assigned_user_id" data-i18n="tickets.field.assignee"><?= e(__('tickets.field.assignee')) ?></label>
                        <select id="assigned_user_id" name="assigned_user_id" class="form-input">
                            <option value="0" data-i18n="tickets.unassigned"><?= e(__('tickets.unassigned')) ?></option>
                            <?php foreach ($staffUsers as $staff): ?>
                                <option value="<?= (int) $staff['id'] ?>" <?= (int) ($ticket['assigned_to_user_id'] ?? 0) === (int) $staff['id'] ? 'selected' : '' ?>>
                                    <?= e((string) $staff['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-ghost" data-i18n="tickets.assign_save"><?= e(__('tickets.assign_save')) ?></button>
                    </form>
                    <?php if ($canClaim): ?>
                        <form method="post" action="/?route=admin/claim">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                            <button type="submit" class="btn btn-ghost" data-i18n="tickets.claim"><?= e(__('tickets.claim')) ?></button>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <p><?= e($assigneeName !== '' ? $assigneeName : __('tickets.unassigned')) ?></p>
                <?php endif; ?>
            </div>
            <div>
                <p class="text-xs uppercase tracking-wide text-slate-500" data-i18n="tickets.field.urgency"><?= e(__('tickets.field.urgency')) ?></p>
                <?php $urgencyLabel = $translated('portal.urgency.' . (string) ($ticket['urgency'] ?? '')); ?>
                <p><?= e($urgencyLabel !== '' ? $urgencyLabel : __('tickets.empty')) ?></p>
            </div>
        </div>
        <div class="ticket-head__actions">
            <?php if ($canStatus): ?>
                <details class="ticket-disclosure">
                    <summary class="btn btn-ghost" data-i18n="tickets.action.status"><?= e(__('tickets.action.status')) ?></summary>
                    <form method="post" action="/?route=admin/status" class="status-form card">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                        <?php if ($statusOptions === []): ?>
                            <p data-i18n="tickets.status.empty"><?= e(__('tickets.status.empty')) ?></p>
                        <?php else: ?>
                            <label class="block">
                                <span class="sr-only" data-i18n="common.status"><?= e(__('common.status')) ?></span>
                                <select name="status" class="form-input" required>
                                    <?php foreach ($statusOptions as $st): ?>
                                        <option value="<?= e($st) ?>" data-i18n="tickets.status.<?= e($st) ?>"><?= e(__('tickets.status.' . $st)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="close-reason block">
                                <span data-i18n="tickets.close_reason_label"><?= e(__('tickets.close_reason_label')) ?></span>
                                <select name="close_reason" class="form-input">
                                    <?php foreach (\App\Modules\Tickets\Services\TicketStatus::CLOSE_REASONS as $reason): ?>
                                        <?php if ($reason === \App\Modules\Tickets\Services\TicketStatus::MERGED) { continue; } ?>
                                        <option value="<?= e($reason) ?>" data-i18n="tickets.close_reason.<?= e($reason) ?>"><?= e(__('tickets.close_reason.' . $reason)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="block">
                                <span data-i18n="tickets.status.comment"><?= e(__('tickets.status.comment')) ?></span>
                                <textarea name="comment" rows="2" class="form-input" maxlength="2000"></textarea>
                            </label>
                            <fieldset class="resolved-suggest">
                                <legend data-i18n="tickets.resolved.suggest"><?= e(__('tickets.resolved.suggest')) ?></legend>
                                <textarea name="participant_message" rows="3" class="form-input"><?= e(__('tickets.resolved.suggestion')) ?></textarea>
                                <label class="flex items-center gap-2">
                                    <input type="checkbox" name="send_resolution" value="1">
                                    <span data-i18n="tickets.resolved.send"><?= e(__('tickets.resolved.send')) ?></span>
                                </label>
                            </fieldset>
                            <button type="submit" class="btn btn-primary" data-i18n="tickets.status.save"><?= e(__('tickets.status.save')) ?></button>
                        <?php endif; ?>
                    </form>
                </details>
            <?php endif; ?>
            <?php if ($canIssueRma): ?>
                <a href="/?route=rma/create&amp;ticket_id=<?= $ticketId ?>" class="btn btn-accent" data-i18n="tickets.action.rma"><?= e(__('tickets.action.rma')) ?></a>
            <?php else: ?>
                <button type="button" class="btn btn-ghost" disabled><?= e(__('tickets.action.rma')) ?></button>
                <?php if ($rmaIssueReason !== ''): ?>
                    <span class="text-xs text-slate-500" data-i18n="<?= e($rmaIssueReason) ?>"><?= e(__($rmaIssueReason)) ?></span>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($canMerge): ?>
                <details class="ticket-disclosure" id="ticket-merge" <?= $openMerge ? 'open' : '' ?>>
                    <summary class="btn btn-ghost" data-i18n="tickets.action.merge"><?= e(__('tickets.action.merge')) ?></summary>
                    <form method="post" action="/?route=admin/merge" class="card" data-confirm="<?= e(__('tickets.merge.confirm')) ?>">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                        <p data-i18n="tickets.merge.title"><?= e(__('tickets.merge.title')) ?></p>
                        <label class="block">
                            <span data-i18n="tickets.merge.other"><?= e(__('tickets.merge.other')) ?></span>
                            <input type="text" name="other_protocol" class="form-input" required value="<?= e((string) (($duplicateTicket['protocol'] ?? ''))) ?>">
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="radio" name="principal" value="current" checked>
                            <span data-i18n="tickets.merge.keep_current"><?= e(__('tickets.merge.keep_current')) ?></span>
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="radio" name="principal" value="other">
                            <span data-i18n="tickets.merge.keep_other"><?= e(__('tickets.merge.keep_other')) ?></span>
                        </label>
                        <button type="submit" class="btn btn-primary" data-i18n="tickets.merge.submit"><?= e(__('tickets.merge.submit')) ?></button>
                    </form>
                </details>
            <?php endif; ?>
        </div>
    </header>

    <div class="ticket-shell card">
        <div class="ticket-tabs" role="tablist">
            <?php foreach ($tabs as $tab): ?>
                <input class="ticket-tab-input" type="radio" name="ticket-tab" id="tab-<?= e($tab) ?>" <?= $activeTab === $tab ? 'checked' : '' ?>>
                <label for="tab-<?= e($tab) ?>" data-i18n="tickets.tab.<?= e($tab) ?>"><?= e(__('tickets.tab.' . $tab)) ?></label>
            <?php endforeach; ?>
        </div>

        <div class="ticket-panel" data-panel="conversation">
            <?php if ($messages === []): ?>
                <p data-i18n="tickets.conversation.empty"><?= e(__('tickets.conversation.empty')) ?></p>
            <?php else: ?>
                <ol class="ticket-thread">
                    <?php foreach ($messages as $msg): ?>
                        <?php
                        $msgVis = \App\Helpers\Visibility::normalize((string) ($msg['visibility'] ?? ''));
                        $isInternal = !empty($msg['is_internal']) || $msgVis === 'internal';
                        $senderKey = ($msg['sender_type'] ?? '') === 'AGENT' ? 'tickets.sender.agent' : 'tickets.sender.participant';
                        $cameFrom = $originOf($msg);
                        ?>
                        <li class="<?= $isInternal ? 'alert alert-warning' : 'ticket-message' ?>">
                            <p class="text-xs">
                                <?= e((string) ($msg['sender_name'] ?? '')) ?>
                                · <span data-i18n="<?= e($senderKey) ?>"><?= e(__($senderKey)) ?></span>
                                <?php if ($isInternal): ?>
                                    · <span data-i18n="tickets.note.badge"><?= e(__('tickets.note.badge')) ?></span>
                                <?php endif; ?>
                                · <time title="<?= e(format_date($msg['created_at'] ?? '')) ?>"><?= e(format_date($msg['created_at'] ?? '')) ?></time>
                            </p>
                            <?php if ($cameFrom !== ''): ?>
                                <p class="text-xs"><?= e($cameFrom) ?></p>
                            <?php endif; ?>
                            <p class="whitespace-pre-wrap"><?= e((string) ($msg['message'] ?? '')) ?></p>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>

            <?php if ($canReply || $canNote): ?>
                <div class="composer">
                    <?php if ($canReply && $canNote): ?>
                        <input class="ticket-tab-input" type="radio" name="composer-mode" id="composer-reply" checked>
                        <input class="ticket-tab-input" type="radio" name="composer-mode" id="composer-note">
                        <div class="composer-tabs">
                            <label for="composer-reply" data-i18n="tickets.reply.title"><?= e(__('tickets.reply.title')) ?></label>
                            <label for="composer-note" data-i18n="tickets.note.title"><?= e(__('tickets.note.title')) ?></label>
                        </div>
                    <?php endif; ?>

                    <?php if ($canReply): ?>
                        <form method="post" action="/?route=admin/reply" class="composer-reply card">
                            <h2 data-i18n="tickets.reply.title"><?= e(__('tickets.reply.title')) ?></h2>
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                            <p class="ticket-recipients">
                                <span data-i18n="tickets.reply.recipients_label"><?= e(__('tickets.reply.recipients_label')) ?>:</span>
                                <?php if ($replyRecipients === []): ?>
                                    <span data-i18n="tickets.reply.none"><?= e(__('tickets.reply.none')) ?></span>
                                <?php else: ?>
                                    <?php
                                    $names = [];
                                    foreach ($replyRecipients as $recipient) {
                                        $label = trim((string) ($recipient['name'] ?? ''));
                                        $email = trim((string) ($recipient['email'] ?? ''));
                                        $names[] = $label !== '' && $label !== $email ? $label . ' (' . $email . ')' : $email;
                                    }
                                    ?>
                                    <span><?= e(implode(', ', $names)) ?></span>
                                <?php endif; ?>
                            </p>
                            <label class="block">
                                <span data-i18n="tickets.message.label"><?= e(__('tickets.message.label')) ?></span>
                                <textarea name="message" rows="4" required minlength="3" class="form-input"></textarea>
                            </label>
                            <button type="submit" class="btn btn-primary" data-i18n="tickets.reply.send"><?= e(__('tickets.reply.send')) ?></button>
                        </form>
                    <?php endif; ?>

                    <?php if ($canNote): ?>
                        <form method="post" action="/?route=admin/note" class="composer-note alert alert-warning">
                            <h2 data-i18n="tickets.note.title"><?= e(__('tickets.note.title')) ?></h2>
                            <p data-i18n="tickets.note.warning"><?= e(__('tickets.note.warning')) ?></p>
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                            <label class="block">
                                <span data-i18n="tickets.message.label"><?= e(__('tickets.message.label')) ?></span>
                                <textarea name="message" rows="4" required minlength="3" class="form-input"></textarea>
                            </label>
                            <button type="submit" class="btn btn-ghost" data-i18n="tickets.note.save"><?= e(__('tickets.note.save')) ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="ticket-panel" data-panel="details">
            <dl class="ticket-facts">
                <div>
                    <dt data-i18n="tickets.field.company"><?= e(__('tickets.field.company')) ?></dt>
                    <dd><?= e((string) ($ticket['company_name'] ?? '')) ?></dd>
                </div>
                <div>
                    <dt data-i18n="tickets.field.contact"><?= e(__('tickets.field.contact')) ?></dt>
                    <dd><?= e((string) ($ticket['contact_person'] ?? '')) ?></dd>
                </div>
                <div>
                    <dt data-i18n="tickets.field.email"><?= e(__('tickets.field.email')) ?></dt>
                    <dd><?= e((string) ($ticket['email'] ?? '')) ?></dd>
                </div>
                <div>
                    <dt data-i18n="tickets.field.phone"><?= e(__('tickets.field.phone')) ?></dt>
                    <dd><?= e(format_phone((string) ($ticket['phone'] ?? ''))) ?></dd>
                </div>
                <div>
                    <dt data-i18n="tickets.field.product"><?= e(__('tickets.field.product')) ?></dt>
                    <dd><?= e(trim((string) ($ticket['product_name'] ?? '') . ' ' . (string) ($ticket['brand'] ?? '') . ' ' . (string) ($ticket['model'] ?? ''))) ?></dd>
                </div>
                <div>
                    <dt data-i18n="tickets.field.serial"><?= e(__('tickets.field.serial')) ?></dt>
                    <dd class="font-mono"><?= e((string) ($ticket['serial_number'] ?? '')) ?></dd>
                </div>
                <div>
                    <dt data-i18n="tickets.field.item_number"><?= e(__('tickets.field.item_number')) ?></dt>
                    <dd data-item-number="<?= e($itemNumber) ?>"><?= e($itemNumber !== '' ? $itemNumber : __('tickets.empty')) ?></dd>
                </div>
                <div>
                    <dt data-i18n="tickets.field.origin"><?= e(__('tickets.field.origin')) ?></dt>
                    <dd><?= e((string) (($ticket['purchase_origin'] ?? '') !== '' ? $ticket['purchase_origin'] : __('tickets.empty'))) ?></dd>
                </div>
                <?php $categoryLabel = $translated('portal.category.' . (string) ($ticket['category'] ?? '')); ?>
                <div>
                    <dt data-i18n="tickets.field.category"><?= e(__('tickets.field.category')) ?></dt>
                    <dd><?= e($categoryLabel !== '' ? $categoryLabel : __('tickets.empty')) ?></dd>
                </div>
                <div class="ticket-facts__wide">
                    <dt data-i18n="tickets.field.problem"><?= e(__('tickets.field.problem')) ?></dt>
                    <dd class="whitespace-pre-wrap"><?= e((string) ($ticket['issue_description'] ?? '')) ?></dd>
                </div>
            </dl>
        </div>

        <div class="ticket-panel" data-panel="attachments">
            <?php if ($attachments === []): ?>
                <p data-i18n="tickets.attachments.empty"><?= e(__('tickets.attachments.empty')) ?></p>
            <?php else: ?>
                <ul class="attachment-list">
                    <?php foreach ($attachments as $file): ?>
                        <?php
                        $fileId = (int) ($file['id'] ?? 0);
                        $mime = strtolower((string) ($file['file_type'] ?? ''));
                        $sender = trim((string) ($file['sender_name'] ?? ''));
                        if ($sender === '') {
                            $sender = __('tickets.attachments.sender_participant');
                        }
                        $cameFrom = $originOf($file);
                        ?>
                        <li class="attachment-card">
                            <?php if (str_starts_with($mime, 'image/')): ?>
                                <a href="/?route=file/view&amp;id=<?= $fileId ?>" class="attachment-thumb">
                                    <img src="/?route=file/view&amp;id=<?= $fileId ?>" alt="<?= e((string) ($file['file_name'] ?? '')) ?>">
                                </a>
                            <?php else: ?>
                                <span class="attachment-thumb" aria-hidden="true"></span>
                            <?php endif; ?>
                            <div>
                                <p><?= e((string) ($file['file_name'] ?? '')) ?></p>
                                <p class="text-xs"><?= e($bytes((int) ($file['byte_size'] ?? 0))) ?> · <?= e($sender) ?> · <time title="<?= e(format_date($file['uploaded_at'] ?? '')) ?>"><?= e(format_date($file['uploaded_at'] ?? '')) ?></time></p>
                                <?php if ($cameFrom !== ''): ?>
                                    <p class="text-xs"><?= e($cameFrom) ?></p>
                                <?php endif; ?>
                                <p class="flex flex-wrap gap-3">
                                    <?php if (!empty($file['previewable'])): ?>
                                        <a class="link" href="/?route=file/view&amp;id=<?= $fileId ?>" data-i18n="tickets.attachments.view"><?= e(__('tickets.attachments.view')) ?></a>
                                    <?php endif; ?>
                                    <a class="link" href="/?route=file/download&amp;id=<?= $fileId ?>" data-i18n="tickets.attachments.download"><?= e(__('tickets.attachments.download')) ?></a>
                                </p>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="ticket-panel" data-panel="activity">
            <?php if ($events === []): ?>
                <p data-i18n="tickets.activity.empty"><?= e(__('tickets.activity.empty')) ?></p>
            <?php else: ?>
                <ol class="ticket-thread">
                    <?php foreach ($events as $ev): ?>
                        <li>
                            <time class="text-xs" title="<?= e(format_date($ev['created_at'] ?? '')) ?>"><?= e(format_date($ev['created_at'] ?? '')) ?></time>
                            <p><?= e(event_text($ev)) ?></p>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>
        </div>

        <div class="ticket-panel" data-panel="rma">
            <?php if ($rmaRecords === []): ?>
                <p data-i18n="tickets.rma.empty"><?= e(__('tickets.rma.empty')) ?></p>
            <?php else: ?>
                <ul class="space-y-2">
                    <?php foreach ($rmaRecords as $rmaRow): ?>
                        <?php $rmaStatus = $translated('rma.status.' . (string) ($rmaRow['status'] ?? '')); ?>
                        <li>
                            <a class="link font-mono" href="/?route=rma/print&amp;id=<?= (int) $rmaRow['id'] ?>" data-i18n="tickets.rma.open"><?= e((string) ($rmaRow['rma_number'] ?? '')) ?></a>
                            <span> · <?= e(format_date($rmaRow['date_issued'] ?? '', 'date')) ?><?= $rmaStatus !== '' ? ' · ' . e($rmaStatus) : '' ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="ticket-panel" data-panel="participants">
            <?php if ($mergedSources !== []): ?>
                <section>
                    <h2 data-i18n="tickets.merged.sources"><?= e(__('tickets.merged.sources')) ?></h2>
                    <ul>
                        <?php foreach ($mergedSources as $source): ?>
                            <li class="flex flex-wrap items-center gap-3">
                                <a class="link font-mono" href="/?route=admin/ticket&amp;id=<?= (int) $source['id'] ?>"><?= e((string) $source['protocol']) ?></a>
                                <?php if ($canUndo): ?>
                                    <form method="post" action="/?route=admin/merge/undo" data-confirm="<?= e(__('tickets.action.undo')) ?>">
                                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                                        <input type="hidden" name="source_ticket_id" value="<?= (int) $source['id'] ?>">
                                        <button type="submit" class="btn btn-ghost" data-i18n="tickets.action.undo"><?= e(__('tickets.action.undo')) ?></button>
                                    </form>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </section>
            <?php endif; ?>

            <?php if ($participants === []): ?>
                <p data-i18n="participants.list_empty"><?= e(__('participants.list_empty')) ?></p>
            <?php else: ?>
                <ul class="space-y-2">
                    <?php foreach ($participants as $p): ?>
                        <?php
                        $roleKey = 'org.role.' . (string) ($p['participant_role'] ?? '');
                        $roleLabel = $translated($roleKey);
                        $status = (string) ($p['status'] ?? 'active');
                        $statusKey = $status === 'pending' ? 'participants.status.pending' : 'participants.status.active';
                        $who = trim((string) (($p['email'] ?? '') ?: ($p['contact_email'] ?? '') ?: ($p['user_email'] ?? '') ?: ($p['contact_name'] ?? '') ?: ($p['name'] ?? '')));
                        $orgName = trim((string) ($p['organization_name'] ?? ''));
                        $cameFrom = $originOf($p);
                        ?>
                        <li class="participant-row">
                            <span>
                                <?php if ($roleLabel !== ''): ?><strong data-i18n="<?= e($roleKey) ?>"><?= e($roleLabel) ?></strong> · <?php endif; ?>
                                <?= e($orgName !== '' ? $orgName : __('tickets.empty')) ?>
                                <?php if ($who !== ''): ?> · <?= e($who) ?><?php endif; ?>
                                · <span data-i18n="<?= e($statusKey) ?>"><?= e(__($statusKey)) ?></span>
                                <?php if ($cameFrom !== ''): ?> · <?= e($cameFrom) ?><?php endif; ?>
                            </span>
                            <?php if ($canAssign): ?>
                                <span class="flex flex-wrap gap-2">
                                    <?php if ($status === 'pending' && trim((string) ($p['email'] ?? '')) !== ''): ?>
                                        <form method="post" action="/?route=admin/invite/resend">
                                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                                            <input type="hidden" name="participant_id" value="<?= (int) $p['id'] ?>">
                                            <button type="submit" class="btn btn-ghost" data-i18n="participants.resend"><?= e(__('participants.resend')) ?></button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" action="/?route=admin/participant/remove" data-confirm="<?= e(__('participants.confirm_remove')) ?>">
                                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                                        <input type="hidden" name="participant_id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="btn btn-danger" data-i18n="participants.remove"><?= e(__('participants.remove')) ?></button>
                                    </form>
                                </span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <?php if ($canAssign): ?>
                <form method="post" action="/?route=admin/invite" class="ticket-add">
                    <h2 data-i18n="participants.add"><?= e(__('participants.add')) ?></h2>
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                    <label class="block">
                        <span data-i18n="participants.email"><?= e(__('participants.email')) ?></span>
                        <input type="email" name="invite_email" required class="form-input">
                    </label>
                    <label class="block">
                        <span data-i18n="participants.role"><?= e(__('participants.role')) ?></span>
                        <select name="participant_role" class="form-input">
                            <?php foreach ($participantRoles as $role): ?>
                                <option value="<?= e($role) ?>" data-i18n="org.role.<?= e($role) ?>"><?= e(__('org.role.' . $role)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="submit" class="btn btn-ghost" data-i18n="participants.add"><?= e(__('participants.add')) ?></button>
                </form>

                <details class="ticket-invites">
                    <summary data-i18n="participants.invites"><?= e(__('participants.invites')) ?></summary>
                    <?php if ($invites === []): ?>
                        <p data-i18n="participants.invites_empty"><?= e(__('participants.invites_empty')) ?></p>
                    <?php else: ?>
                        <ul>
                            <?php foreach ($invites as $inv): ?>
                                <?php $inviteRole = $translated('client.channel.' . (string) ($inv['viewer_role'] ?? 'end_customer')); ?>
                                <li class="flex flex-wrap items-center justify-between gap-2">
                                    <span>
                                        <?= e((string) (($inv['email'] ?? '') !== '' ? $inv['email'] : __('tickets.empty'))) ?>
                                        <?php if ($inviteRole !== ''): ?> · <?= e($inviteRole) ?><?php endif; ?>
                                        · <span data-i18n="participants.expires"><?= e(__('participants.expires')) ?></span>
                                        <time title="<?= e(format_date($inv['expires_at'] ?? '')) ?>"><?= e(format_date($inv['expires_at'] ?? '')) ?></time>
                                        <?php if (!empty($inv['revoked_at'])): ?>
                                            · <span data-i18n="participants.revoked"><?= e(__('participants.revoked')) ?></span>
                                        <?php endif; ?>
                                    </span>
                                    <?php if (empty($inv['revoked_at'])): ?>
                                        <form method="post" action="/?route=admin/invite/revoke">
                                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                                            <input type="hidden" name="token_id" value="<?= (int) $inv['id'] ?>">
                                            <button type="submit" class="btn btn-ghost" data-i18n="participants.revoke"><?= e(__('participants.revoke')) ?></button>
                                        </form>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </details>
            <?php endif; ?>
        </div>
    </div>
</section>
