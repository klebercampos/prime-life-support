<?php

declare(strict_types=1);

/**
 * Notificações ETAPA 5 — settings persistentes (homologação / flags).
 * Usage: php migrations/migrate_notifications_etapa5.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

$pdo = db();

function tableExistsEtapa5(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

echo "Applying notifications ETAPA 5 migration...\n";

if (!tableExistsEtapa5($pdo, 'app_settings')) {
    $pdo->exec(
        "CREATE TABLE app_settings (
            setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
            setting_value TEXT NOT NULL,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            updated_by_user_id INT NULL,
            INDEX idx_app_settings_updated (updated_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "- app_settings created\n";
} else {
    echo "- app_settings already exists\n";
}

$defaults = [
    'notifications.enabled' => '1',
    'notifications.homologation_mode' => '0',
    'notifications.homologation_recipients' => '',
];

$ins = $pdo->prepare(
    'INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES (:k, :v)'
);
foreach ($defaults as $k => $v) {
    $ins->execute(['k' => $k, 'v' => $v]);
}
echo "- default notification settings ensured\n";

echo "Notifications ETAPA 5 migration done.\n";
