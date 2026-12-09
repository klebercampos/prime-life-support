<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap: isolated MySQL database + application autoload.
 */

$root = dirname(__DIR__);

putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';

putenv('DB_DATABASE=prime_support_test');
$_ENV['DB_DATABASE'] = 'prime_support_test';
$_SERVER['DB_DATABASE'] = 'prime_support_test';

putenv('MAIL_DRIVER=log');
$_ENV['MAIL_DRIVER'] = 'log';
$_SERVER['MAIL_DRIVER'] = 'log';

putenv('NOTIFICATIONS_PROCESS_AFTER_ENQUEUE=false');
$_ENV['NOTIFICATIONS_PROCESS_AFTER_ENQUEUE'] = 'false';
$_SERVER['NOTIFICATIONS_PROCESS_AFTER_ENQUEUE'] = 'false';

require_once $root . '/vendor/autoload.php';
require_once $root . '/app/Core/autoload.php';
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use Tests\Support\TestDatabase;

// Session before any Migrator stdout so csrf_token()/csrf_verify() work in CLI.
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_save_path(sys_get_temp_dir());
    session_start();
}

ob_start();
TestDatabase::boot($root);
ob_end_clean();
