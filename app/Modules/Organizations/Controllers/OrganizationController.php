<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Controllers;

use App\Helpers\Auth;
use App\Models\Contact;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use PDO;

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
        $authUser = $this->auth->requireLogin();
        $type = trim((string) ($_GET['type'] ?? 'all'));
        $orgModel = new Organization($this->db);
        $organizations = $orgModel->list($type === 'all' ? null : $type);
        $errors = flash_get('errors', []);
        $flash = flash_get('admin_success');
        $pageTitle = 'Organizações | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin/organizations';
        $config = $this->config;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/organizations.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function show(): void
    {
        $authUser = $this->auth->requireLogin();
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
        $users = (new User($this->db))->all();
        $errors = flash_get('errors', []);
        $flash = flash_get('admin_success');
        $pageTitle = ($organization['name'] ?? 'Organização') . ' | Prime Life Science';
        $currentPath = 'admin/organizations';
        $config = $this->config;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/organization_detail.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function store(): void
    {
        $this->auth->requireLogin();
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/organizations');
        }

        $data = $this->normalizeOrg($_POST);
        if ($data['name'] === '' || !in_array($data['type'], Organization::TYPES, true)) {
            flash_set('errors', ['org.error.invalid' => true]);
            redirect('/?route=admin/organizations');
        }

        // Nikon must not be the only hard-coded distributor; creation via UI is allowed for any name.
        $id = (new Organization($this->db))->create($data);
        flash_set('admin_success', 'org_created');
        redirect('/?route=admin/organizations/view&id=' . $id);
    }

    public function update(): void
    {
        $this->auth->requireLogin();
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/organizations');
        }

        $id = (int) ($_POST['organization_id'] ?? 0);
        $orgModel = new Organization($this->db);
        if ($orgModel->findById($id) === null) {
            flash_set('errors', ['org.error.not_found' => true]);
            redirect('/?route=admin/organizations');
        }

        $data = $this->normalizeOrg($_POST);
        if ($data['name'] === '' || !in_array($data['type'], Organization::TYPES, true)) {
            flash_set('errors', ['org.error.invalid' => true]);
            redirect('/?route=admin/organizations/view&id=' . $id);
        }

        $orgModel->update($id, $data);
        flash_set('admin_success', 'org_updated');
        redirect('/?route=admin/organizations/view&id=' . $id);
    }

    public function storeContact(): void
    {
        $this->auth->requireLogin();
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/organizations');
        }

        $orgId = (int) ($_POST['organization_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        if ($orgId <= 0 || $name === '') {
            flash_set('errors', ['org.error.contact_invalid' => true]);
            redirect('/?route=admin/organizations/view&id=' . $orgId);
        }

        (new Contact($this->db))->create([
            'organization_id' => $orgId,
            'name' => $name,
            'email' => $email,
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'job_title' => trim((string) ($_POST['job_title'] ?? '')),
            'is_primary' => !empty($_POST['is_primary']),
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
