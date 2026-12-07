<?php
declare(strict_types=1);

/** @var list<array{id: int, protocol: string, status_code: string, updated_at: string}> $tickets */

$tickets = $tickets ?? [];
?>
<section class="space-y-6">
    <div class="page-head">
        <h1><?= e(__('access.tickets.title')) ?></h1>
    </div>

    <?php if ($tickets === []): ?>
        <p class="card p-6 text-slate-600"><?= e(__('access.tickets.empty')) ?></p>
    <?php else: ?>
        <ul class="card divide-y divide-slate-100">
            <?php foreach ($tickets as $row): ?>
                <li>
                    <a class="block px-6 py-4 hover:bg-slate-50" href="/?route=access/ticket&amp;id=<?= e((string) $row['id']) ?>">
                        <span class="font-mono font-semibold"><?= e($row['protocol']) ?></span>
                        <span class="ml-2 text-sm text-slate-500"><?= e(__('tickets.status.' . $row['status_code'])) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
