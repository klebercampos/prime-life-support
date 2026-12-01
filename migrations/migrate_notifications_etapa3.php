<?php

declare(strict_types=1);

/**
 * Notificações ETAPA 3 — atribuição por usuário interno + timestamp.
 * Usage: php migrations/migrate_notifications_etapa3.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

$pdo = db();

if (!function_exists('columnExists')) {
    function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
        );
        $stmt->execute([$table, $column]);
        return (int) $stmt->fetchColumn() > 0;
    }
}

echo "Applying notifications ETAPA 3 migration...\n";

if (!columnExists($pdo, 'tickets', 'assigned_to_user_id')) {
    $pdo->exec(
        "ALTER TABLE tickets
         ADD COLUMN assigned_to_user_id INT NULL AFTER assigned_to,
         ADD INDEX idx_tickets_assigned_user (assigned_to_user_id),
         ADD CONSTRAINT fk_tickets_assigned_user
            FOREIGN KEY (assigned_to_user_id) REFERENCES users(id) ON DELETE SET NULL"
    );
    echo "- tickets.assigned_to_user_id added\n";
} else {
    echo "- tickets.assigned_to_user_id already exists\n";
}

if (!columnExists($pdo, 'tickets', 'assigned_at')) {
    $pdo->exec('ALTER TABLE tickets ADD COLUMN assigned_at DATETIME NULL AFTER assigned_to_user_id');
    echo "- tickets.assigned_at added\n";
} else {
    echo "- tickets.assigned_at already exists\n";
}

// Best-effort backfill: match assigned_to name to active staff users
$updated = $pdo->exec(
    "UPDATE tickets t
     INNER JOIN users u ON u.name = t.assigned_to AND u.role IN ('admin','agent') AND u.is_active = 1
     SET t.assigned_to_user_id = u.id,
         t.assigned_at = COALESCE(t.assigned_at, t.updated_at)
     WHERE t.assigned_to IS NOT NULL
       AND t.assigned_to <> ''
       AND t.assigned_to_user_id IS NULL"
);
echo "- backfill assigned_to_user_id rows: " . (int) $updated . "\n";

echo "Notifications ETAPA 3 migration done.\n";
