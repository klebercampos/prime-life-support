<?php

declare(strict_types=1);

/** @var list<array{id: int, protocol: string, status_code: string, updated_at: string}> $tickets */

$tickets = $tickets ?? [];
?>
<section class="space-y-6">
    <div class="page-head">
        <p class="kicker"><?= e(__('brand.support')) ?></p>
        <h1><?= e(__('portal.list.title')) ?></h1>
    </div>
    <?php if ($tickets === []): ?>
        <p class="alert" role="status"><?= e(__('portal.list.empty')) ?></p>
    <?php else: ?>
        <ul class="space-y-3">
            <?php foreach ($tickets as $row): ?>
                <li>
                    <a class="card block p-4" href="/?route=access/ticket&amp;id=<?= e((string) $row['id']) ?>">
                        <span class="font-mono text-lg"><?= e($row['protocol']) ?></span>
                        <span class="ml-2"><?= e(__('tickets.status.' . $row['status_code'])) ?></span>
                        <span class="mt-1 block text-sm"><?= e(__('portal.list.updated')) ?> <?= e(format_date($row['updated_at'])) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
