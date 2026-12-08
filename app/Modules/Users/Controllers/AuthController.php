<?php

declare(strict_types=1);

namespace App\Modules\Users\Controllers;

use App\Core\AuditLog;
use App\Core\RateLimiter;
use App\Helpers\Auth;
use App\Helpers\Mailer;
use App\Models\AccessToken;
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
            if ($this->auth->mustChangePassword()) {
                redirect('/?route=auth/password/change');
            }
            redirect('/?route=admin');
        }

        $errors = flash_get('errors', []);
        $old = flash_get('old', []);
        $flash = flash_get('auth_success');
        $pageTitle = 'Login | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'auth/login';
        $config = $this->config;
        $authUser = null;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/login.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function login(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=auth/login');
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        $ip = client_ip();

        $result = $this->auth->attempt($email, $password, $ip);
        if (empty($result['ok'])) {
            flash_set('errors', ['auth.error.invalid' => true]);
            flash_set('old', ['email' => $email]);
            redirect('/?route=auth/login');
        }

        $user = $result['user'] ?? $this->auth->user();
        if (is_array($user) && !empty($user['must_change_password'])) {
            redirect('/?route=auth/password/change');
        }

        $default = '/?route=admin';
        $return = flash_get('auth_return', $default);
        if (!is_string($return) || !str_starts_with($return, '/')) {
            $return = $default;
        }
        if (is_array($user) && ($user['role'] ?? '') === Auth::ROLE_DISTRIBUTOR) {
            if (str_contains($return, 'rma/') || str_contains($return, 'admin/users') || str_contains($return, 'admin/organizations')) {
                $return = '/?route=admin';
            }
        }
        redirect($return);
    }

    public function logout(): void
    {
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            if (!csrf_verify($_POST['_csrf'] ?? null)) {
                flash_set('errors', ['client.error.csrf' => true]);
                redirect('/?route=auth/login');
            }
        }

        $this->auth->logout();
        // Ensure flash session exists after destroy
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        flash_set('admin_success', 'logout');
        redirect('/?route=auth/login');
    }

    public function forgotForm(): void
    {
        if ($this->auth->check()) {
            redirect('/?route=admin');
        }
        $errors = flash_get('errors', []);
        $flash = flash_get('auth_success');
        $old = flash_get('old', []);
        $pageTitle = 'Recuperar senha | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'auth/forgot';
        $config = $this->config;
        $authUser = null;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/forgot.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function forgot(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=auth/forgot');
        }

        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $ip = client_ip();
        $limiter = new RateLimiter($this->db);
        $hit = $limiter->hit('password_reset:' . $ip, 5, 3600);
        if ($hit['limited']) {
            // Same generic success message to avoid enumeration
            flash_set('auth_success', 'reset_sent');
            redirect('/?route=auth/forgot');
        }

        flash_set('old', ['email' => $email]);

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $user = (new User($this->db))->findByEmail($email);
            if ($user !== null && !empty($user['is_active'])) {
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
            }
        }

        // Always generic — do not reveal whether the e-mail exists.
        flash_set('auth_success', 'reset_sent');
        redirect('/?route=auth/forgot');
    }

    public function resetForm(): void
    {
        if ($this->auth->check()) {
            redirect('/?route=admin');
        }

        $token = trim((string) ($_GET['token'] ?? ''));
        $errors = flash_get('errors', []);
        $valid = false;
        if ($token !== '') {
            $row = (new AccessToken($this->db))->findValid(
                $token,
                AccessToken::PURPOSE_PASSWORD_RESET,
                true
            );
            $valid = $row !== null;
        }
        if (!$valid) {
            $errors['auth.error.reset_invalid'] = true;
        }

        $pageTitle = 'Redefinir senha | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'auth/reset';
        $config = $this->config;
        $authUser = null;

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/reset.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function reset(): void
    {
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=auth/forgot');
        }

        $token = trim((string) ($_POST['token'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        $tokenModel = new AccessToken($this->db);
        $row = $token !== ''
            ? $tokenModel->findValid($token, AccessToken::PURPOSE_PASSWORD_RESET, true)
            : null;

        if ($row === null || empty($row['email'])) {
            flash_set('errors', ['auth.error.reset_invalid' => true]);
            redirect('/?route=auth/forgot');
        }

        if (strlen($password) < 8 || $password !== $confirm) {
            flash_set('errors', ['auth.error.password_mismatch' => true]);
            redirect('/?route=auth/reset&token=' . urlencode($token));
        }

        $userModel = new User($this->db);
        $user = $userModel->findByEmail((string) $row['email']);
        if ($user === null || empty($user['is_active'])) {
            flash_set('errors', ['auth.error.reset_invalid' => true]);
            redirect('/?route=auth/forgot');
        }

        $userModel->changePassword((int) $user['id'], $password);
        $tokenModel->markUsed((int) $row['id']);
        $tokenModel->revokeActiveForEmailPurpose((string) $row['email'], AccessToken::PURPOSE_PASSWORD_RESET);

        (new AuditLog($this->db))->record(
            'password_reset',
            'user',
            (string) $user['id'],
            null,
            'password_changed',
            (int) $user['id'],
            (string) $user['email'],
            client_ip()
        );

        flash_set('auth_success', 'password_reset');
        redirect('/?route=auth/login');
    }

    public function changePasswordForm(): void
    {
        $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_FINANCE, Auth::ROLE_DISTRIBUTOR]);
        $errors = flash_get('errors', []);
        $flash = flash_get('auth_success');
        $pageTitle = 'Trocar senha | ' . ($this->config['app']['name'] ?? 'Prime Life Science');
        $currentPath = 'auth/password/change';
        $config = $this->config;
        $authUser = $this->auth->user();
        $mustChange = $this->auth->mustChangePassword();

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/change_password.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function changePassword(): void
    {
        $actor = $this->auth->requireLogin([Auth::ROLE_ADMIN, Auth::ROLE_AGENT, Auth::ROLE_FINANCE, Auth::ROLE_DISTRIBUTOR]);
        if (!csrf_verify($_POST['_csrf'] ?? null)) {
            flash_set('errors', ['client.error.csrf' => true]);
            redirect('/?route=auth/password/change');
        }

        $current = (string) ($_POST['current_password'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        $userModel = new User($this->db);
        $user = $userModel->findById((int) $actor['id']);
        if ($user === null || !password_verify($current, (string) $user['password_hash'])) {
            flash_set('errors', ['auth.error.current_password' => true]);
            redirect('/?route=auth/password/change');
        }

        if (strlen($password) < 8 || $password !== $confirm) {
            flash_set('errors', ['auth.error.password_mismatch' => true]);
            redirect('/?route=auth/password/change');
        }

        if (hash_equals($password, User::DEFAULT_SEED_PASSWORD)) {
            flash_set('errors', ['auth.error.password_default' => true]);
            redirect('/?route=auth/password/change');
        }

        $userModel->changePassword((int) $user['id'], $password);
        $fresh = $userModel->findById((int) $user['id']) ?? $user;
        $this->auth->refreshSessionUser($fresh);

        (new AuditLog($this->db))->record(
            'password_change',
            'user',
            (string) $user['id'],
            null,
            'password_changed',
            (int) $user['id'],
            (string) $user['email'],
            client_ip()
        );

        flash_set('auth_success', 'password_changed');
        redirect('/?route=admin');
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

        require dirname(__DIR__, 4) . '/views/layout/header.php';
        require dirname(__DIR__) . '/Views/users.php';
        require dirname(__DIR__, 4) . '/views/layout/footer.php';
    }

    public function storeUser(): void
    {
        $actor = $this->auth->requireLogin([Auth::ROLE_ADMIN]);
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

        $id = $userModel->create($name, $email, $password, $role, $active);
        (new AuditLog($this->db))->record(
            'user_created',
            'user',
            (string) $id,
            null,
            'role=' . $role . '; active=' . ($active ? '1' : '0'),
            (int) $actor['id'],
            (string) $actor['email'],
            client_ip()
        );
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

        $before = 'role=' . $existing['role'] . '; active=' . ((int) $existing['is_active']);
        $userModel->update($id, $name, $email, $role, $active, $password !== '' ? $password : null);
        $after = 'role=' . $role . '; active=' . ($active ? '1' : '0') . ($password !== '' ? '; password_rotated=1' : '');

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
}
