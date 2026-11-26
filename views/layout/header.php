<?php
declare(strict_types=1);

$config = $config ?? require dirname(__DIR__, 2) . '/config/config.php';
$pageTitle = $pageTitle ?? ($config['app']['name'] ?? 'Prime Life Science Support');
$currentPath = $currentPath ?? ($_GET['route'] ?? '/');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/css/app.css">
    <script src="/js/i18n.js" defer></script>
</head>
<body class="min-h-screen flex flex-col bg-slate-50 text-slate-900">
<header class="border-b border-slate-200 bg-white">
    <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-4 py-4">
        <a href="/" class="flex flex-col leading-tight">
            <span class="text-lg font-semibold tracking-tight text-slate-900" data-i18n="brand.name">Prime Life Science Corp.</span>
            <span class="text-xs uppercase tracking-[0.16em] text-slate-500" data-i18n="brand.support">Suporte &amp; RMA</span>
        </a>

        <nav class="flex flex-wrap items-center gap-3 text-sm" aria-label="Main">
            <a href="/?route=ticket/create" class="rounded px-2 py-1 hover:bg-slate-100 <?= $currentPath === 'ticket/create' ? 'font-semibold text-sky-700' : 'text-slate-700' ?>" data-i18n="nav.new_ticket">Abrir Chamado</a>
            <a href="/?route=ticket/track" class="rounded px-2 py-1 hover:bg-slate-100 <?= $currentPath === 'ticket/track' ? 'font-semibold text-sky-700' : 'text-slate-700' ?>" data-i18n="nav.track_ticket">Acompanhar Chamado</a>
            <a href="/?route=admin" class="rounded px-2 py-1 hover:bg-slate-100 <?= str_starts_with((string) $currentPath, 'admin') ? 'font-semibold text-sky-700' : 'text-slate-700' ?>" data-i18n="nav.admin">Painel Prime Life</a>
        </nav>

        <div class="flex items-center gap-2" role="group" aria-label="Language">
            <span class="sr-only" data-i18n="nav.language">Idioma</span>
            <button type="button" data-set-lang="pt-BR" class="lang-btn rounded border border-slate-200 px-2.5 py-1 text-sm hover:bg-slate-100" aria-pressed="false">
                🇧🇷 <span data-i18n="lang.pt">Português (BR)</span>
            </button>
            <button type="button" data-set-lang="en-US" class="lang-btn rounded border border-slate-200 px-2.5 py-1 text-sm hover:bg-slate-100" aria-pressed="false">
                🇺🇸 <span data-i18n="lang.en">English (US)</span>
            </button>
        </div>
    </div>
</header>
<main class="mx-auto w-full max-w-6xl flex-1 px-4 py-8">
