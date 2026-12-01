<?php

declare(strict_types=1);

/**
 * FASE 3 — Abertura e acompanhamento compartilhado (migração incremental).
 * Usage: php migrations/migrate_phase3.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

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

echo "Applying FASE 3 migration...\n";

// Expand user roles for distributor accounts
$pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','agent','distributor') NOT NULL DEFAULT 'agent'");
echo "- users.role includes distributor\n";

if (!columnExists($pdo, 'tickets', 'opened_by_channel')) {
    $pdo->exec(
        "ALTER TABLE tickets
         ADD COLUMN opened_by_channel ENUM('end_customer','distributor','prime') NOT NULL DEFAULT 'end_customer' AFTER sales_channel"
    );
    echo "- tickets.opened_by_channel added\n";
}

// Invite viewer context on access tokens (end_customer | distributor)
if (!columnExists($pdo, 'access_tokens', 'viewer_role')) {
    $pdo->exec(
        "ALTER TABLE access_tokens
         ADD COLUMN viewer_role ENUM('end_customer','distributor','prime') NOT NULL DEFAULT 'end_customer' AFTER email"
    );
    echo "- access_tokens.viewer_role added\n";
}

if (!columnExists($pdo, 'ticket_messages', 'visibility')) {
    $pdo->exec(
        "ALTER TABLE ticket_messages
         ADD COLUMN visibility ENUM('PRIVATE_INTERNAL','DISTRIBUTOR','END_CUSTOMER','ALL_PARTICIPANTS')
         NOT NULL DEFAULT 'ALL_PARTICIPANTS' AFTER is_internal"
    );
    echo "- ticket_messages.visibility added\n";
}

// Backfill visibility from is_internal
$pdo->exec(
    "UPDATE ticket_messages
     SET visibility = CASE WHEN is_internal = 1 THEN 'PRIVATE_INTERNAL' ELSE 'ALL_PARTICIPANTS' END
     WHERE visibility IS NULL OR visibility = 'ALL_PARTICIPANTS'"
);
// Only rewrite rows that were internal
$pdo->exec(
    "UPDATE ticket_messages SET visibility = 'PRIVATE_INTERNAL' WHERE is_internal = 1"
);
echo "- ticket_messages visibility backfilled\n";

// Expand attachment visibility enum
try {
    $pdo->exec(
        "ALTER TABLE ticket_attachments
         MODIFY visibility ENUM('PRIVATE_INTERNAL','DISTRIBUTOR','END_CUSTOMER','ALL_PARTICIPANTS')
         NOT NULL DEFAULT 'ALL_PARTICIPANTS'"
    );
    echo "- ticket_attachments.visibility expanded\n";
} catch (Throwable $e) {
    echo "- ticket_attachments.visibility note: " . $e->getMessage() . "\n";
}

if (!tableExists($pdo, 'ticket_events')) {
    $pdo->exec(
        "CREATE TABLE ticket_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NOT NULL,
            event_type VARCHAR(50) NOT NULL,
            summary VARCHAR(500) NOT NULL,
            actor_type VARCHAR(30) NULL,
            actor_name VARCHAR(150) NULL,
            visibility ENUM('PRIVATE_INTERNAL','DISTRIBUTOR','END_CUSTOMER','ALL_PARTICIPANTS')
                NOT NULL DEFAULT 'ALL_PARTICIPANTS',
            meta_json JSON NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ticket_events_ticket (ticket_id, created_at),
            CONSTRAINT fk_ticket_events_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "- ticket_events created\n";
}

// Seed opening events for existing tickets if empty
$countEvents = (int) $pdo->query('SELECT COUNT(*) FROM ticket_events')->fetchColumn();
if ($countEvents === 0) {
    $tickets = $pdo->query('SELECT id, protocol, created_at FROM tickets')->fetchAll();
    $ins = $pdo->prepare(
        'INSERT INTO ticket_events (ticket_id, event_type, summary, actor_type, actor_name, visibility, created_at)
         VALUES (:ticket_id, :event_type, :summary, :actor_type, :actor_name, :visibility, :created_at)'
    );
    foreach ($tickets as $t) {
        $ins->execute([
            'ticket_id' => (int) $t['id'],
            'event_type' => 'opened',
            'summary' => 'Ticket opened (legacy import) — ' . $t['protocol'],
            'actor_type' => 'system',
            'actor_name' => 'migration',
            'visibility' => 'ALL_PARTICIPANTS',
            'created_at' => $t['created_at'],
        ]);
    }
    echo "- seeded ticket_events for legacy tickets (" . count($tickets) . ")\n";
}

echo "FASE 3 migration complete.\n";
