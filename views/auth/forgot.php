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
    <p class="kicker" data-i18n="auth.forgot_kicker">Recuperação</p>
    <h1 data-i18n="auth.forgot_title">Esqueci minha senha</h1>
    <p class="hero__lead" data-i18n="auth.forgot_subtitle">Informe o e-mail da equipe. Se existir uma conta, enviaremos um link de uso único.</p>

    <?php if ($flash === 'reset_sent'): ?>
        <div class="alert alert-success" role="status" style="margin-bottom:1rem;text-align:left;">
            <p data-i18n="auth.success.reset_sent">Se o e-mail existir, enviamos as instruções de redefinição.</p>
        </div>
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="rounded border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert" style="margin-bottom:1rem;text-align:left;">
            <?php foreach (array_keys($errors) as $key): ?>
                <p data-i18n="<?= e((string) $key) ?>"><?= e((string) $key) ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="post" action="/?route=auth/forgot" class="card-panel" style="text-align:left;">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <label class="block" style="margin-bottom:1.25rem;">
            <span class="mb-1 block text-sm font-medium" data-i18n="client.email">E-mail</span>
            <input required type="email" name="email" value="<?= e($old['email'] ?? '') ?>" class="form-input" autocomplete="username">
        </label>
        <button type="submit" class="btn btn-primary" data-i18n="auth.forgot_submit">Enviar link</button>
        <p style="margin-top:1rem;">
            <a class="link" href="/?route=auth/login" data-i18n="auth.back_to_login">Voltar ao login</a>
        </p>
    </form>
</section>
