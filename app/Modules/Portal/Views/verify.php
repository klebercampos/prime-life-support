<?php

declare(strict_types=1);

/** @var array<string, bool> $errors */
/** @var string $email */
/** @var int $cooldown */
/** @var string|null $notice */

$errors = $errors ?? [];
$email = $email ?? '';
$cooldown = $cooldown ?? 60;
$notice = $notice ?? null;
?>
<section class="space-y-6">
    <div class="page-head">
        <p class="kicker"><?= e(__('brand.support')) ?></p>
        <h1><?= e(__('portal.verify.title')) ?></h1>
        <p><?= e(__('portal.verify.lead')) ?></p>
    </div>

    <?php if ($notice !== null && $notice !== ''): ?>
        <div class="alert alert-success" role="status"><?= e(__($notice)) ?></div>
    <?php endif; ?>
    <?php if ($errors !== []): ?>
        <div class="alert alert-error" role="alert">
            <?php foreach (array_keys($errors) as $key): ?>
                <?php if ($key === 'portal.focus') { continue; } ?>
                <p><?= e(__((string) $key)) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/?route=access/verify" class="card space-y-4 p-6">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <label class="block">
            <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.email')) ?></span>
            <input type="email" name="email" required class="form-input" autocomplete="email" value="<?= e($email) ?>">
        </label>
        <label class="block">
            <span class="mb-1 block text-sm font-medium req"><?= e(__('portal.verify.code')) ?></span>
            <input name="code" required inputmode="numeric" pattern="[0-9]{6}" minlength="6" maxlength="6" class="form-input font-mono" autocomplete="one-time-code" autofocus>
        </label>
        <button type="submit" class="btn btn-primary" data-submit><?= e(__('portal.verify.submit')) ?></button>
    </form>

    <form method="post" action="/?route=access/resend" class="card space-y-4 p-6" data-resend-form>
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="email" value="<?= e($email) ?>">
        <button type="submit" class="btn btn-ghost" data-resend data-cooldown="<?= e((string) $cooldown) ?>"><?= e(__('portal.verify.resend')) ?></button>
        <p class="text-sm" data-resend-note hidden><?= e(__('portal.verify.resend_wait')) ?></p>
    </form>
</section>
<script src="/js/portal-follow.js"></script>
