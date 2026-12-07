<?php
declare(strict_types=1);

$config = $config ?? require dirname(__DIR__, 2) . '/config/config.php';
$company = $config['company'] ?? [];
$year = date('Y');
$companyName = $company['name'] ?? 'Prime Life Science Corp.';
$copyrightName = rtrim($companyName, '.');
$companyEmail = $company['email'] ?? 'support@primelifescience.com';
$companyPhone = $company['phone'] ?? '346 6260672';
$phoneHref = preg_replace('/[^\d+]/', '', $companyPhone) ?? '';

if (!isset($authUser)) {
    $authUser = $_SESSION['auth_user'] ?? null;
}
$showAppVersion = is_array($authUser)
    && in_array((string) ($authUser['role'] ?? ''), ['admin', 'agent'], true);
$appVersion = null;
if ($showAppVersion) {
    $versionPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'VERSION';
    if (is_readable($versionPath)) {
        $appVersion = trim((string) file_get_contents($versionPath));
        if ($appVersion === '') {
            $appVersion = null;
        }
    }
}
?>
</main>
<footer class="site-footer">
    <div class="shell site-footer__grid">
        <div>
            <a href="/" class="brand-lockup">
                <img
                    src="/assets/img/prime-life-science-logo.png"
                    alt="<?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?>"
                    class="site-footer__logo"
                    width="674"
                    height="261"
                >
            </a>
        </div>
        <div>
            <p class="site-footer__name"><?= htmlspecialchars($companyName, ENT_QUOTES, 'UTF-8') ?></p>
            <p data-i18n="footer.address"><?= htmlspecialchars($company['address'] ?? '5550 Glades Rd, Boca Raton, FL 33431, Suite 300', ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <div>
            <p>
                <span data-i18n="footer.support">Suporte</span>:
                <a href="mailto:<?= htmlspecialchars($companyEmail, ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($companyEmail, ENT_QUOTES, 'UTF-8') ?>
                </a>
            </p>
            <?php if ($companyPhone !== ''): ?>
                <p><a class="site-footer__phone" href="tel:<?= htmlspecialchars($phoneHref, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(format_phone($companyPhone), ENT_QUOTES, 'UTF-8') ?></a></p>
            <?php endif; ?>
            <p class="site-footer__fine">&copy; <?= (int) $year ?> <?= htmlspecialchars($copyrightName, ENT_QUOTES, 'UTF-8') ?>. <span data-i18n="footer.rights">Todos os direitos reservados.</span></p>
            <?php if (!is_array($authUser)): ?>
                <p class="site-footer__fine">
                    <a href="/?route=auth/login" class="site-footer__team-link" data-i18n="footer.team_access">Acesso da equipe</a>
                </p>
            <?php endif; ?>
            <?php if ($showAppVersion && $appVersion !== null): ?>
                <p class="site-footer__fine">
                    <span data-i18n="footer.version">Versão</span>
                    <?= htmlspecialchars($appVersion, ENT_QUOTES, 'UTF-8') ?>
                </p>
            <?php endif; ?>
        </div>
    </div>
</footer>
<?php if (!empty($pageScripts) && is_array($pageScripts)): ?>
    <?php foreach ($pageScripts as $pageScript): ?>
        <?php
        $src = (string) $pageScript;
        $disk = dirname(__DIR__, 2) . '/public' . (string) parse_url($src, PHP_URL_PATH);
        $stamp = @filemtime($disk);
        if ($stamp) {
            $src .= (str_contains($src, '?') ? '&' : '?') . 'v=' . $stamp;
        }
        ?>
        <script src="<?= htmlspecialchars($src, ENT_QUOTES, 'UTF-8') ?>" defer></script>
    <?php endforeach; ?>
<?php endif; ?>
</body>
</html>
