<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Auth;
use App\Models\User;
use PDO;

final class AuthController
{
    public function __construct(
        private readonly PDO $db,
        private readonly array $config,
        private readonly Auth $auth
    ) {
    }

    public function loginForm(): void
    {
        if ($this->auth->check()) {
            redirect('/?route=admin');
        }

        $errors = flash_get('errors', []);
        $old = flash_get('old', []);
        $pageTitle = 'Login | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'auth/login';
        $config = $this->config;
        $authUser = null;

        require dirname(__DIR__, 2) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/views/auth/login.php';
        require dirname(__DIR__, 2) . '/views/layout/footer.php';
    }

    public function login(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=auth/login');
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        $result = $this->auth->attempt($email, $password, $ip);
        if (empty($result['ok'])) {
            flash_set('errors', [($result['error'] ?? 'auth.error.invalid') => true]);
            flash_set('old', ['email' => $email]);
            redirect('/?route=auth/login');
        }

        $user = $result['user'] ?? $this->auth->user();
        $default = '/?route=admin';
        if (is_array($user) && ($user['role'] ?? '') === Auth::ROLE_DISTRIBUTOR) {
            $default = '/?route=admin';
        }

        $return = flash_get('auth_return', $default);
        if (!is_string($return) || !str_starts_with($return, '/')) {
            $return = $default;
        }
        // Distributors cannot open RMA / user admin deep-links
        if (is_array($user) && ($user['role'] ?? '') === Auth::ROLE_DISTRIBUTOR) {
            if (str_contains($return, 'rma/') || str_contains($return, 'admin/users') || str_contains($return, 'admin/organizations')) {
                $return = '/?route=admin';
            }
        }
        redirect($return);
    }

    public function logout(): void
    {
        $this->auth->logout();
        flash_set('admin_success', 'logout');
        redirect('/?route=auth/login');
    }

    public function users(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        $userModel = new User($this->db);
        $users = $userModel->all();
        $errors = flash_get('errors', []);
        $flash = flash_get('admin_success');
        $pageTitle = 'Usuários | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'admin/users';
        $config = $this->config;
        $authUser = $this->auth->user();

        require dirname(__DIR__, 2) . '/views/layout/header.php';
        require dirname(__DIR__, 2) . '/views/admin/users.php';
        require dirname(__DIR__, 2) . '/views/layout/footer.php';
    }

    public function storeUser(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/users');
        }

        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $role = trim((string) ($_POST['role'] ?? 'agent'));
        $password = (string) ($_POST['password'] ?? '');
        $active = !empty($_POST['is_active']);

        $errors = [];
        if ($name === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['auth.error.user_invalid'] = true;
        }
        if (strlen($password) < 8) {
            $errors['auth.error.password_short'] = true;
        }
        if (!in_array($role, User::ROLES, true)) {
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

        $userModel->create($name, $email, $password, $role, $active);
        flash_set('admin_success', 'user_created');
        redirect('/?route=admin/users');
    }

    public function updateUser(): void
    {
        $actor = $this->auth->requireLogin([Auth::ROLE_ADMIN]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=admin/users');
        }

        $id = (int) ($_POST['user_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $role = trim((string) ($_POST['role'] ?? 'agent'));
        $password = (string) ($_POST['password'] ?? '');
        $active = !empty($_POST['is_active']);

        $userModel = new User($this->db);
        $existing = $userModel->findById($id);
        if ($existing === null) {
            flash_set('errors', ['auth.error.user_missing' => true]);
            redirect('/?route=admin/users');
        }

        // Prevent locking out the last active admin
        if (($existing['role'] === 'admin' && !empty($existing['is_active']))
            && ($role !== 'admin' || !$active)
            && $userModel->countAdmins() <= 1
        ) {
            flash_set('errors', ['auth.error.last_admin' => true]);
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

        $userModel->update($id, $name, $email, $role, $active, $password !== '' ? $password : null);
        flash_set('admin_success', 'user_updated');
        redirect('/?route=admin/users');
    }
}
