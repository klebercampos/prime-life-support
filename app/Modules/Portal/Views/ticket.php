<?php

declare(strict_types=1);

/** @var array<string, mixed> $ticket */
/** @var list<array{at: string, kind: string, text: string, label: string}> $timeline */
/** @var list<array<string, mixed>> $attachments */
/** @var array<string, mixed>|null $rma */
/** @var string $nextKey */
/** @var int $progress */
/** @var list<array{email: string, name: string, status: string}> $participants */
/** @var list<string> $ship */
/** @var array<string, bool> $errors */
/** @var string|null $notice */

$ticket = $ticket ?? [];
$timeline = $timeline ?? [];
$attachments = $attachments ?? [];
$rma = $rma ?? null;
$nextKey = $nextKey ?? 'portal.next.open';
$progress = $progress ?? 1;
$participants = $participants ?? [];
$ship = $ship ?? [];
$errors = $errors ?? [];
$notice = $notice ?? null;
$ticketId = (int) ($ticket['id'] ?? 0);
$steps = [
    1 => 'portal.progress.open',
    2 => 'portal.progress.review',
    3 => 'portal.progress.work',
    4 => 'portal.progress.resolved',
];
?>
<section class="portal-form space-y-6">
    <p><a class="link" href="/?route=access/tickets"><?= e(__('portal.ticket.back')) ?></a></p>
    <div class="page-head">
        <p class="kicker"><?= e(__('brand.support')) ?></p>
        <p class="text-sm"><?= e(__('portal.ready.protocol')) ?></p>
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

    <section class="card p-6" aria-label="<?= e(__('portal.ticket.progress')) ?>">
        <h2 class="mb-3 text-base font-medium"><?= e(__('portal.ticket.progress')) ?></h2>
        <ol class="portal-progress">
            <?php foreach ($steps as $index => $key): ?>
                <li <?= $index <= $progress ? 'data-done="1"' : '' ?><?= $index === $progress ? ' aria-current="step"' : '' ?>><?= e(__($key)) ?></li>
            <?php endforeach; ?>
        </ol>
    </section>

    <section class="card space-y-4 p-6">
        <h2 class="text-base font-medium"><?= e(__('portal.next.title')) ?></h2>
        <?php if ($rma !== null): ?>
            <p><span class="text-sm"><?= e(__('portal.rma.number')) ?></span><br><strong class="font-mono"><?= e((string) $rma['rma_number']) ?></strong></p>
            <p class="text-sm"><?= e(__('rma.status.' . (string) ($rma['status'] ?? 'issued'))) ?></p>
            <div>
                <p class="text-sm font-medium"><?= e(__('portal.rma.address')) ?></p>
                <?php foreach ($ship as $line): ?>
                    <p><?= e($line) ?></p>
                <?php endforeach; ?>
            </div>
            <p><a class="btn btn-primary" href="/?route=ticket/rma-pdf&amp;id=<?= e((string) $ticketId) ?>"><?= e(__('portal.rma.pdf')) ?></a></p>
            <form method="post" action="/?route=ticket/tracking" class="space-y-3">
                <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="ticket_id" value="<?= e((string) $ticketId) ?>">
                <input type="hidden" name="rma_number" value="<?= e((string) $rma['rma_number']) ?>">
                <label class="block">
                    <span class="mb-1 block text-sm font-medium"><?= e(__('portal.rma.tracking')) ?></span>
                    <input name="tracking_number" class="form-input" maxlength="100" value="<?= e((string) ($rma['tracking_number'] ?? '')) ?>" autocomplete="off">
                </label>
                <button type="submit" class="btn btn-ghost"><?= e(__('portal.rma.tracking_save')) ?></button>
            </form>
        <?php else: ?>
            <p><?= e(__($nextKey)) ?></p>
        <?php endif; ?>
    </section>

    <section class="card space-y-4 p-6" aria-label="<?= e(__('portal.timeline')) ?>">
        <h2 class="text-base font-medium"><?= e(__('portal.timeline')) ?></h2>
        <?php if ($timeline === []): ?>
            <p role="status"><?= e(__('portal.timeline.empty')) ?></p>
        <?php else: ?>
            <ol class="space-y-4">
                <?php foreach ($timeline as $item): ?>
                    <li>
                        <time class="text-xs" datetime="<?= e($item['at']) ?>"><?= e(format_date($item['at'])) ?></time>
                        <?php if ($item['label'] !== ''): ?>
                            <p class="text-sm font-medium"><?= e(__($item['label'])) ?></p>
                        <?php endif; ?>
                        <p class="whitespace-pre-wrap"><?= e($item['text']) ?></p>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <?php if ($attachments !== []): ?>
        <section class="card p-6">
            <h2 class="mb-3 text-base font-medium"><?= e(__('portal.attachments')) ?></h2>
            <ul class="space-y-3">
                <?php foreach ($attachments as $file): ?>
                    <?php
                    $name = (string) ($file['file_name'] ?? '');
                    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                    $href = '/?route=file/download&id=' . (int) ($file['id'] ?? 0);
                    $image = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
                    ?>
                    <li>
                        <?php if ($image): ?>
                            <a href="<?= e($href) ?>"><img class="portal-thumb" src="<?= e($href) ?>" alt="<?= e($name) ?>"></a>
                        <?php endif; ?>
                        <a class="link" href="<?= e($href) ?>"><?= e($name) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <form method="post" action="/?route=access/message" enctype="multipart/form-data" class="card space-y-4 p-6">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="ticket_id" value="<?= e((string) $ticketId) ?>">
        <label class="block">
            <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.message')) ?></span>
            <textarea name="message" required minlength="3" rows="4" class="form-input"></textarea>
        </label>
        <label class="block">
            <span class="mb-1 block text-sm font-medium"><?= e(__('portal.attachments')) ?></span>
            <input type="file" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,image/jpeg,image/png,image/gif,image/webp,application/pdf" class="form-input">
            <span class="mt-1 block text-xs"><?= e(__('portal.attachments_hint')) ?></span>
        </label>
        <button type="submit" class="btn btn-primary" data-submit><?= e(__('portal.message_send')) ?></button>
    </form>

    <section class="card space-y-4 p-6">
        <h2 class="text-base font-medium"><?= e(__('portal.participants')) ?></h2>
        <ul class="space-y-2">
            <?php foreach ($participants as $person): ?>
                <li>
                    <?= e($person['name'] !== '' ? $person['name'] : $person['email']) ?>
                    <span class="text-sm">· <?= e(__('portal.participant.' . ($person['status'] === 'active' ? 'active' : 'pending'))) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <form method="post" action="/?route=ticket/invite" class="space-y-3">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="ticket_id" value="<?= e((string) $ticketId) ?>">
            <label class="block">
                <span class="mb-1 block text-sm font-medium"><?= e(__('portal.invite_email')) ?></span>
                <input type="email" name="email" required class="form-input" autocomplete="email">
            </label>
            <button type="submit" class="btn btn-ghost"><?= e(__('portal.invite_send')) ?></button>
        </form>
    </section>
</section>
<script src="/js/portal-follow.js"></script>
