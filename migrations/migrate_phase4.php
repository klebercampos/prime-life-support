<?php

declare(strict_types=1);

/**
 * FASE 4 — RMA REV-01: snapshot, itens, versões e ciclo de vida.
 * Usage: php migrations/migrate_phase4.php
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

echo "Applying FASE 4 migration...\n";

$columns = [
    'company_organization_id' => "INT NULL AFTER ticket_id",
    'snapshot_json' => "JSON NULL AFTER company_organization_id",
    'special_comments' => "TEXT NULL AFTER comments",
    'financial_comments' => "TEXT NULL AFTER special_comments",
    'credit_date_issued' => "DATE NULL AFTER credit_amount",
    'credit_issued_by' => "VARCHAR(100) NULL AFTER credit_date_issued",
    'status' => "VARCHAR(40) NOT NULL DEFAULT 'issued' AFTER transaction_number",
    'version' => "INT NOT NULL DEFAULT 1 AFTER status",
    'parent_rma_id' => "INT NULL AFTER version",
    'revision_reason' => "VARCHAR(500) NULL AFTER parent_rma_id",
    'shipping_carrier' => "VARCHAR(100) NULL AFTER revision_reason",
    'tracking_number' => "VARCHAR(100) NULL AFTER shipping_carrier",
    'shipped_at' => "DATETIME NULL AFTER tracking_number",
    'evaluated_at' => "DATETIME NULL AFTER shipped_at",
    'evaluation_notes' => "TEXT NULL AFTER evaluated_at",
    'updated_at' => "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at",
];

foreach ($columns as $name => $definition) {
    if (!columnExists($pdo, 'rma_records', $name)) {
        $pdo->exec("ALTER TABLE rma_records ADD COLUMN {$name} {$definition}");
        echo "- rma_records.{$name} added\n";
    }
}

if (!tableExists($pdo, 'rma_items')) {
    $pdo->exec(
        "CREATE TABLE rma_items (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rma_id INT NOT NULL,
            line_number INT NOT NULL DEFAULT 1,
            quantity INT NOT NULL DEFAULT 1,
            item_number VARCHAR(100) NULL,
            description VARCHAR(255) NOT NULL,
            po_number VARCHAR(100) NULL,
            serial_number VARCHAR(100) NULL,
            reason_code INT NOT NULL,
            action_required ENUM('Credit','Replace','Repair') NOT NULL DEFAULT 'Repair',
            replacement_serial_number VARCHAR(100) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_rma_items_rma (rma_id, line_number),
            CONSTRAINT fk_rma_items_rma FOREIGN KEY (rma_id) REFERENCES rma_records(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "- rma_items created\n";
}

// Backfill items + snapshots for legacy RMAs
$itemCount = (int) $pdo->query('SELECT COUNT(*) FROM rma_items')->fetchColumn();
if ($itemCount === 0) {
    $rows = $pdo->query(
        'SELECT r.*, c.company_name, c.account_number, c.contact_person, c.email, c.phone,
                c.address, c.city, c.state, c.zip_code, c.fax,
                p.product_name, p.brand, p.model, p.item_number, p.serial_number
         FROM rma_records r
         INNER JOIN tickets t ON t.id = r.ticket_id
         INNER JOIN customers c ON c.id = t.customer_id
         INNER JOIN products p ON p.id = t.product_id'
    )->fetchAll();

    $insItem = $pdo->prepare(
        'INSERT INTO rma_items
        (rma_id, line_number, quantity, item_number, description, po_number, serial_number, reason_code, action_required)
        VALUES
        (:rma_id, 1, :quantity, :item_number, :description, :po_number, :serial_number, :reason_code, :action_required)'
    );
    $updSnap = $pdo->prepare(
        'UPDATE rma_records SET snapshot_json = :snapshot_json, special_comments = COALESCE(special_comments, comments), status = COALESCE(NULLIF(status, \'\'), \'issued\') WHERE id = :id'
    );

    foreach ($rows as $r) {
        $desc = trim((string) $r['product_name']);
        $extra = trim(($r['brand'] ?? '') . ' ' . ($r['model'] ?? ''));
        if ($extra !== '') {
            $desc .= ' (' . $extra . ')';
        }
        $insItem->execute([
            'rma_id' => (int) $r['id'],
            'quantity' => max(1, (int) ($r['quantity'] ?? 1)),
            'item_number' => $r['item_number'] ?: null,
            'description' => $desc !== '' ? $desc : 'Item',
            'po_number' => $r['po_number'] ?: null,
            'serial_number' => $r['serial_number'] ?: null,
            'reason_code' => (int) $r['reason_code'],
            'action_required' => $r['action_required'] ?: 'Repair',
        ]);

        $snapshot = [
            'company_name' => $r['company_name'],
            'account_number' => $r['account_number'],
            'requested_by' => $r['contact_person'],
            'email' => $r['email'],
            'phone' => $r['phone'],
            'fax' => $r['fax'],
            'address' => $r['address'],
            'city' => $r['city'],
            'state' => $r['state'],
            'zip_code' => $r['zip_code'],
            'source' => 'legacy_backfill',
        ];
        $updSnap->execute([
            'id' => (int) $r['id'],
            'snapshot_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
        ]);
    }
    echo '- backfilled rma_items + snapshots (' . count($rows) . ")\n";
}

echo "FASE 4 migration complete.\n";
