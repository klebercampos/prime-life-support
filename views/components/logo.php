<?php
declare(strict_types=1);

$logoClass = $logoClass ?? 'brand-lockup__logo';
$logoHref = $logoHref ?? '/';
?>
<a href="<?= htmlspecialchars($logoHref, ENT_QUOTES, 'UTF-8') ?>" class="brand-lockup">
    <img
        src="/assets/img/prime-life-science-logo.png"
        alt=""
        class="<?= htmlspecialchars($logoClass, ENT_QUOTES, 'UTF-8') ?>"
        width="674"
        height="261"
    >
    <span class="sr-only" data-i18n="brand.name">Prime Life Science Corp.</span>
</a>
