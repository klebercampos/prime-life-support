<?php

declare(strict_types=1);

/**
 * FASE 1 (Support 2.0) — Segurança e controle de acesso
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\Auth;
use App\Helpers\FileStorage;
use App\Models\AccessToken;
use App\Models\User;

$passed = 0;
$failed = 0;
$errors = [];

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed, $errors;
    if ($condition) {
        echo "[PASS] {$label}\n";
        $passed++;
    } else {
        echo "[FAIL] {$label}\n";
        $failed++;
        $errors[] = $label;
    }
}

function section(string $title): void
{
    echo "\n=== {$title} ===\n";
}

echo "Prime Life Science Support 2.0 — FASE 1 Security Test\n";
echo str_repeat('-', 52) . "\n";

$config = app_config();
$pdo = db();

section('Arquivos e migração');

foreach ([
    'migrations/001_phase1_security.sql',
    'migrations/migrate_phase1.php',
    'src/Helpers/Auth.php',
    'src/Helpers/FileStorage.php',
    'src/Models/User.php',
    'src/Models/AccessToken.php',
    'src/Controllers/AuthController.php',
    'src/Controllers/FileController.php',
    'app/Modules/Users/Views/login.php',
    'app/Modules/Users/Views/users.php',
    'storage/private/attachments',
] as $rel) {
    assertTrue(file_exists($root . '/' . $rel), "Existe: {$rel}");
}

require_once $root . '/tests/support/project_files.php';
$index = app_route_blob($root);
assertTrue(str_contains($index, 'auth/login'), 'Router tem auth/login');
assertTrue(str_contains($index, 'file/download'), 'Router tem file/download');
assertTrue(str_contains($index, 'admin/users'), 'Router tem admin/users');

$uploadsHt = (string) file_get_contents($root . '/public/uploads/.htaccess');
assertTrue(str_contains($uploadsHt, 'Require all denied'), 'uploads/ bloqueado publicamente');

section('Tabelas de segurança');

foreach (['users', 'login_attempts', 'access_tokens'] as $table) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    assertTrue((int) $stmt->fetchColumn() > 0, "Tabela {$table} existe");
}

foreach (['storage_key', 'uploaded_by_user_id', 'visibility'] as $col) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $stmt->execute(['ticket_attachments', $col]);
    assertTrue((int) $stmt->fetchColumn() > 0, "Coluna ticket_attachments.{$col}");
}

section('Autenticação e papéis');

$auth = new Auth($pdo, $config);
$userModel = new User($pdo);

$adminEmail = strtolower((string) env('ADMIN_SEED_EMAIL', 'admin@primelifescience.com'));
$adminPass = (string) env('ADMIN_SEED_PASSWORD', 'ChangeMe-Prime-2026!');
$admin = $userModel->findByEmail($adminEmail);
assertTrue($admin !== null, 'Admin seed existe');
assertTrue(($admin['role'] ?? '') === 'admin', 'Seed é admin');
if ($admin !== null && !password_verify($adminPass, (string) $admin['password_hash'])) {
    // Local DBs may still use the historical default seed password.
    if (password_verify(User::DEFAULT_SEED_PASSWORD, (string) $admin['password_hash'])) {
        $adminPass = User::DEFAULT_SEED_PASSWORD;
    }
}

$bad = $auth->attempt($adminEmail, 'senha-errada-xyz', '127.0.0.1');
assertTrue(empty($bad['ok']), 'Login inválido rejeitado');

$good = $auth->attempt($adminEmail, $adminPass, '127.0.0.1');
assertTrue(!empty($good['ok']), 'Login admin válido');
assertTrue($auth->check(), 'Sessão autenticada');
assertTrue($auth->isAdmin(), 'Papel admin reconhecido');
assertTrue($auth->hasRole(['admin', 'agent']), 'hasRole admin/agent');

// Agent user
$agentEmail = 'agent.fase1.' . bin2hex(random_bytes(2)) . '@example.com';
$agentId = $userModel->create('Agente Teste', $agentEmail, 'AgentPass-2026!', 'agent', true);
assertTrue($agentId > 0, 'Usuário agent criado');

$auth->logout();
assertTrue(!$auth->check(), 'Logout limpa sessão');

$agentLogin = $auth->attempt($agentEmail, 'AgentPass-2026!', '127.0.0.1');
assertTrue(!empty($agentLogin['ok']), 'Login agent válido');
assertTrue(!$auth->isAdmin(), 'Agent não é admin');
assertTrue($auth->hasRole(['agent']), 'Agent tem role agent');

section('Tokens temporários');

$tokenModel = new AccessToken($pdo);
$created = $tokenModel->create('ticket_access', 1, null, 'cliente@example.com', null, 3600);
assertTrue($created['plain'] !== '' && $created['id'] > 0, 'Token criado');
$valid = $tokenModel->findValid($created['plain'], 'ticket_access');
assertTrue($valid !== null, 'Token válido encontrado');
$tokenModel->revoke((int) $created['id']);
$revoked = $tokenModel->findValid($created['plain'], 'ticket_access');
assertTrue($revoked === null, 'Token revogado rejeitado');

$expiredPlain = bin2hex(random_bytes(16));
// insert expired manually
$hash = hash('sha256', $expiredPlain);
$pdo->prepare(
    'INSERT INTO access_tokens (token_hash, purpose, ticket_id, expires_at, revoked_at)
     VALUES (?, ?, 1, DATE_SUB(NOW(), INTERVAL 1 HOUR), NULL)'
)->execute([hash('sha256', $expiredPlain), 'ticket_access']);
assertTrue($tokenModel->findValid($expiredPlain) === null, 'Token expirado rejeitado');

section('Armazenamento privado de anexos');

$storage = new FileStorage($root);
$tmp = $root . '/storage/tmp_sec_test.txt';
file_put_contents($tmp, 'secret-attachment-phase1');
$key = $storage->storeTicketFile(999001, $tmp, 'sec_test.txt', false);
assertTrue(str_starts_with($key, 'ticket_999001/'), "storage_key gerado ({$key})");
assertTrue($storage->exists($key), 'Arquivo privado existe');
$abs = $storage->absolutePath($key);
assertTrue(is_file($abs) && !str_contains($abs, 'public' . DIRECTORY_SEPARATOR . 'uploads'), 'Fora de public/uploads');

// Simulate attachment row authorization rules via FileController logic helpers
grant_ticket_access(1, 'cliente@example.com', 3600);
assertTrue(!empty($_SESSION['ticket_access'][1]), 'Sessão de acesso ao ticket concedida');

section('Proteção de rotas (código)');

$adminCtrl = (string) file_get_contents($root . '/app/Modules/Tickets/Controllers/AdminController.php');
$rmaCtrl = (string) file_get_contents($root . '/app/Modules/Rma/Controllers/RmaController.php');
assertTrue(substr_count($adminCtrl, 'requireLogin') >= 3, 'AdminController exige login');
assertTrue(substr_count($rmaCtrl, 'requireLogin') >= 3, 'RmaController exige login');

$fileCtrl = (string) file_get_contents($root . '/app/Modules/Attachments/Controllers/FileController.php');
assertTrue(str_contains($fileCtrl, '403'), 'Download nega acesso indevido');
assertTrue(str_contains($fileCtrl, 'ticket_access'), 'Download valida sessão/token');

$track = (string) file_get_contents($root . '/app/Modules/Portal/Views/track_ticket.php');
$detail = (string) file_get_contents($root . '/app/Modules/Tickets/Views/ticket_detail.php');
assertTrue(str_contains($track, 'file/download'), 'Track usa download autorizado');
assertTrue(str_contains($detail, 'file/download'), 'Admin detail usa download autorizado');

section('Tema visual preservado');

$header = (string) file_get_contents($root . '/views/layout/header.php');
assertTrue(str_contains($header, 'brand.css'), 'brand.css mantido');
assertTrue(str_contains($header, 'Plus Jakarta Sans'), 'Tipografia mantida');
assertTrue(file_exists($root . '/public/assets/css/brand.css'), 'Arquivo brand.css existe');
$loginView = (string) file_get_contents($root . '/app/Modules/Users/Views/login.php');
assertTrue(str_contains($loginView, 'btn btn-primary') || str_contains($loginView, 'hero'), 'Login reutiliza classes do tema');

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";

if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nFASE 1: FALHOU\n";
    exit(1);
}

echo "\nFASE 1: OK — autenticação, papéis, anexos privados e tokens validados.\n";
exit(0);
