<?php

declare(strict_types=1);

/**
 * Apply FASE 1 security migration on local/homolog DB and seed admin if missing.
 *
 * Usage:
 *   php migrations/migrate_phase1.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Helpers\FileStorage;
use App\Models\User;

$config = app_config();
$pdo = db();

function columnExists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $stmt->execute([$table, $column]);
    return (int) $stmt->fetchColumn() > 0;
}

function tableExists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
    );
    $stmt->execute([$table]);
    return (int) $stmt->fetchColumn() > 0;
}

echo "Applying FASE 1 migration...\n";

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(150) NOT NULL,
        email VARCHAR(255) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        role ENUM('admin', 'agent') NOT NULL DEFAULT 'agent',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        last_login_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_users_email (email)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
echo "- users OK\n";

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS login_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(255) NOT NULL,
        ip_address VARCHAR(45) NOT NULL,
        attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        success TINYINT(1) NOT NULL DEFAULT 0,
        INDEX idx_login_attempts_email_time (email, attempted_at),
        INDEX idx_login_attempts_ip_time (ip_address, attempted_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
echo "- login_attempts OK\n";

if (!tableExists($pdo, 'access_tokens')) {
    $pdo->exec(
        "CREATE TABLE access_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token_hash CHAR(64) NOT NULL,
            purpose ENUM('ticket_access', 'file_download', 'invite') NOT NULL DEFAULT 'ticket_access',
            ticket_id INT NULL,
            attachment_id INT NULL,
            email VARCHAR(255) NULL,
            created_by INT NULL,
            expires_at DATETIME NOT NULL,
            revoked_at DATETIME NULL,
            used_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_access_tokens_hash (token_hash),
            INDEX idx_access_tokens_ticket (ticket_id),
            CONSTRAINT fk_access_tokens_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
            CONSTRAINT fk_access_tokens_attachment FOREIGN KEY (attachment_id) REFERENCES ticket_attachments(id) ON DELETE CASCADE,
            CONSTRAINT fk_access_tokens_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}
echo "- access_tokens OK\n";

if (!columnExists($pdo, 'ticket_attachments', 'storage_key')) {
    $pdo->exec('ALTER TABLE ticket_attachments ADD COLUMN storage_key VARCHAR(255) NULL AFTER file_path');
}
if (!columnExists($pdo, 'ticket_attachments', 'uploaded_by_user_id')) {
    $pdo->exec('ALTER TABLE ticket_attachments ADD COLUMN uploaded_by_user_id INT NULL AFTER storage_key');
}
if (!columnExists($pdo, 'ticket_attachments', 'visibility')) {
    $pdo->exec("ALTER TABLE ticket_attachments ADD COLUMN visibility ENUM('ALL_PARTICIPANTS', 'PRIVATE_INTERNAL') NOT NULL DEFAULT 'ALL_PARTICIPANTS' AFTER uploaded_by_user_id");
}
echo "- ticket_attachments columns OK\n";

// Migrate legacy public files into private storage when possible
$storage = new FileStorage($root);
$legacy = $pdo->query('SELECT id, ticket_id, file_path, storage_key FROM ticket_attachments')->fetchAll();
foreach ($legacy as $row) {
    if (!empty($row['storage_key'])) {
        continue;
    }
    $rel = ltrim((string) $row['file_path'], '/\\');
    $src = $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rel);
    if (!is_file($src)) {
        continue;
    }
    $ticketId = (int) $row['ticket_id'];
    $base = basename($src);
    $destDir = $storage->ticketDir($ticketId);
    $dest = $destDir . DIRECTORY_SEPARATOR . $base;
    if (!is_file($dest)) {
        copy($src, $dest);
    }
    $key = 'ticket_' . $ticketId . '/' . $base;
    $upd = $pdo->prepare('UPDATE ticket_attachments SET storage_key = :k WHERE id = :id');
    $upd->execute(['k' => $key, 'id' => (int) $row['id']]);
    echo "- migrated attachment #{$row['id']} -> {$key}\n";
}

$userModel = new User($pdo);
$seedEmail = strtolower((string) env('ADMIN_SEED_EMAIL', 'admin@primelifescience.com'));
$seedPassword = (string) env('ADMIN_SEED_PASSWORD', 'ChangeMe-Prime-2026!');
$seedName = (string) env('ADMIN_SEED_NAME', 'Administrador Prime');

if ($userModel->findByEmail($seedEmail) === null) {
    $id = $userModel->create($seedName, $seedEmail, $seedPassword, 'admin', true);
    echo "- seeded admin user #{$id} ({$seedEmail})\n";
    echo "  IMPORTANT: change the seed password after first login.\n";
} else {
    echo "- admin seed skipped (email already exists)\n";
}

echo "FASE 1 migration complete.\n";
