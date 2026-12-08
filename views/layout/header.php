<?php
declare(strict_types=1);

$config = $config ?? require dirname(__DIR__, 2) . '/config/config.php';
$pageTitle = $pageTitle ?? ($config['app']['name'] ?? 'Prime Life Science Support');
$currentPath = $currentPath ?? ($_GET['route'] ?? '/');
if (!isset($authUser)) {
    $authUser = $_SESSION['auth_user'] ?? null;
}
$plsLocale = (($_COOKIE['pls_lang'] ?? '') === 'en-US') ? 'en-US' : 'pt-BR';
$plsLangExport = [];
$plsKernel = function_exists('app') ? app() : null;
if ($plsKernel instanceof \App\Core\Kernel) {
    $plsLangExport = $plsKernel->lang->all();
}
?>
<!DOCTYPE html>
<html lang="<?= $plsLocale === 'en-US' ? 'en' : 'pt-BR' ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link rel="icon" href="/assets/img/prime-life-science-logo.png" type="image/png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                    },
                    colors: {
                        slate: {
                            50: '#f5f8ff',
                            100: '#e8eefb',
                            200: '#d3def3',
                            300: '#b4c4e4',
                            400: '#8b97b8',
                            500: '#73748c',
                            600: '#4a6296',
                            700: '#204289',
                            800: '#183472',
                            900: '#12264f',
                        },
                        sky: {
                            50: '#eef4ff',
                            100: '#dce8ff',
                            200: '#c5d7ff',
                            600: '#2b6cf5',
                            700: '#2b6cf5',
                            800: '#1a56d6',
                            900: '#204289',
                        },
                    },
                },
            },
        };
    </script>
    <link rel="stylesheet" href="/assets/css/brand.css?v=<?= (int) (@filemtime(dirname(__DIR__, 2) . '/public/assets/css/brand.css') ?: time()) ?>">
    <link rel="stylesheet" href="/css/app.css?v=<?= (int) (@filemtime(dirname(__DIR__, 2) . '/public/css/app.css') ?: time()) ?>">
    <script>window.PLS_LANG = <?= json_encode($plsLangExport, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
    <script src="/js/i18n.js" defer></script>
</head>
<?php
$plsMenuUser = is_array($authUser) ? $authUser : null;
$plsRole = $plsMenuUser !== null ? (string) ($plsMenuUser['role'] ?? '') : '';
$plsRoles = [];
if ($plsMenuUser !== null && isset($plsMenuUser['roles']) && is_array($plsMenuUser['roles'])) {
    foreach ($plsMenuUser['roles'] as $plsR) {
        if (is_string($plsR) && $plsR !== '') {
            $plsRoles[] = $plsR;
        }
    }
}
if ($plsRole !== '' && !in_array($plsRole, $plsRoles, true)) {
    $plsRoles[] = $plsRole;
}
$plsTeamBar = array_intersect($plsRoles, ['admin', 'agent', 'finance', 'distributor']) !== [];
$plsMenuItems = \App\Core\Menu::items($plsMenuUser, (string) $currentPath);
$plsMainItems = [];
$plsPublicItems = [];
foreach ($plsMenuItems as $plsItem) {
    if ($plsTeamBar && ($plsItem['_group'] ?? '') === 'public') {
        $plsPublicItems[] = $plsItem;
        continue;
    }
    $plsMainItems[] = $plsItem;
}
$plsUserName = $plsMenuUser !== null ? trim((string) ($plsMenuUser['name'] ?? '')) : '';
?>
<body class="min-h-screen flex flex-col<?= $plsTeamBar ? ' has-team-header' : '' ?>">
<header class="site-header<?= $plsTeamBar ? ' site-header--team' : '' ?>">
    <div class="shell site-header__bar">
        <?php $logoClass = 'brand-lockup__logo'; require dirname(__DIR__) . '/components/logo.php'; ?>

        <nav class="site-nav" aria-label="<?= e(__('nav.main')) ?>">
            <?php foreach ($plsMainItems as $plsItem): ?>
                <?= \App\Core\Menu::link($plsItem) ?>
            <?php endforeach; ?>
            <?php if ($plsPublicItems !== []): ?>
                <details class="nav-menu">
                    <summary class="site-nav__link" data-i18n="nav.public_portal"><?= e(__('nav.public_portal')) ?></summary>
                    <div class="nav-menu__panel">
                        <?php foreach ($plsPublicItems as $plsItem): ?>
                            <?= \App\Core\Menu::link($plsItem, 'nav-menu__link') ?>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
        </nav>

        <?php if ($plsTeamBar): ?>
            <details class="user-menu">
                <summary class="site-nav__link" aria-label="<?= e(__('nav.account')) ?>">
                    <span data-i18n="nav.account" class="sr-only"><?= e(__('nav.account')) ?></span>
                    <?= e($plsUserName !== '' ? $plsUserName : __('nav.account')) ?>
                </summary>
                <div class="user-menu__panel">
                    <div class="lang-switch" role="group" aria-label="<?= e(__('nav.language')) ?>">
                        <span class="sr-only" data-i18n="nav.language"><?= e(__('nav.language')) ?></span>
                        <button type="button" data-set-lang="pt-BR" class="lang-btn" aria-pressed="false">
                            <span data-i18n="lang.pt"><?= e(__('lang.pt')) ?></span>
                        </button>
                        <button type="button" data-set-lang="en-US" class="lang-btn" aria-pressed="false">
                            <span data-i18n="lang.en"><?= e(__('lang.en')) ?></span>
                        </button>
                    </div>
                    <form method="post" action="/?route=auth/logout">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <button type="submit" class="user-menu__logout" data-i18n="nav.logout"><?= e(__('nav.logout')) ?></button>
                    </form>
                </div>
            </details>
        <?php else: ?>
            <div class="lang-switch" role="group" aria-label="<?= e(__('nav.language')) ?>">
                <span class="sr-only" data-i18n="nav.language"><?= e(__('nav.language')) ?></span>
                <button type="button" data-set-lang="pt-BR" class="lang-btn" aria-pressed="false">
                    <span data-i18n="lang.pt"><?= e(__('lang.pt')) ?></span>
                </button>
                <button type="button" data-set-lang="en-US" class="lang-btn" aria-pressed="false">
                    <span data-i18n="lang.en"><?= e(__('lang.en')) ?></span>
                </button>
            </div>
        <?php endif; ?>
    </div>
</header>
<main class="shell site-main">
