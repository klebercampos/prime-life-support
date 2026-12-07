<?php
declare(strict_types=1);

/** @var array<string, bool> $errors */
/** @var string|null $notice */

$errors = $errors ?? [];
$notice = $notice ?? null;
?>
<section class="space-y-6">
    <div class="page-head">
        <h1><?= e(__('access.verify.title')) ?></h1>
        <p><?= e(__('access.verify.lead')) ?></p>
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

    <form method="post" action="/?route=access/verify" class="card space-y-4 p-6">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <label class="block">
            <span class="mb-1 block text-sm font-medium text-slate-700"><?= e(__('access.verify.email')) ?></span>
            <input type="email" name="email" required class="form-input" autocomplete="email">
        </label>
        <label class="block">
            <span class="mb-1 block text-sm font-medium text-slate-700"><?= e(__('access.verify.code')) ?></span>
            <input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required class="form-input font-mono" autocomplete="one-time-code">
        </label>
        <button type="submit" class="btn btn-primary"><?= e(__('access.verify.submit')) ?></button>
    </form>

    <form method="post" action="/?route=access/resend" class="card space-y-4 p-6">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <label class="block">
            <span class="mb-1 block text-sm font-medium text-slate-700"><?= e(__('access.verify.email')) ?></span>
            <input type="email" name="email" required class="form-input" autocomplete="email">
        </label>
        <button type="submit" class="btn btn-ghost"><?= e(__('access.verify.resend')) ?></button>
    </form>
</section>
