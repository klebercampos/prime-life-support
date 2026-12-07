<?php

declare(strict_types=1);

/** @var string $protocol */
/** @var int $ticketId */

$protocol = $protocol ?? '';
$ticketId = $ticketId ?? 0;
?>
<section class="space-y-6">
    <div class="page-head">
        <p class="kicker"><?= e(__('brand.support')) ?></p>
        <h1><?= e(__('portal.ready.title')) ?></h1>
        <p><?= e(__('portal.ready.lead')) ?></p>
    </div>
    <article class="card space-y-4 p-6">
        <p class="text-sm"><?= e(__('portal.ready.protocol')) ?></p>
        <p class="portal-protocol font-mono" id="portal-protocol"><?= e($protocol) ?></p>
        <button type="button" class="btn btn-ghost" data-copy data-copy-target="portal-protocol" data-copied="<?= e(__('portal.ready.copied')) ?>"><?= e(__('portal.ready.copy')) ?></button>
        <p role="status" data-copy-status></p>
        <p><?= e(__('portal.ready.next')) ?></p>
        <?php if ($ticketId > 0): ?>
            <a class="btn btn-primary" href="/?route=access/ticket&amp;id=<?= e((string) $ticketId) ?>"><?= e(__('portal.ready.open')) ?></a>
        <?php else: ?>
            <a class="btn btn-primary" href="/?route=access/tickets"><?= e(__('portal.list.title')) ?></a>
        <?php endif; ?>
    </article>
</section>
<script src="/js/portal-follow.js"></script>
