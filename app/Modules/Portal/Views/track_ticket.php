<?php

declare(strict_types=1);

/** @var array<string, bool> $errors */
/** @var string|null $notice */
/** @var string $email */
/** @var string $protocol */

$errors = $errors ?? [];
$notice = $notice ?? null;
$email = $email ?? '';
$protocol = $protocol ?? '';
?>
<section class="portal-form space-y-6">
    <div class="page-head">
        <p class="kicker"><?= e(__('brand.support')) ?></p>
        <h1><?= e(__('portal.track.title')) ?></h1>
        <p><?= e(__('portal.track.lead')) ?></p>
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

    <form method="post" action="/?route=ticket/lookup" class="card space-y-4 p-6">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <label class="block">
            <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.email')) ?></span>
            <input type="email" name="email" required class="form-input" autocomplete="email" value="<?= e($email) ?>">
        </label>
        <label class="block">
            <span class="mb-1 block text-sm font-medium"><?= e(__('portal.track.protocol')) ?></span>
            <input name="protocol" class="form-input font-mono" autocomplete="off" value="<?= e($protocol) ?>">
        </label>
        <button type="submit" class="btn btn-primary"><?= e(__('portal.track.submit')) ?></button>
    </form>
</section>
