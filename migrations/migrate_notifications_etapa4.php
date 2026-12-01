<?php

declare(strict_types=1);

/**
 * Notificações ETAPA 4 — status Aguardando Informações + metadados de encerramento.
 * Usage: php migrations/migrate_notifications_etapa4.php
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

echo "Applying notifications ETAPA 4 migration...\n";

try {
    $pdo->exec(
        "ALTER TABLE tickets
         MODIFY COLUMN status ENUM(
            'Aberto',
            'Em Análise',
            'Aguardando Informações',
            'Aguardando Envio RMA',
            'Concluído',
            'Cancelado'
         ) NOT NULL DEFAULT 'Aberto'"
    );
    echo "- tickets.status ENUM expanded (Aguardando Informações)\n";
} catch (Throwable $e) {
    echo "- tickets.status ENUM note: " . $e->getMessage() . "\n";
}

if (!columnExists($pdo, 'tickets', 'closed_at')) {
    $pdo->exec('ALTER TABLE tickets ADD COLUMN closed_at DATETIME NULL AFTER assigned_at');
    echo "- tickets.closed_at added\n";
} else {
    echo "- tickets.closed_at already exists\n";
}

if (!columnExists($pdo, 'tickets', 'closed_by_user_id')) {
    $pdo->exec(
        "ALTER TABLE tickets
         ADD COLUMN closed_by_user_id INT NULL AFTER closed_at,
         ADD COLUMN closed_by_name VARCHAR(150) NULL AFTER closed_by_user_id,
         ADD INDEX idx_tickets_closed_by (closed_by_user_id),
         ADD CONSTRAINT fk_tickets_closed_by
            FOREIGN KEY (closed_by_user_id) REFERENCES users(id) ON DELETE SET NULL"
    );
    echo "- tickets.closed_by_* added\n";
} else {
    echo "- tickets.closed_by_* already exists\n";
}

echo "Notifications ETAPA 4 migration done.\n";
