<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Controllers;

use App\Helpers\Auth;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Ticket;
use App\Models\User;
use App\Modules\Dashboard\Services\DashboardFilters;
use App\Modules\Dashboard\Services\SavedViews;
use App\Modules\Dashboard\Services\StaffAccess;
use App\Modules\Dashboard\Services\TicketListQuery;
use App\Modules\Tickets\Services\TicketStatus;
use PDO;

final class DashboardController
{
    public function __construct(
        private readonly PDO $db,
        private readonly array $config,
        private readonly Auth $auth
    ) {
    }

    public function index(): void
    {
        $user = $this->auth->requireLogin([
            Auth::ROLE_ADMIN,
            Auth::ROLE_AGENT,
            Auth::ROLE_DISTRIBUTOR,
            Auth::ROLE_FINANCE,
        ]);

        if (($user['role'] ?? '') === Auth::ROLE_DISTRIBUTOR) {
            $this->distributor($user);
            return;
        }

        $filters = DashboardFilters::fromQuery($_GET);
        $query = new TicketListQuery($this->db);
        $result = $query->page($filters, (int) $user['id'], (string) ($user['name'] ?? ''));
        $indicators = $query->indicators((int) $user['id'], (string) ($user['name'] ?? ''));
        $staleDays = DashboardFilters::staleDays();
        $showFinance = StaffAccess::seesFinance($this->db, $user);
        $finance = $showFinance ? $query->financePage((int) $filters['rpage']) : null;
        $unverifiedCount = StaffAccess::isAdmin($user) ? $query->countUnverified() : null;
        $savedViews = (new SavedViews($this->db))->listFor((int) $user['id']);

        $orgModel = new Organization($this->db);
        $staffUsers = (new User($this->db))->listStaff(true);
        $agents = $this->agentNames($staffUsers);
        $distributors = $orgModel->list(Organization::TYPE_DISTRIBUTOR, true);
        $endCustomers = $orgModel->list(Organization::TYPE_END_CUSTOMER, true);
        $statuses = TicketStatus::TEAM_CODES;
        $newCount = $indicators['new'] ?? 0;
        $tickets = $result['rows'];
        $total = $result['total'];
        $page = $result['page'];
        $pages = $result['pages'];
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);
        $isDistributorPortal = false;
        $pageTitle = __('dashboard.title') . ' | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;
        $authUser = $user;
        $pageScripts = ['/js/dashboard.js'];

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/dashboard.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function saveView(): void
    {
        $user = $this->auth->requireLogin([
            Auth::ROLE_ADMIN,
            Auth::ROLE_AGENT,
            Auth::ROLE_FINANCE,
        ]);
        $back = DashboardFilters::toQuery(DashboardFilters::fromQuery($_POST));
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['dashboard.error.csrf' => true]);
            redirect($back);
        }
        $saved = (new SavedViews($this->db))->save(
            (int) $user['id'],
            (string) ($_POST['view_name'] ?? ''),
            DashboardFilters::fromQuery($_POST)
        );
        flash_set('admin_success', $saved ? 'dashboard.success.view_saved' : 'dashboard.error.view_save');
        if (!$saved) {
            flash_set('errors', ['dashboard.error.view_save' => true]);
        }
        redirect($back);
    }

    public function deleteView(): void
    {
        $user = $this->auth->requireLogin([
            Auth::ROLE_ADMIN,
            Auth::ROLE_AGENT,
            Auth::ROLE_FINANCE,
        ]);
        $back = DashboardFilters::toQuery(DashboardFilters::fromQuery($_POST));
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['dashboard.error.csrf' => true]);
            redirect($back);
        }
        (new SavedViews($this->db))->delete((int) $user['id'], (int) ($_POST['view_id'] ?? 0));
        flash_set('admin_success', 'dashboard.success.view_deleted');
        redirect($back);
    }

    /**
     * @param array<string, mixed> $user
     */
    private function distributor(array $user): void
    {
        $orgLinks = (new OrganizationUser($this->db))->listByUser((int) $user['id']);
        $ticketModel = new Ticket($this->db);
        $all = [];
        foreach ($orgLinks as $link) {
            if (($link['organization_type'] ?? '') !== Organization::TYPE_DISTRIBUTOR) {
                continue;
            }
            foreach ($ticketModel->listForDistributorOrganization((int) $link['organization_id']) as $row) {
                $all[(int) $row['id']] = $row;
            }
        }
        $all = array_values($all);
        $total = count($all);
        $pages = max(1, (int) ceil($total / TicketListQuery::PER_PAGE));
        $page = (int) ($_GET['page'] ?? 1);
        if ($page < 1) {
            $page = 1;
        }
        if ($page > $pages) {
            $page = $pages;
        }
        $tickets = array_slice($all, ($page - 1) * TicketListQuery::PER_PAGE, TicketListQuery::PER_PAGE);
        $statuses = TicketStatus::TEAM_CODES;
        $newCount = 0;
        $flash = flash_get('admin_success');
        $errors = flash_get('errors', []);
        $isDistributorPortal = true;
        $filters = DashboardFilters::fromQuery([]);
        $pageTitle = __('dashboard.distributor_title') . ' | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin';
        $config = $this->config;
        $authUser = $user;
        $pageScripts = ['/js/dashboard.js'];

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/dashboard.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    /**
     * @param list<array<string, mixed>> $staffUsers
     * @return list<string>
     */
    private function agentNames(array $staffUsers): array
    {
        $names = [];
        foreach ($staffUsers as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name !== '') {
                $names[$name] = $name;
            }
        }
        foreach (Ticket::AGENTS as $legacy) {
            $names[$legacy] = $legacy;
        }

        return array_values($names);
    }
}
