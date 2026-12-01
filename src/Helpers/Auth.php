<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Models\User;
use PDO;

/**
 * Session-based authentication for Prime staff (admin / agent).
 */
final class Auth
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_AGENT = 'agent';
    public const ROLE_DISTRIBUTOR = 'distributor';

    private const SESSION_USER = 'auth_user';
    private const SESSION_LAST = 'auth_last_activity';

    public function __construct(
        private readonly PDO $db,
        private readonly array $config = []
    ) {
    }

    public function user(): ?array
    {
        $this->ensureSession();
        $this->enforceTimeout();

        $user = $_SESSION[self::SESSION_USER] ?? null;
        if (!is_array($user) || empty($user['id'])) {
            return null;
        }

        return $user;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function id(): ?int
    {
        $user = $this->user();
        return $user ? (int) $user['id'] : null;
    }

    public function role(): ?string
    {
        $user = $this->user();
        return $user['role'] ?? null;
    }

    public function isAdmin(): bool
    {
        return $this->role() === self::ROLE_ADMIN;
    }

    /**
     * @param list<string> $roles
     */
    public function hasRole(array $roles): bool
    {
        $role = $this->role();
        return $role !== null && in_array($role, $roles, true);
    }

    /**
     * Require authenticated Prime staff. Redirects to login on failure.
     *
     * @param list<string> $roles
     */
    public function requireLogin(array $roles = [self::ROLE_ADMIN, self::ROLE_AGENT], ?string $returnTo = null): array
    {
        $user = $this->user();
        if ($user === null) {
            $target = $returnTo ?? (string) ($_SERVER['REQUEST_URI'] ?? '/?route=admin');
            flash_set('auth_return', $target);
            flash_set('errors', ['auth.error.required' => true]);
            redirect('/?route=auth/login');
        }

        if ($roles !== [] && !$this->hasRole($roles)) {
            http_response_code(403);
            flash_set('errors', ['auth.error.forbidden' => true]);
            redirect('/?route=admin');
        }

        return $user;
    }

    public function attempt(string $email, string $password, string $ip): array
    {
        $email = strtolower(trim($email));
        $userModel = new User($this->db);

        if ($this->isRateLimited($email, $ip)) {
            $userModel->recordLoginAttempt($email, $ip, false);
            return ['ok' => false, 'error' => 'auth.error.rate_limited'];
        }

        $user = $userModel->findByEmail($email);
        $valid = $user !== null
            && !empty($user['is_active'])
            && password_verify($password, (string) $user['password_hash']);

        $userModel->recordLoginAttempt($email, $ip, $valid);

        if (!$valid) {
            return ['ok' => false, 'error' => 'auth.error.invalid'];
        }

        $this->login($user);
        $userModel->touchLastLogin((int) $user['id']);

        return ['ok' => true, 'user' => $this->user()];
    }

    public function login(array $user): void
    {
        $this->ensureSession();
        if (!headers_sent()) {
            session_regenerate_id(true);
        }

        $_SESSION[self::SESSION_USER] = [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => (string) $user['role'],
        ];
        $_SESSION[self::SESSION_LAST] = time();
    }

    public function logout(): void
    {
        $this->ensureSession();
        unset($_SESSION[self::SESSION_USER], $_SESSION[self::SESSION_LAST]);
        if (!headers_sent()) {
            session_regenerate_id(true);
        }
    }

    public function isRateLimited(string $email, string $ip): bool
    {
        $max = (int) ($this->config['security']['login_max_attempts'] ?? 5);
        $window = (int) ($this->config['security']['login_window_seconds'] ?? 900);
        $userModel = new User($this->db);

        $byEmail = $userModel->countRecentFailedAttempts($email, $window);
        $byIp = $userModel->countRecentFailedAttemptsByIp($ip, $window);

        return $byEmail >= $max || $byIp >= ($max * 3);
    }

    private function enforceTimeout(): void
    {
        if (empty($_SESSION[self::SESSION_USER])) {
            return;
        }

        $lifetime = (int) ($this->config['security']['session_lifetime'] ?? 7200);
        $last = (int) ($_SESSION[self::SESSION_LAST] ?? 0);
        if ($last > 0 && (time() - $last) > $lifetime) {
            $this->logout();
            flash_set('errors', ['auth.error.session_expired' => true]);
            return;
        }

        $_SESSION[self::SESSION_LAST] = time();
    }

    private function ensureSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
    }
}
