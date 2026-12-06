<?php

declare(strict_types=1);

/**
 * GET /health — readiness check (version + database connectivity).
 * No secrets, no PII, no schema dumps.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$root = dirname(__DIR__);
$versionFile = $root . DIRECTORY_SEPARATOR . 'VERSION';
$version = 'unknown';
if (is_readable($versionFile)) {
    $raw = trim((string) file_get_contents($versionFile));
    if ($raw !== '') {
        $version = $raw;
    }
}

$dbStatus = 'fail';

try {
    require_once $root . '/config/database.php';
    $pdo = db();
    $pdo->query('SELECT 1');
    $dbStatus = 'ok';
} catch (Throwable $e) {
    $dbStatus = 'fail';
}

http_response_code($dbStatus === 'ok' ? 200 : 503);
echo json_encode(
    [
        'version' => $version,
        'db' => $dbStatus,
    ],
    JSON_UNESCAPED_SLASHES
);
exit;
