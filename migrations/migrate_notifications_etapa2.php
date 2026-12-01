<?php

declare(strict_types=1);

/**
 * Notificações ETAPA 2 — fila (outbox), tentativas e histórico de envio.
 * Usage: php migrations/migrate_notifications_etapa2.php
 *
 * Incremental / retrocompatível: apenas cria tabelas novas.
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

$pdo = db();

function tableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

echo "Applying notifications ETAPA 2 migration...\n";

if (!tableExists($pdo, 'notification_outbox')) {
    $pdo->exec(
        "CREATE TABLE notification_outbox (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            dedupe_key VARCHAR(191) NOT NULL,
            ticket_id INT NULL,
            event_type VARCHAR(64) NOT NULL,
            template_key VARCHAR(64) NOT NULL,
            recipient_email VARCHAR(255) NOT NULL,
            recipient_name VARCHAR(255) NULL,
            original_recipient_email VARCHAR(255) NULL,
            subject VARCHAR(500) NOT NULL,
            body_html MEDIUMTEXT NOT NULL,
            body_text MEDIUMTEXT NULL,
            visibility VARCHAR(40) NULL,
            status ENUM('pending','processing','sent','failed','cancelled') NOT NULL DEFAULT 'pending',
            attempts INT NOT NULL DEFAULT 0,
            max_attempts INT NOT NULL DEFAULT 5,
            last_error TEXT NULL,
            last_attempt_at DATETIME NULL,
            sent_at DATETIME NULL,
            scheduled_at DATETIME NULL,
            meta_json JSON NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_notification_dedupe (dedupe_key),
            INDEX idx_outbox_status_sched (status, scheduled_at, id),
            INDEX idx_outbox_ticket (ticket_id, created_at),
            INDEX idx_outbox_recipient (recipient_email),
            CONSTRAINT fk_outbox_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "- notification_outbox created\n";
} else {
    echo "- notification_outbox already exists\n";
}

if (!tableExists($pdo, 'notification_attempts')) {
    $pdo->exec(
        "CREATE TABLE notification_attempts (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            outbox_id BIGINT UNSIGNED NOT NULL,
            attempt_no INT NOT NULL,
            status ENUM('sent','failed') NOT NULL,
            transport_mode VARCHAR(32) NULL,
            error_message TEXT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_attempts_outbox (outbox_id, created_at),
            CONSTRAINT fk_attempts_outbox FOREIGN KEY (outbox_id) REFERENCES notification_outbox(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "- notification_attempts created\n";
} else {
    echo "- notification_attempts already exists\n";
}

echo "Notifications ETAPA 2 migration done.\n";
