<?php
declare(strict_types=1);

/** @var array<string, bool> $errors */
/** @var string $token */
/** @var bool $valid */
$errors = $errors ?? [];
$token = $token ?? trim((string) ($_GET['token'] ?? ''));
$valid = $valid ?? false;
?>
<section class="hero" style="max-width:480px;margin-inline:auto;">
    <p class="kicker" data-i18n="auth.reset_kicker">Nova senha</p>
    <h1 data-i18n="auth.reset_title">Redefinir senha</h1>
    <p class="hero__lead" data-i18n="auth.reset_subtitle">Defina uma senha forte com pelo menos 8 caracteres.</p>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert" style="margin-bottom:1rem;text-align:left;">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e((string) $key) ?>"><?= e((string) $key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($valid): ?>
        <form method="post" action="/?route=auth/reset" class="card-panel" style="text-align:left;">
            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <label class="block" style="margin-bottom:1rem;">
                <span class="mb-1 block text-sm font-medium" data-i18n="auth.password_new">Nova senha</span>
                <input required type="password" name="password" minlength="8" class="form-input" autocomplete="new-password">
            </label>
            <label class="block" style="margin-bottom:1.25rem;">
                <span class="mb-1 block text-sm font-medium" data-i18n="auth.password_confirm">Confirmar senha</span>
                <input required type="password" name="password_confirm" minlength="8" class="form-input" autocomplete="new-password">
            </label>
            <button type="submit" class="btn btn-primary" data-i18n="auth.reset_submit">Salvar senha</button>
        </form>
    <?php else: ?>
        <p style="margin-top:1rem;">
            <a class="link" href="/?route=auth/forgot" data-i18n="auth.forgot_link">Esqueci minha senha</a>
        </p>
    <?php endif; ?>
</section>
