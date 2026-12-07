<?php

declare(strict_types=1);

/**
 * Security hardening — CSRF, upload, session, rate limit, audit, attachments.
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Controllers\TicketController;
use App\Core\AuditLog;
use App\Core\RateLimiter;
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

echo "Prime Life Science Support — Security Hardening\n";
echo str_repeat('-', 56) . "\n";

$config = app_config();
$pdo = db();

section('Schema');

foreach (['rate_limits', 'audit_log'] as $table) {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $stmt->execute([$table]);
    assertTrue((int) $stmt->fetchColumn() > 0, "Tabela {$table} existe");
}

$stmt = $pdo->prepare(
    'SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
);
$stmt->execute(['users', 'must_change_password']);
assertTrue((int) $stmt->fetchColumn() > 0, 'Coluna users.must_change_password');

section('RateLimiter');

$limiter = new RateLimiter($pdo);
$key = 'test:rl:' . bin2hex(random_bytes(4));
$limiter->clear($key);
$r1 = $limiter->hit($key, 3, 60);
assertTrue($r1['hits'] === 1 && !$r1['limited'], 'Primeiro hit liberado');
$limiter->hit($key, 3, 60);
$r3 = $limiter->hit($key, 3, 60);
assertTrue($r3['hits'] === 3 && !$r3['limited'], 'Terceiro hit ainda no limite');
$r4 = $limiter->hit($key, 3, 60);
assertTrue($r4['limited'], 'Quarto hit bloqueado');
assertTrue(RateLimiter::progressiveDelaySeconds(1) === 1, 'Atraso progressivo 1');
assertTrue(RateLimiter::progressiveDelaySeconds(4) === 8, 'Atraso progressivo 4');
$limiter->clear($key);

section('CSRF');

$_SESSION['_csrf'] = bin2hex(random_bytes(16));
assertTrue(csrf_verify($_SESSION['_csrf']), 'CSRF válido aceito');
assertTrue(!csrf_verify('invalid-token'), 'CSRF inválido rejeitado');
assertTrue(!csrf_verify(null), 'CSRF ausente rejeitado');

section('Password hashing + must_change');

$userModel = new User($pdo);
$auth = new Auth($pdo, $config);
$emailDefault = 'mustchange.' . bin2hex(random_bytes(3)) . '@example.com';
$idDefault = $userModel->create('Must Change', $emailDefault, User::DEFAULT_SEED_PASSWORD, 'agent', true);
$rowDefault = $userModel->findById($idDefault);
assertTrue($rowDefault !== null && !empty($rowDefault['must_change_password']), 'Prime123 marca must_change');

$emailSafe = 'safe.' . bin2hex(random_bytes(3)) . '@example.com';
$idSafe = $userModel->create('Safe User', $emailSafe, 'SafePass-2026!!', 'agent', true);
$rowSafe = $userModel->findById($idSafe);
assertTrue($rowSafe !== null && empty($rowSafe['must_change_password']), 'Senha forte não marca must_change');

$hash = (string) $rowSafe['password_hash'];
assertTrue(
    str_starts_with($hash, '$argon2id$') || str_starts_with($hash, '$2y$'),
    'Hash Argon2id ou bcrypt'
);

section('Login genérico + audit');

$audit = new AuditLog($pdo);
$beforeAudit = (int) $pdo->query('SELECT COUNT(*) FROM audit_log')->fetchColumn();
$bad = $auth->attempt($emailSafe, 'wrong-password', '127.0.0.9');
assertTrue(empty($bad['ok']) && ($bad['error'] ?? '') === 'auth.error.invalid', 'Falha de login genérica');
$good = $auth->attempt($emailSafe, 'SafePass-2026!!', '127.0.0.9');
assertTrue(!empty($good['ok']), 'Login válido');
$afterAudit = (int) $pdo->query('SELECT COUNT(*) FROM audit_log')->fetchColumn();
assertTrue($afterAudit >= $beforeAudit + 2, 'audit_log registrou login e falha');
$auth->logout();
assertTrue(!$auth->check(), 'Logout invalida sessão');

section('Password reset token single-use');

$tokenModel = new AccessToken($pdo);
$created = $tokenModel->create(
    AccessToken::PURPOSE_PASSWORD_RESET,
    null,
    null,
    $emailSafe,
    null,
    1800,
    'prime'
);
$valid = $tokenModel->findValid($created['plain'], AccessToken::PURPOSE_PASSWORD_RESET, true);
assertTrue($valid !== null, 'Token reset válido');
$tokenModel->markUsed((int) $created['id']);
$used = $tokenModel->findValid($created['plain'], AccessToken::PURPOSE_PASSWORD_RESET, true);
assertTrue($used === null, 'Token reset usado rejeitado');

section('Upload validation');

$controller = new TicketController($pdo, $config);
$ref = new ReflectionClass($controller);
$method = $ref->getMethod('validateUploads');
$method->setAccessible(true);

$tmpPhp = tempnam(sys_get_temp_dir(), 'up');
file_put_contents($tmpPhp, '<?php echo 1;');
$phpUpload = [[
    'name' => 'shell.php',
    'type' => 'application/x-php',
    'tmp_name' => $tmpPhp,
    'error' => UPLOAD_ERR_OK,
    'size' => 12,
]];
$errPhp = $method->invoke($controller, $phpUpload);
assertTrue(isset($errPhp['client.error.upload_type']), 'Rejeita .php');

$tmpDouble = tempnam(sys_get_temp_dir(), 'up');
file_put_contents($tmpDouble, '%PDF-1.4');
$doubleUpload = [[
    'name' => 'invoice.php.pdf',
    'type' => 'application/pdf',
    'tmp_name' => $tmpDouble,
    'error' => UPLOAD_ERR_OK,
    'size' => 8,
]];
$errDouble = $method->invoke($controller, $doubleUpload);
assertTrue(isset($errDouble['client.error.upload_type']), 'Rejeita extensão dupla');

$tmpBig = tempnam(sys_get_temp_dir(), 'up');
file_put_contents($tmpBig, str_repeat('A', 100));
$bigUpload = [[
    'name' => 'big.pdf',
    'type' => 'application/pdf',
    'tmp_name' => $tmpBig,
    'error' => UPLOAD_ERR_OK,
    'size' => 6_000_000,
]];
$errBig = $method->invoke($controller, $bigUpload);
assertTrue(isset($errBig['client.error.upload_size']), 'Rejeita arquivo > 5MB');
@unlink($tmpPhp);
@unlink($tmpDouble);
@unlink($tmpBig);

section('Private storage + download auth');

$storage = new FileStorage($root);
$tmp = $root . '/storage/tmp_sec_hard.txt';
file_put_contents($tmp, 'private-sec');
// Force allowed extension for storage helper
$key = $storage->storeTicketFile(999002, $tmp, 'sec.pdf', false);
assertTrue(!str_contains($storage->absolutePath($key), 'public' . DIRECTORY_SEPARATOR . 'uploads'), 'Fora de public/uploads');
assertTrue($storage->exists($key), 'Arquivo privado existe');
@unlink($tmp);

$pdo->prepare(
    'INSERT INTO ticket_attachments (ticket_id, file_name, file_path, storage_key, file_type, visibility)
     VALUES (1, :name, :path, :key, :type, :vis)'
)->execute([
    'name' => 'sec.pdf',
    'path' => 'private/' . $key,
    'key' => $key,
    'type' => 'application/pdf',
    'vis' => 'ALL_PARTICIPANTS',
]);
$attId = (int) $pdo->lastInsertId();

assertTrue(!$auth->check(), 'Sem sessão de equipe');
assertTrue(ticket_access_viewer(1) === null, 'Sem acesso de participante ao ticket 1');

$fileCtrlSrc = (string) file_get_contents($root . '/app/Modules/Attachments/Controllers/FileController.php');
assertTrue(str_contains($fileCtrlSrc, 'http_response_code(403)'), 'Download responde 403 sem permissão');
assertTrue(str_contains($fileCtrlSrc, 'PURPOSE_FILE_DOWNLOAD'), 'Download não consome token de convite');

grant_ticket_access(1, 'cliente@example.com', 3600, 'end_customer');
assertTrue(ticket_access_viewer(1) === 'end_customer', 'Sessão de participante concedida');
$path = $storage->resolveReadablePath($key, 'private/' . $key);
assertTrue($path !== null && is_file($path), 'Anexo resolvido após migração/privada');
assertTrue($attId > 0, 'Anexo de teste gravado');

section('Public UI surface');

$header = (string) file_get_contents($root . '/views/layout/header.php');
$footer = (string) file_get_contents($root . '/views/layout/footer.php');
require_once $root . '/tests/support/project_files.php';
$index = (string) file_get_contents($root . '/public/index.php');
$routes = app_route_blob($root);
assertTrue(!str_contains($header, "data-i18n=\"nav.login\""), 'Login removido do menu público');
assertTrue(str_contains($footer, 'footer.team_access'), 'Acesso da equipe no rodapé');
assertTrue(!str_contains($index, 'Painel Prime Life'), 'Card do painel removido da home');
assertTrue(str_contains($routes, 'auth/forgot'), 'Rotas de recuperação registradas');
assertTrue(str_contains($routes, 'auth/password/change'), 'Rota de troca obrigatória registrada');

$bootstrap = (string) file_get_contents($root . '/src/bootstrap.php');
assertTrue(str_contains($bootstrap, 'session_cookie_secure'), 'Secure cookie configurável');
assertTrue(str_contains($bootstrap, 'SecurityHeaders'), 'Headers de segurança carregados');

section('Legacy attachment migration');

$legacyLeft = 0;
foreach (glob($root . '/public/uploads/ticket_*/*') ?: [] as $f) {
    if (is_file($f)) {
        $legacyLeft++;
    }
}
assertTrue($legacyLeft === 0, 'Anexos legados movidos de public/uploads');

$nullKeys = (int) $pdo->query(
    "SELECT COUNT(*) FROM ticket_attachments
     WHERE (storage_key IS NULL OR storage_key = '')
       AND file_path LIKE 'uploads/%'"
)->fetchColumn();
assertTrue($nullKeys === 0, 'Linhas de anexo legado atualizadas com storage_key');

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";

if ($failed > 0) {
    echo "\nFalhas:\n";
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nSECURITY HARDENING: FALHOU\n";
    exit(1);
}

echo "\nSECURITY HARDENING: OK\n";
exit(0);
