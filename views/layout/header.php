<?php
declare(strict_types=1);

$config = $config ?? require dirname(__DIR__, 2) . '/config/config.php';
$pageTitle = $pageTitle ?? ($config['app']['name'] ?? 'Prime Life Science Support');
$currentPath = $currentPath ?? ($_GET['route'] ?? '/');
if (!isset($authUser)) {
    $authUser = $_SESSION['auth_user'] ?? null;
}
$navCurrent = static function (bool $active): string {
    return $active ? ' site-nav__link is-current' : ' site-nav__link';
};
?>
<!DOCTYPE html>
<html lang="pt-BR">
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
    <link rel="stylesheet" href="/assets/css/brand.css">
    <link rel="stylesheet" href="/css/app.css">
    <script src="/js/i18n.js" defer></script>
</head>
<body class="min-h-screen flex flex-col">
<header class="site-header">
    <div class="shell site-header__bar">
        <?php $logoClass = 'brand-lockup__logo'; require dirname(__DIR__) . '/components/logo.php'; ?>

        <nav class="site-nav" aria-label="Main">
            <a href="/?route=ticket/create" class="<?= $navCurrent($currentPath === 'ticket/create') ?>" data-i18n="nav.new_ticket">Abrir Chamado</a>
            <a href="/?route=ticket/track" class="<?= $navCurrent($currentPath === 'ticket/track') ?>" data-i18n="nav.track_ticket">Acompanhar Chamado</a>
            <?php if (is_array($authUser)): ?>
                <?php if (($authUser['role'] ?? '') === 'distributor'): ?>
                    <a href="/?route=admin" class="<?= $navCurrent($currentPath === 'admin' || str_starts_with((string) $currentPath, 'admin/ticket')) ?>" data-i18n="nav.distributor_portal">Portal Distribuidor</a>
                <?php else: ?>
                    <a href="/?route=admin" class="<?= $navCurrent($currentPath === 'admin' || str_starts_with((string) $currentPath, 'admin/ticket')) ?>" data-i18n="nav.admin">Painel Prime Life</a>
                    <a href="/?route=admin/equipment" class="<?= $navCurrent($currentPath === 'admin/equipment') ?>" data-i18n="admin.equipment">Equipamento</a>
                    <a href="/?route=admin/organizations" class="<?= $navCurrent(str_starts_with((string) $currentPath, 'admin/organizations')) ?>" data-i18n="nav.organizations">Organizações</a>
                    <a href="/?route=admin/notifications" class="<?= $navCurrent($currentPath === 'admin/notifications') ?>" data-i18n="nav.notifications">Notificações</a>
                    <?php if (($authUser['role'] ?? '') === 'admin'): ?>
                        <a href="/?route=admin/users" class="<?= $navCurrent($currentPath === 'admin/users') ?>" data-i18n="nav.users">Usuários</a>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        </nav>

        <div class="lang-switch" role="group" aria-label="Language">
            <span class="sr-only" data-i18n="nav.language">Idioma</span>
            <button type="button" data-set-lang="pt-BR" class="lang-btn" aria-pressed="false">
                <span data-i18n="lang.pt">Português (BR)</span>
            </button>
            <button type="button" data-set-lang="en-US" class="lang-btn" aria-pressed="false">
                <span data-i18n="lang.en">English (US)</span>
            </button>
            <?php if (is_array($authUser)): ?>
                <form method="post" action="/?route=auth/logout" class="inline">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <button type="submit" class="lang-btn" data-i18n="nav.logout">Sair</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</header>
<main class="shell site-main">
