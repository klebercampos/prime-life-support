<?php
declare(strict_types=1);

/** @var array<string, bool> $errors */
/** @var array<string, string> $old */
/** @var mixed $flash */
$errors = $errors ?? [];
$old = $old ?? [];
$flash = $flash ?? null;
?>
<section class="hero" style="max-width:480px;margin-inline:auto;">
    <p class="kicker" data-i18n="auth.login_kicker">Acesso restrito</p>
    <h1 data-i18n="auth.login_title">Login da equipe Prime</h1>
    <p class="hero__lead" data-i18n="auth.login_subtitle">Entre com sua conta para acessar o painel e emitir RMA.</p>

    <?php if ($flash === 'password_reset'): ?>
        <div class="alert alert-success" role="status" style="margin-bottom:1rem;text-align:left;">
            <p data-i18n="auth.success.password_reset">Senha redefinida. Faça login com a nova senha.</p>
        </div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert" style="margin-bottom:1rem;text-align:left;">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e((string) $key) ?>"><?= e((string) $key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/?route=auth/login" class="card-panel" style="text-align:left;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <label class="block" style="margin-bottom:1rem;">
            <span class="mb-1 block text-sm font-medium" data-i18n="client.email">E-mail</span>
            <input required type="email" name="email" value="<?= e($old['email'] ?? '') ?>" class="form-input" autocomplete="username">
        </label>
        <label class="block" style="margin-bottom:1.25rem;">
            <span class="mb-1 block text-sm font-medium" data-i18n="auth.password">Senha</span>
            <input required type="password" name="password" class="form-input" autocomplete="current-password">
        </label>
        <button type="submit" class="btn btn-primary" data-i18n="auth.login_submit">Entrar</button>
        <p style="margin-top:1rem;">
            <a class="link" href="/?route=auth/forgot" data-i18n="auth.forgot_link">Esqueci minha senha</a>
        </p>
    </form>
</section>
