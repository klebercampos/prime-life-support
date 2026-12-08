<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\AuditLog;
use App\Core\RateLimiter;
use App\Models\User;
use App\Modules\Users\Repositories\UserRole;
use PDO;

/**
 * Session-based authentication for Prime staff (admin / agent).
 */
final class Auth
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_AGENT = 'agent';
    public const ROLE_DISTRIBUTOR = 'distributor';
    public const ROLE_FINANCE = 'finance';

    private const SESSION_USER = 'auth_user';
    private const SESSION_LAST = 'auth_last_activity';
    private const RATE_EMAIL_PREFIX = 'login:email:';
    private const RATE_IP_PREFIX = 'login:ip:';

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

        // Keep combinable roles current without requiring re-login after admin changes.
        $freshRoles = (new UserRole($this->db))->listForUser((int) $user['id']);
        if ($freshRoles !== []) {
            $user['roles'] = $freshRoles;
            if (!in_array((string) ($user['role'] ?? ''), $freshRoles, true)) {
                $user['role'] = $freshRoles[0];
            }
            $_SESSION[self::SESSION_USER] = $user;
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

    public function mustChangePassword(): bool
    {
        $user = $this->user();
        return is_array($user) && !empty($user['must_change_password']);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole([self::ROLE_ADMIN]);
    }

    /**
     * @return list<string>
     */
    public function roles(): array
    {
        $user = $this->user();
        if ($user === null) {
            return [];
        }
        $roles = $user['roles'] ?? null;
        if (is_array($roles) && $roles !== []) {
            $out = [];
            foreach ($roles as $role) {
                if (is_string($role) && $role !== '') {
                    $out[] = $role;
                }
            }

            return $out;
        }
        $role = $this->role();

        return $role !== null && $role !== '' ? [$role] : [];
    }

    /**
     * @param list<string> $roles
     */
    public function hasRole(array $roles): bool
    {
        if ($roles === []) {
            return true;
        }
        $mine = $this->roles();
        if ($mine === []) {
            return false;
        }
        // Admin inherits finance for permission checks.
        if (in_array(self::ROLE_ADMIN, $mine, true) && in_array(self::ROLE_FINANCE, $roles, true)) {
            return true;
        }
        foreach ($roles as $needed) {
            if (in_array($needed, $mine, true)) {
                return true;
            }
        }

        return false;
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

        if (!empty($user['must_change_password'])) {
            $route = trim((string) ($_GET['route'] ?? ''), '/');
            $allowed = ['auth/password/change', 'auth/logout'];
            if (!in_array($route, $allowed, true)) {
                flash_set('errors', ['auth.error.must_change_password' => true]);
                redirect('/?route=auth/password/change');
            }
        }

        return $user;
    }

    public function attempt(string $email, string $password, string $ip): array
    {
        $email = strtolower(trim($email));
        $userModel = new User($this->db);
        $limiter = new RateLimiter($this->db);
        $audit = new AuditLog($this->db);

        $max = (int) ($this->config['security']['login_max_attempts'] ?? 5);
        $window = (int) ($this->config['security']['login_window_seconds'] ?? 900);
        $emailKey = self::RATE_EMAIL_PREFIX . $email;
        $ipKey = self::RATE_IP_PREFIX . $ip;

        if ($this->isRateLimited($email, $ip)) {
            $userModel->recordLoginAttempt($email, $ip, false);
            $audit->record(
                'login_failed',
                'user',
                null,
                null,
                'rate_limited',
                null,
                $email,
                $ip
            );
            // Generic message — do not reveal rate limiting to the client.
            return ['ok' => false, 'error' => 'auth.error.invalid'];
        }

        $user = $userModel->findByEmail($email);
        $valid = $user !== null
            && !empty($user['is_active'])
            && password_verify($password, (string) $user['password_hash']);

        $userModel->recordLoginAttempt($email, $ip, $valid);

        if (!$valid) {
            $hitEmail = $limiter->hit($emailKey, $max, $window);
            $hitIp = $limiter->hit($ipKey, $max * 3, $window);
            $delay = RateLimiter::progressiveDelaySeconds(
                max($hitEmail['hits'], (int) floor($hitIp['hits'] / 3))
            );
            // Progressive delay only on the web SAPI so CLI tests stay fast.
            // Cap to 3s to keep the response usable.
            if (PHP_SAPI !== 'cli' && $delay > 0) {
                usleep(min(3, $delay) * 1_000_000);
            }
            $audit->record(
                'login_failed',
                'user',
                $user !== null ? (string) $user['id'] : null,
                null,
                'invalid_credentials',
                null,
                $email,
                $ip
            );
            return ['ok' => false, 'error' => 'auth.error.invalid'];
        }

        if (password_needs_rehash((string) $user['password_hash'], User::passwordAlgo())) {
            $userModel->rehashPassword((int) $user['id'], $password);
            $user = $userModel->findById((int) $user['id']) ?? $user;
        }

        $limiter->clear($emailKey);
        $limiter->clear($ipKey);

        $this->login($user);
        $userModel->touchLastLogin((int) $user['id']);
        $audit->record(
            'login',
            'user',
            (string) $user['id'],
            null,
            'success',
            (int) $user['id'],
            (string) $user['email'],
            $ip
        );

        return ['ok' => true, 'user' => $this->user()];
    }

    public function login(array $user): void
    {
        $this->ensureSession();
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }

        $_SESSION[self::SESSION_USER] = $this->sessionPayload($user);
        $_SESSION[self::SESSION_LAST] = time();
    }

    public function refreshSessionUser(array $user): void
    {
        $this->ensureSession();
        if (empty($_SESSION[self::SESSION_USER]['id'])) {
            return;
        }
        $_SESSION[self::SESSION_USER] = $this->sessionPayload($user);
        $_SESSION[self::SESSION_LAST] = time();
    }

    /**
     * @param array<string, mixed> $user
     * @return array{id: int, name: string, email: string, role: string, roles: list<string>, must_change_password: bool}
     */
    private function sessionPayload(array $user): array
    {
        $roles = [];
        if (isset($user['roles']) && is_array($user['roles'])) {
            foreach ($user['roles'] as $role) {
                if (is_string($role) && $role !== '') {
                    $roles[] = $role;
                }
            }
        }
        if ($roles === []) {
            $roles = (new UserRole($this->db))->listForUser((int) $user['id']);
        }
        if ($roles === [] && !empty($user['role'])) {
            $roles = [(string) $user['role']];
        }
        $primary = (string) ($user['role'] ?? ($roles[0] ?? self::ROLE_AGENT));

        return [
            'id' => (int) $user['id'],
            'name' => (string) $user['name'],
            'email' => (string) $user['email'],
            'role' => $primary,
            'roles' => array_values(array_unique($roles)),
            'must_change_password' => !empty($user['must_change_password']),
        ];
    }

    public function logout(): void
    {
        $this->ensureSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?? '/',
                    'domain' => $params['domain'] ?? '',
                    'secure' => (bool) ($params['secure'] ?? false),
                    'httponly' => (bool) ($params['httponly'] ?? true),
                    'samesite' => $params['samesite'] ?? 'Lax',
                ]
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public function isRateLimited(string $email, string $ip): bool
    {
        $max = (int) ($this->config['security']['login_max_attempts'] ?? 5);
        $window = (int) ($this->config['security']['login_window_seconds'] ?? 900);
        $limiter = new RateLimiter($this->db);

        $byEmail = $limiter->tooManyAttempts(self::RATE_EMAIL_PREFIX . strtolower(trim($email)), $max, $window);
        $byIp = $limiter->tooManyAttempts(self::RATE_IP_PREFIX . $ip, $max * 3, $window);

        // Fallback to legacy login_attempts counters
        if (!$byEmail && !$byIp) {
            $userModel = new User($this->db);
            $byEmail = $userModel->countRecentFailedAttempts($email, $window) >= $max;
            $byIp = $userModel->countRecentFailedAttemptsByIp($ip, $window) >= ($max * 3);
        }

        return $byEmail || $byIp;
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
            // Restart a clean session for flash messages after destroy
            $this->ensureSession();
            flash_set('errors', ['auth.error.session_expired' => true]);
            return;
        }

        $_SESSION[self::SESSION_LAST] = time();
    }

    private function ensureSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (headers_sent()) {
            // CLI tests may echo before logout/re-login; avoid noisy warnings.
            return;
        }
        $secure = function_exists('session_cookie_secure')
            ? session_cookie_secure($this->config)
            : false;
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_name('pls_session');
        session_start();
    }
}
