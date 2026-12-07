<?php

declare(strict_types=1);

/**
 * Front Controller — Prime Life Science Support
 */

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once dirname(__DIR__) . '/config/database.php';

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\FileController;
use App\Controllers\OrganizationController;
use App\Controllers\RmaController;
use App\Controllers\TicketController;
use App\Helpers\Auth;

$config = app_config();
$route = trim((string) ($_GET['route'] ?? ''), '/');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

// Health before DB bootstrap so ?route=health still returns JSON when DB is down.
// Prefer hitting /health (public/health.php) in production.
if ($route === 'health') {
    require dirname(__DIR__) . '/public/health.php';
}

$pdo = db();
$auth = new Auth($pdo, $config);
$authUser = $auth->user();

$controller = new TicketController($pdo, $config);
$admin = new AdminController($pdo, $config, $auth);
$rma = new RmaController($pdo, $config, $auth);
$authController = new AuthController($pdo, $config, $auth);
$files = new FileController($pdo, $config, $auth);
$organizations = new OrganizationController($pdo, $config, $auth);

switch ($route) {
    case '':
    case 'home':
        $pageTitle = $config['app']['name'];
        $currentPath = 'home';
        require dirname(__DIR__) . '/views/layout/header.php';
        ?>
        <section class="hero">
            <p class="kicker" data-i18n="brand.support">Suporte &amp; RMA</p>
            <h1 data-i18n="brand.name">Prime Life Science Corp.</h1>
            <p class="hero__lead" data-i18n="home.intro">Portal oficial de suporte ao cliente, acompanhamento de chamados e emissão de RMA.</p>
            <div class="hero__actions">
                <a href="/?route=ticket/create" class="btn btn-primary" data-i18n="nav.new_ticket">Abrir Chamado</a>
                <a href="/?route=ticket/track" class="btn btn-ghost" data-i18n="nav.track_ticket">Acompanhar Chamado</a>
            </div>
        </section>
        <section class="feature-grid">
            <a class="feature-card" href="/?route=ticket/create">
                <strong data-i18n="nav.new_ticket">Abrir Chamado</strong>
                <span data-i18n="client.create_subtitle">Preencha seus dados, do equipamento e descreva o problema.</span>
            </a>
            <a class="feature-card" href="/?route=ticket/track">
                <strong data-i18n="nav.track_ticket">Acompanhar Chamado</strong>
                <span data-i18n="client.track_subtitle">Informe o protocolo e o e-mail para consultar o status.</span>
            </a>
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

    case 'auth/login':
        if ($method === 'POST') {
            $authController->login();
        } else {
            $authController->loginForm();
        }
        break;

    case 'auth/logout':
        $authController->logout();
        break;

    case 'auth/forgot':
        if ($method === 'POST') {
            $authController->forgot();
        } else {
            $authController->forgotForm();
        }
        break;

    case 'auth/reset':
        if ($method === 'POST') {
            $authController->reset();
        } else {
            $authController->resetForm();
        }
        break;

    case 'auth/password/change':
        if ($method === 'POST') {
            $authController->changePassword();
        } else {
            $authController->changePasswordForm();
        }
        break;

    case 'admin':
        $admin->dashboard();
        break;

    case 'admin/equipment':
        $admin->equipment();
        break;

    case 'admin/export':
        $admin->export();
        break;

    case 'admin/notifications':
        $admin->notifications();
        break;

    case 'admin/notifications/settings':
        if ($method !== 'POST') {
            redirect('/?route=admin/notifications');
        }
        $admin->saveNotificationSettings();
        break;

    case 'admin/notifications/resend':
        if ($method !== 'POST') {
            redirect('/?route=admin/notifications');
        }
        $admin->resendNotification();
        break;

    case 'admin/notifications/process':
        if ($method !== 'POST') {
            redirect('/?route=admin/notifications');
        }
        $admin->processNotificationQueue();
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

    case 'admin/assign':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $admin->assign();
        break;

    case 'admin/claim':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $admin->claim();
        break;

    case 'admin/reply':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $admin->reply();
        break;

    case 'admin/users':
        $authController->users();
        break;

    case 'admin/users/store':
        if ($method !== 'POST') {
            redirect('/?route=admin/users');
        }
        $authController->storeUser();
        break;

    case 'admin/users/update':
        if ($method !== 'POST') {
            redirect('/?route=admin/users');
        }
        $authController->updateUser();
        break;

    case 'admin/organizations':
        $organizations->index();
        break;

    case 'admin/organizations/view':
        $organizations->show();
        break;

    case 'admin/organizations/store':
        if ($method !== 'POST') {
            redirect('/?route=admin/organizations');
        }
        $organizations->store();
        break;

    case 'admin/organizations/update':
        if ($method !== 'POST') {
            redirect('/?route=admin/organizations');
        }
        $organizations->update();
        break;

    case 'admin/organizations/contact':
        if ($method !== 'POST') {
            redirect('/?route=admin/organizations');
        }
        $organizations->storeContact();
        break;

    case 'admin/organizations/attach-user':
        if ($method !== 'POST') {
            redirect('/?route=admin/organizations');
        }
        $organizations->attachUser();
        break;

    case 'admin/organizations/detach-user':
        if ($method !== 'POST') {
            redirect('/?route=admin/organizations');
        }
        $organizations->detachUser();
        break;

    case 'admin/participant/add':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $admin->addParticipant();
        break;

    case 'admin/participant/remove':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $admin->removeParticipant();
        break;

    case 'admin/invite':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $admin->createInvite();
        break;

    case 'admin/invite/revoke':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $admin->revokeInvite();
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

    case 'rma/lifecycle':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $rma->updateLifecycle();
        break;

    case 'rma/revise':
        if ($method !== 'POST') {
            redirect('/?route=admin');
        }
        $rma->revise();
        break;

    case 'file/download':
        $files->download();
        break;

    default:
        http_response_code(404);
        $pageTitle = '404 | ' . $config['app']['name'];
        $currentPath = '404';
        require dirname(__DIR__) . '/views/layout/header.php';
        echo '<section class="hero"><p class="kicker">404</p><h1>404</h1><p class="hero__lead" data-i18n="common.not_found">Página não encontrada.</p></section>';
        require dirname(__DIR__) . '/views/layout/footer.php';
        break;
}
