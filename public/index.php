<?php

declare(strict_types=1);

/**
 * Front Controller — Prime Life Science Support
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/config/database.php';

use App\Controllers\AdminController;
use App\Controllers\RmaController;
use App\Controllers\TicketController;

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$config = app_config();
$route = trim((string) ($_GET['route'] ?? ''), '/');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

$pdo = db();
$controller = new TicketController($pdo, $config);
$admin = new AdminController($pdo, $config);
$rma = new RmaController($pdo, $config);

switch ($route) {
    case '':
    case 'home':
        $pageTitle = $config['app']['name'];
        $currentPath = 'home';
        require dirname(__DIR__) . '/views/layout/header.php';
        ?>
        <section class="rounded-lg border border-slate-200 bg-white p-8 shadow-sm">
            <h1 class="text-2xl font-semibold tracking-tight text-slate-900" data-i18n="brand.name">Prime Life Science Corp.</h1>
            <p class="mt-2 text-slate-600" data-i18n="brand.support">Suporte &amp; RMA</p>
            <p class="mt-4 max-w-2xl text-slate-600" data-i18n="home.intro">Portal oficial de suporte ao cliente, acompanhamento de chamados e emissão de RMA.</p>
            <div class="mt-8 flex flex-wrap gap-3">
                <a href="/?route=ticket/create" class="rounded bg-slate-900 px-4 py-2 text-sm text-white hover:bg-slate-800" data-i18n="nav.new_ticket">Abrir Chamado</a>
                <a href="/?route=ticket/track" class="rounded border border-slate-300 px-4 py-2 text-sm text-slate-800 hover:bg-slate-50" data-i18n="nav.track_ticket">Acompanhar Chamado</a>
            </div>
        </section>
        <?php
        require dirname(__DIR__) . '/views/layout/footer.php';
        break;

    case 'ticket/create':
        $controller->create();
        break;

    case 'ticket/store':
        if ($method !== 'POST') {
            redirect('/?route=ticket/create');
        }
        $controller->store();
        break;

    case 'ticket/receipt':
        $controller->receipt();
        break;

    case 'ticket/track':
        $controller->track();
        break;

    case 'ticket/lookup':
        if ($method !== 'POST') {
            redirect('/?route=ticket/track');
        }
        $controller->lookup();
        break;

    case 'ticket/message':
        if ($method !== 'POST') {
            redirect('/?route=ticket/track');
        }
        $controller->addMessage();
        break;

    case 'admin':
        $admin->dashboard();
        break;

    case 'admin/ticket':
        $admin->show();
        break;

    case 'admin/status':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $admin->updateStatus();
        break;

    case 'admin/reply':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $admin->reply();
        break;

    case 'rma/create':
        $rma->create();
        break;

    case 'rma/store':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $rma->store();
        break;

    case 'rma/print':
        $rma->print();
        break;

    default:
        http_response_code(404);
        $pageTitle = '404 | ' . $config['app']['name'];
        $currentPath = '404';
        require dirname(__DIR__) . '/views/layout/header.php';
        echo '<section class="rounded-lg border border-slate-200 bg-white p-8 shadow-sm"><h1 class="text-xl font-semibold">404</h1><p class="mt-2 text-slate-600" data-i18n="common.not_found">Página não encontrada.</p></section>';
        require dirname(__DIR__) . '/views/layout/footer.php';
        break;
}
