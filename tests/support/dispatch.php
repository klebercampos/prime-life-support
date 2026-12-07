<?php

declare(strict_types=1);

/**
 * One HTTP request through public/index.php.
 * Args: path to a JSON spec. Writes a JSON result to spec.out.
 */

if (!function_exists('redirect')) {
    /**
     * Same contract as src/bootstrap.php. Defined here so the CLI harness
     * can read the target: PHP drops the Location header from headers_list().
     */
    function redirect(string $url): never
    {
        $GLOBALS['SMOKE_LOCATION'] = $url;
        header('Location: ' . $url);
        exit;
    }
}

$specPath = $argv[1] ?? '';
$spec = json_decode((string) file_get_contents($specPath), true);
if (!is_array($spec)) {
    fwrite(STDERR, "spec invalida\n");
    exit(2);
}

$out = (string) ($spec['out'] ?? '');
ini_set('session.save_path', (string) $spec['session_path']);
session_name('pls_session');
session_id((string) $spec['session_id']);

if (!empty($spec['session']) && is_array($spec['session'])) {
    session_start();
    foreach ($spec['session'] as $key => $value) {
        $_SESSION[$key] = $value;
    }
    session_write_close();
}

$_GET = is_array($spec['get'] ?? null) ? $spec['get'] : [];
$_POST = is_array($spec['post'] ?? null) ? $spec['post'] : [];
$_COOKIE = is_array($spec['cookie'] ?? null) ? $spec['cookie'] : [];
$_SERVER['REQUEST_METHOD'] = (string) ($spec['method'] ?? 'GET');
$_SERVER['REQUEST_URI'] = (string) ($spec['uri'] ?? ('/?route=' . (string) ($_GET['route'] ?? '')));
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTPS'] = 'off';
$_SERVER['SERVER_PORT'] = '80';
$_SERVER['HTTP_HOST'] = 'localhost';

ob_start();
register_shutdown_function(static function () use ($out): void {
    $body = '';
    while (ob_get_level() > 0) {
        $chunk = ob_get_clean();
        $body = ($chunk === false ? '' : $chunk) . $body;
    }
    $code = http_response_code();
    file_put_contents($out, json_encode([
        'code' => $code === false ? 200 : (int) $code,
        'headers' => headers_list(),
        'location' => (string) ($GLOBALS['SMOKE_LOCATION'] ?? ''),
        'body' => $body,
    ], JSON_UNESCAPED_UNICODE));
});

require dirname(__DIR__, 2) . '/public/index.php';
