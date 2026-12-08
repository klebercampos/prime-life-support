<?php

declare(strict_types=1);

/**
 * Process pending notification outbox (cron / systemd timer / manual CLI).
 *
 * Usage:
 *   php scripts/process_notifications.php
 *   php scripts/process_notifications.php 50
 *
 * Scheduling examples: docs/EMAIL.md
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\NotificationService;

$config = app_config();
$limit = isset($argv[1]) ? max(1, (int) $argv[1]) : null;

$service = new NotificationService(db(), $config);
$stats = $service->processPending($limit);

echo sprintf(
    "[notifications] claimed=%d sent=%d failed=%d deferred=%d\n",
    $stats['claimed'],
    $stats['sent'],
    $stats['failed'],
    $stats['deferred']
);
