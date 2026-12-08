<?php

declare(strict_types=1);

namespace App\Modules\Users\Controllers;

use App\Core\AuditLog;
use App\Helpers\Auth;
use App\Helpers\Mailer;
use App\Models\AccessToken;
use App\Modules\Users\Repositories\User;
use App\Modules\Users\Repositories\UserRole;
use App\Modules\Users\Services\UsersService;
use PDO;
use RuntimeException;

final class UsersController
{
    public function __construct(
        private readonly PDO $db,
        private readonly array $config,
        private readonly Auth $auth
    ) {
    }

    public function index(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        $userModel = new User($this->db);
        $roleRepo = new UserRole($this->db);
        $rows = $userModel->all();
        $users = [];
        foreach ($rows as $row) {
            // Staff management excludes pure distributor logins from the quick finance board.
            $roles = $roleRepo->listForUser((int) $row['id']);
            if ($roles === ['distributor'] || ((string) $row['role'] === 'distributor' && $roles === [])) {
                continue;
            }
            $row['roles'] = $roles;
            $users[] = $row;
        }

        $errors = flash_get('errors', []);
        $flash = flash_get('admin_success');
        $pageTitle = __('auth.users_title') . ' | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin/users';
        $config = $this->config;
        $authUser = $this->auth->user();
        $backHref = '/?route=admin';

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/users.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function store(): void
    {
        $actor = $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/users');
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $active = !empty($_POST['is_active']);
        $roles = $this->rolesFromPost($_POST);

        $errors = [];
        if ($name === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['auth.error.user_invalid'] = true;
        }
        if (strlen($password) < 8) {
            $errors['auth.error.password_short'] = true;
        }
        if ($roles === []) {
            $errors['auth.error.role'] = true;
        }

        $userModel = new User($this->db);
        if ($userModel->findByEmail($email) !== null) {
            $errors['auth.error.email_exists'] = true;
        }

        if ($errors !== []) {
            flash_set('errors', $errors);
            redirect('/?route=admin/users');
        }

        $primary = in_array('admin', $roles, true) ? 'admin' : (in_array('agent', $roles, true) ? 'agent' : 'finance');
        $id = $userModel->create($name, $email, $password, $primary, $active);
        // Replace the single role inserted by create() with the full combinable set.
        (new UserRole($this->db))->replaceStaffRoles($id, $roles);

        (new AuditLog($this->db))->record(
            'user_created',
            'user',
            (string) $id,
            null,
            'roles=' . implode(',', $roles) . '; active=' . ($active ? '1' : '0'),
            (int) $actor['id'],
            (string) $actor['email'],
            client_ip()
        );
        flash_set('admin_success', 'user_created');
        redirect('/?route=admin/users');
    }

    public function update(): void
    {
        $actor = $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/users');
        }

        $id = (int) ($_POST['user_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $active = !empty($_POST['is_active']);
        $roles = $this->rolesFromPost($_POST);

        $userModel = new User($this->db);
        $existing = $userModel->findById($id);
        if ($existing === null) {
            flash_set('errors', ['auth.error.user_missing' => true]);
            redirect('/?route=admin/users');
        }

        if ($id === (int) $actor['id'] && !$active) {
            flash_set('errors', ['auth.error.self_deactivate' => true]);
            redirect('/?route=admin/users');
        }

        $dup = $userModel->findByEmail($email);
        if ($dup !== null && (int) $dup['id'] !== $id) {
            flash_set('errors', ['auth.error.email_exists' => true]);
            redirect('/?route=admin/users');
        }

        if ($password !== '' && strlen($password) < 8) {
            flash_set('errors', ['auth.error.password_short' => true]);
            redirect('/?route=admin/users');
        }

        $roleRepo = new UserRole($this->db);
        $beforeRoles = $roleRepo->listForUser($id);
        $hadAdmin = in_array('admin', $beforeRoles, true) && !empty($existing['is_active']);
        if ($hadAdmin && (!$active || !in_array('admin', $roles, true)) && $roleRepo->countActiveWithRole('admin') <= 1) {
            flash_set('errors', ['auth.error.last_admin' => true]);
            redirect('/?route=admin/users');
        }

        if ($roles === []) {
            flash_set('errors', ['auth.error.role' => true]);
            redirect('/?route=admin/users');
        }

        $primary = in_array('admin', $roles, true) ? 'admin' : (in_array('agent', $roles, true) ? 'agent' : 'finance');
        $before = 'roles=' . implode(',', $beforeRoles) . '; active=' . ((int) $existing['is_active']);
        $userModel->update($id, $name, $email, $primary, $active, $password !== '' ? $password : null);

        try {
            (new UsersService($this->db))->setStaffRoles($id, $roles, [
                'actor_id' => (int) $actor['id'],
                'actor_email' => (string) $actor['email'],
                'ip' => client_ip(),
            ]);
        } catch (RuntimeException $e) {
            if ($e->getMessage() === 'last_admin') {
                flash_set('errors', ['auth.error.last_admin' => true]);
                redirect('/?route=admin/users');
            }
            throw $e;
        }

        $afterRoles = $roleRepo->listForUser($id);
        $after = 'roles=' . implode(',', $afterRoles) . '; active=' . ($active ? '1' : '0')
            . ($password !== '' ? '; password_rotated=1' : '');

        (new AuditLog($this->db))->record(
            'user_updated',
            'user',
            (string) $id,
            $before,
            $after,
            (int) $actor['id'],
            (string) $actor['email'],
            client_ip()
        );

        flash_set('admin_success', 'user_updated');
        redirect('/?route=admin/users');
    }

    public function toggleFinance(): void
    {
        $actor = $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/users');
        }

        $id = (int) ($_POST['user_id'] ?? 0);
        $enable = !empty($_POST['enable']);
        $existing = (new User($this->db))->findById($id);
        if ($existing === null) {
            flash_set('errors', ['auth.error.user_missing' => true]);
            redirect('/?route=admin/users');
        }

        (new UsersService($this->db))->toggleFinance($id, $enable, [
            'actor_id' => (int) $actor['id'],
            'actor_email' => (string) $actor['email'],
            'ip' => client_ip(),
        ]);

        flash_set('admin_success', $enable ? 'finance_added' : 'finance_removed');
        redirect('/?route=admin/users');
    }

    public function sendReset(): void
    {
        $actor = $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/users');
        }

        $id = (int) ($_POST['user_id'] ?? 0);
        $user = (new User($this->db))->findById($id);
        if ($user === null || empty($user['is_active'])) {
            flash_set('errors', ['auth.error.user_missing' => true]);
            redirect('/?route=admin/users');
        }

        $email = (string) $user['email'];
        $tokenModel = new AccessToken($this->db);
        $tokenModel->revokeActiveForEmailPurpose($email, AccessToken::PURPOSE_PASSWORD_RESET);
        $ttl = (int) ($this->config['security']['password_reset_ttl'] ?? 1800);
        $created = $tokenModel->create(
            AccessToken::PURPOSE_PASSWORD_RESET,
            null,
            null,
            $email,
            null,
            $ttl,
            'prime'
        );
        $baseUrl = rtrim((string) ($this->config['app']['url'] ?? ''), '/');
        $resetUrl = $baseUrl . '/?route=auth/reset&token=' . urlencode($created['plain']);

        $mailer = new Mailer(
            $this->config['mail'] ?? [],
            (string) $this->config['app']['root_path'],
            $this->config['company'] ?? []
        );
        $mailer->sendPasswordReset(
            $email,
            (string) $user['name'],
            $resetUrl,
            ($_COOKIE['pls_lang'] ?? 'pt-BR') === 'en-US' ? 'en-US' : 'pt-BR'
        );

        (new AuditLog($this->db))->record(
            'user_password_reset_sent',
            'user',
            (string) $id,
            null,
            'reset_email_sent',
            (int) $actor['id'],
            (string) $actor['email'],
            client_ip()
        );

        flash_set('admin_success', 'reset_sent');
        redirect('/?route=admin/users');
    }

    public function forcePassword(): void
    {
        $actor = $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/users');
        }

        $id = (int) ($_POST['user_id'] ?? 0);
        $userModel = new User($this->db);
        $user = $userModel->findById($id);
        if ($user === null) {
            flash_set('errors', ['auth.error.user_missing' => true]);
            redirect('/?route=admin/users');
        }

        $userModel->forcePasswordChange($id, true);
        (new AuditLog($this->db))->record(
            'user_force_password_change',
            'user',
            (string) $id,
            null,
            'must_change_password=1',
            (int) $actor['id'],
            (string) $actor['email'],
            client_ip()
        );

        flash_set('admin_success', 'force_password');
        redirect('/?route=admin/users');
    }

    /**
     * @param array<string, mixed> $post
     * @return list<string>
     */
    private function rolesFromPost(array $post): array
    {
        $raw = $post['roles'] ?? [];
        if (!is_array($raw)) {
            $raw = [];
        }
        $roles = [];
        foreach ($raw as $role) {
            $role = trim((string) $role);
            if (in_array($role, User::STAFF_ROLES, true)) {
                $roles[$role] = $role;
            }
        }

        return array_values($roles);
    }
}
