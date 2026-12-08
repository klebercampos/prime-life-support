<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Controllers;

use App\Helpers\Auth;
use App\Modules\Organizations\Repositories\Contact;
use App\Modules\Organizations\Repositories\Organization;
use App\Modules\Organizations\Repositories\OrganizationUser;
use App\Modules\Organizations\Services\OrganizationsService;
use App\Modules\Tickets\Services\TicketOrganizationQuery;
use App\Modules\Users\Repositories\User;
use PDO;
use RuntimeException;
use Throwable;

final class OrganizationController
{
    public function __construct(
        private readonly PDO $db,
        private readonly array $config,
        private readonly Auth $auth
    ) {
    }

    public function index(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $filters = [
            'q' => trim((string) ($_GET['q'] ?? '')),
            'type' => trim((string) ($_GET['type'] ?? 'all')),
            'status' => trim((string) ($_GET['status'] ?? 'all')),
            'page' => max(1, (int) ($_GET['page'] ?? 1)),
        ];
        $result = (new OrganizationsService($this->db))->search($filters);
        $organizations = $result['rows'];
        $total = $result['total'];
        $page = $result['page'];
        $pages = $result['pages'];
        $type = $filters['type'];
        $status = $filters['status'];
        $q = $filters['q'];
        $errors = flash_get('errors', []);
        $flash = flash_get('admin_success');
        $pageTitle = __('org.title') . ' | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin/organizations';
        $config = $this->config;
        $authUser = $this->auth->user();
        $backHref = '/?route=admin';

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/organizations.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function createForm(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $errors = flash_get('errors', []);
        $old = flash_get('old', []);
        $pageTitle = __('org.create') . ' | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin/organizations/create';
        $config = $this->config;
        $authUser = $this->auth->user();
        $backHref = '/?route=admin/organizations';
        $organization = null;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/organization_form.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function show(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        $id = (int) ($_GET['id'] ?? 0);
        $orgModel = new Organization($this->db);
        $organization = $id > 0 ? $orgModel->findById($id) : null;
        if ($organization === null) {
            flash_set('errors', ['org.error.not_found' => true]);
            redirect('/?route=admin/organizations');
        }

        $contactModel = new Contact($this->db);
        $contacts = $contactModel->listByOrganization($id);
        $members = (new OrganizationUser($this->db))->listByOrganization($id);
        $users = (new User($this->db))->listStaff(true);
        $openTickets = (new TicketOrganizationQuery($this->db))->countOpenForOrganization($id);
        $errors = flash_get('errors', []);
        $flash = flash_get('admin_success');
        $pageTitle = ($organization['name'] ?? __('org.title')) . ' | Prime Life Science';
        $currentPath = 'admin/organizations';
        $config = $this->config;
        $authUser = $this->auth->user();
        $backHref = '/?route=admin/organizations';
        $editMode = true;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/organization_detail.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function store(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/organizations/create');
        }

        $data = $this->normalizeOrg($_POST);
        $errors = [];
        if ($data['name'] === '') {
            $errors['org.error.invalid'] = true;
        }
        if (!in_array($data['type'], Organization::CREATABLE_TYPES, true)) {
            $errors['org.error.prime_create'] = true;
        }

        if ($errors !== []) {
            flash_set('errors', $errors);
            flash_set('old', $_POST);
            redirect('/?route=admin/organizations/create');
        }

        try {
            $id = (new Organization($this->db))->create($data);
        } catch (RuntimeException $e) {
            flash_set('errors', ['org.error.prime_create' => true]);
            flash_set('old', $_POST);
            redirect('/?route=admin/organizations/create');
        }

        flash_set('admin_success', 'org_created');
        redirect('/?route=admin/organizations/view&id=' . $id);
    }

    public function update(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/organizations');
        }

        $id = (int) ($_POST['organization_id'] ?? 0);
        $orgModel = new Organization($this->db);
        $existing = $orgModel->findById($id);
        if ($existing === null) {
            flash_set('errors', ['org.error.not_found' => true]);
            redirect('/?route=admin/organizations');
        }

        $data = $this->normalizeOrg($_POST);
        if ((string) $existing['type'] === Organization::TYPE_PRIME) {
            $data['type'] = Organization::TYPE_PRIME;
        }
        if ($data['name'] === '' || !in_array($data['type'], Organization::TYPES, true)) {
            flash_set('errors', ['org.error.invalid' => true]);
            redirect('/?route=admin/organizations/view&id=' . $id);
        }
        if ($data['type'] === Organization::TYPE_PRIME
            && (string) $existing['type'] !== Organization::TYPE_PRIME
        ) {
            flash_set('errors', ['org.error.prime_create' => true]);
            redirect('/?route=admin/organizations/view&id=' . $id);
        }

        // Keep active flag unless explicitly toggled via deactivate/activate.
        $data['is_active'] = !empty($existing['is_active']);

        try {
            $orgModel->update($id, $data);
        } catch (RuntimeException) {
            flash_set('errors', ['org.error.prime_create' => true]);
            redirect('/?route=admin/organizations/view&id=' . $id);
        }

        flash_set('admin_success', 'org_updated');
        redirect('/?route=admin/organizations/view&id=' . $id);
    }

    public function deactivate(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/organizations');
        }

        $id = (int) ($_POST['organization_id'] ?? 0);
        $org = (new Organization($this->db))->findById($id);
        if ($org === null) {
            flash_set('errors', ['org.error.not_found' => true]);
            redirect('/?route=admin/organizations');
        }
        if ((string) $org['type'] === Organization::TYPE_PRIME) {
            flash_set('errors', ['org.error.prime_locked' => true]);
            redirect('/?route=admin/organizations/view&id=' . $id);
        }

        $open = (new TicketOrganizationQuery($this->db))->countOpenForOrganization($id);
        if ($open > 0) {
            flash_set('errors', ['org.error.has_open_tickets' => true]);
            redirect('/?route=admin/organizations/view&id=' . $id);
        }

        (new OrganizationsService($this->db))->deactivate($id);
        flash_set('admin_success', 'org_deactivated');
        redirect('/?route=admin/organizations/view&id=' . $id);
    }

