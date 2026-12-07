<?php
declare(strict_types=1);

/** @var array<string, bool> $errors */
/** @var bool $mustChange */
$errors = $errors ?? [];
$mustChange = $mustChange ?? false;
?>
<section class="hero" style="max-width:480px;margin-inline:auto;">
    <p class="kicker" data-i18n="auth.change_kicker">Segurança</p>
    <h1 data-i18n="auth.change_title">Trocar senha</h1>
    <?php if ($mustChange): ?>
        <p class="hero__lead" data-i18n="auth.change_required">É necessário trocar a senha padrão antes de continuar.</p>
    <?php else: ?>
        <p class="hero__lead" data-i18n="auth.change_subtitle">Atualize sua senha de acesso à equipe.</p>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert" style="margin-bottom:1rem;text-align:left;">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e((string) $key) ?>"><?= e((string) $key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/?route=auth/password/change" class="card-panel" style="text-align:left;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <label class="block" style="margin-bottom:1rem;">
            <span class="mb-1 block text-sm font-medium" data-i18n="auth.password_current">Senha atual</span>
            <input required type="password" name="current_password" class="form-input" autocomplete="current-password">
        </label>
        <label class="block" style="margin-bottom:1rem;">
            <span class="mb-1 block text-sm font-medium" data-i18n="auth.password_new">Nova senha</span>
            <input required type="password" name="password" minlength="8" class="form-input" autocomplete="new-password">
        </label>
        <label class="block" style="margin-bottom:1.25rem;">
            <span class="mb-1 block text-sm font-medium" data-i18n="auth.password_confirm">Confirmar senha</span>
            <input required type="password" name="password_confirm" minlength="8" class="form-input" autocomplete="new-password">
        </label>
        <button type="submit" class="btn btn-primary" data-i18n="auth.change_submit">Salvar nova senha</button>
    </form>
</section>
