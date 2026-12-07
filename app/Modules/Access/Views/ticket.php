<?php
declare(strict_types=1);

/** @var array<string, mixed> $ticket */
/** @var list<array<string, mixed>> $messages */
/** @var list<array<string, mixed>> $attachments */
/** @var list<array<string, mixed>> $events */
/** @var list<array<string, string>> $rmas */
/** @var array<string, bool> $errors */
/** @var string|null $notice */

$ticket = $ticket ?? [];
$messages = $messages ?? [];
$attachments = $attachments ?? [];
$events = $events ?? [];
$rmas = $rmas ?? [];
$errors = $errors ?? [];
$notice = $notice ?? null;
$ticketId = (int) ($ticket['id'] ?? 0);
?>
<section class="space-y-6">
    <p><a class="link" href="/?route=access/tickets"><?= e(__('access.ticket.back')) ?></a></p>
    <div class="page-head">
        <p class="text-xs uppercase tracking-wide text-slate-500"><?= e(__('access.protocol.label')) ?></p>
        <h1 class="font-mono"><?= e((string) ($ticket['protocol'] ?? '')) ?></h1>
    </div>

    <?php if ($notice !== null && $notice !== ''): ?>
        <div class="alert alert-success" role="status"><?= e(__($notice)) ?></div>
    <?php endif; ?>
    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <p><?= e(__((string) $key)) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <article class="card space-y-4 p-6">
        <?php foreach ($messages as $message): ?>
            <p><?= nl2br(e((string) ($message['message'] ?? ''))) ?></p>
        <?php endforeach; ?>
    </article>

    <?php if ($events !== []): ?>
        <section class="card p-6">
            <h2 class="mb-3 text-base font-medium"><?= e(__('access.ticket.events')) ?></h2>
            <ul class="space-y-2 text-sm text-slate-600">
                <?php foreach ($events as $event): ?>
                    <li><?= e(event_text($event)) ?></li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($attachments !== []): ?>
        <section class="card p-6">
            <h2 class="mb-3 text-base font-medium"><?= e(__('access.ticket.attachments')) ?></h2>
            <ul class="space-y-2">
                <?php foreach ($attachments as $file): ?>
                    <li>
                        <a class="link" href="/?route=file/download&amp;id=<?= e((string) ($file['id'] ?? '')) ?>"><?= e((string) ($file['file_name'] ?? '')) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($rmas !== []): ?>
        <section class="card p-6">
            <h2 class="mb-3 text-base font-medium"><?= e(__('access.ticket.rma')) ?></h2>
            <ul class="space-y-2 text-sm">
                <?php foreach ($rmas as $rma): ?>
                    <li>
                        <?= e($rma['rma_number']) ?>
                        · <?= e($rma['status']) ?>
                        <?php if ($rma['tracking_number'] !== ''): ?>
                            · <?= e($rma['tracking_number']) ?>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <form method="post" action="/?route=access/message" enctype="multipart/form-data" class="card space-y-4 p-6">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="ticket_id" value="<?= e((string) $ticketId) ?>">
        <label class="block">
            <span class="mb-1 block text-sm font-medium text-slate-700"><?= e(__('access.ticket.message')) ?></span>
            <textarea name="message" required minlength="3" class="form-input" rows="4"></textarea>
        </label>
        <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/jpeg,image/png,image/gif,image/webp,application/pdf">
        <button type="submit" class="btn btn-primary"><?= e(__('access.ticket.send')) ?></button>
    </form>
</section>
