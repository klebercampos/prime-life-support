<?php
declare(strict_types=1);

$config = $config ?? require dirname(__DIR__, 2) . '/config/config.php';
$company = $config['company'] ?? [];
$year = date('Y');
?>
</main>
<footer class="mt-auto border-t border-slate-200 bg-white">
    <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-6 text-sm text-slate-600 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="font-medium text-slate-800"><?= htmlspecialchars($company['name'] ?? 'Prime Life Science Corp.', ENT_QUOTES, 'UTF-8') ?></p>
            <p data-i18n="footer.address"><?= htmlspecialchars($company['address'] ?? '5550 Glades Rd, Boca Raton, FL 33431, Suite 300', ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <div class="sm:text-right">
            <p>
                <span data-i18n="footer.support">Suporte</span>:
                <a class="text-sky-700 hover:underline" href="mailto:<?= htmlspecialchars($company['email'] ?? 'support@primelifescience.com', ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars($company['email'] ?? 'support@primelifescience.com', ENT_QUOTES, 'UTF-8') ?>
                </a>
            </p>
            <p>&copy; <?= $year ?> <?= htmlspecialchars($company['name'] ?? 'Prime Life Science Corp.', ENT_QUOTES, 'UTF-8') ?>. <span data-i18n="footer.rights">Todos os direitos reservados.</span></p>
        </div>
    </div>
</footer>
</body>
</html>