    public function activate(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/organizations');
        }

        $id = (int) ($_POST['organization_id'] ?? 0);
        try {
            (new OrganizationsService($this->db))->activate($id);
        } catch (Throwable) {
            flash_set('errors', ['org.error.not_found' => true]);
            redirect('/?route=admin/organizations');
        }
        flash_set('admin_success', 'org_activated');
        redirect('/?route=admin/organizations/view&id=' . $id);
    }

    public function storeContact(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/organizations');
        }

        $orgId = (int) ($_POST['organization_id'] ?? 0);
        $org = (new Organization($this->db))->findById($orgId);
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $isPrimary = !empty($_POST['is_primary']);

        if ($org === null || $orgId <= 0 || $name === '') {
            flash_set('errors', ['org.error.contact_invalid' => true]);
            redirect('/?route=admin/organizations/view&id=' . $orgId);
        }

        if ((string) $org['type'] === Organization::TYPE_DISTRIBUTOR && $isPrimary) {
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                flash_set('errors', ['org.error.distributor_primary_email' => true]);
                redirect('/?route=admin/organizations/view&id=' . $orgId);
            }
        }

        (new Contact($this->db))->create([
            'organization_id' => $orgId,
            'name' => $name,
            'email' => $email,
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'job_title' => trim((string) ($_POST['job_title'] ?? '')),
            'is_primary' => $isPrimary,
            'is_active' => true,
        ]);
        flash_set('admin_success', 'contact_created');
        redirect('/?route=admin/organizations/view&id=' . $orgId);
    }

    public function attachUser(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/organizations');
        }

        $orgId = (int) ($_POST['organization_id'] ?? 0);
        $userId = (int) ($_POST['user_id'] ?? 0);
        $memberRole = trim((string) ($_POST['member_role'] ?? 'member'));
        if ($orgId <= 0 || $userId <= 0) {
            flash_set('errors', ['org.error.member_invalid' => true]);
            redirect('/?route=admin/organizations/view&id=' . $orgId);
        }

        (new OrganizationUser($this->db))->attach($orgId, $userId, $memberRole !== '' ? $memberRole : 'member');
        flash_set('admin_success', 'member_attached');
        redirect('/?route=admin/organizations/view&id=' . $orgId);
    }

    public function detachUser(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/organizations');
        }

        $orgId = (int) ($_POST['organization_id'] ?? 0);
        $userId = (int) ($_POST['user_id'] ?? 0);
        (new OrganizationUser($this->db))->detach($orgId, $userId);
        flash_set('admin_success', 'member_detached');
        redirect('/?route=admin/organizations/view&id=' . $orgId);
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    private function normalizeOrg(array $post): array
    {
        return [
            'name' => trim((string) ($post['name'] ?? '')),
            'type' => trim((string) ($post['type'] ?? '')),
            'account_number' => trim((string) ($post['account_number'] ?? '')),
            'email' => strtolower(trim((string) ($post['email'] ?? ''))),
            'phone' => trim((string) ($post['phone'] ?? '')),
            'address' => trim((string) ($post['address'] ?? '')),
            'city' => trim((string) ($post['city'] ?? '')),
            'state' => trim((string) ($post['state'] ?? '')),
            'zip_code' => trim((string) ($post['zip_code'] ?? '')),
            'fax' => trim((string) ($post['fax'] ?? '')),
            'notes' => trim((string) ($post['notes'] ?? '')),
            'is_active' => !empty($post['is_active']),
        ];
    }
}
