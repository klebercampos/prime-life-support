<?php

declare(strict_types=1);

use App\Core\Migration;

return new class extends Migration {
    public function up(PDO $pdo): void
    {
        if (!$this->tableExists($pdo, 'rma_records')) {
            return;
        }

        $this->addColumn($pdo, 'rma_records', 'return_address_override_json', 'ALTER TABLE `rma_records` ADD COLUMN `return_address_override_json` json NULL AFTER `snapshot_json`');
        $this->addColumn($pdo, 'rma_records', 'return_address_override_reason', 'ALTER TABLE `rma_records` ADD COLUMN `return_address_override_reason` varchar(500) NULL AFTER `return_address_override_json`');
        $this->addColumn($pdo, 'rma_records', 'declared_value', 'ALTER TABLE `rma_records` ADD COLUMN `declared_value` decimal(10,2) NULL AFTER `tracking_number`');
        $this->addColumn($pdo, 'rma_records', 'freight_payer', 'ALTER TABLE `rma_records` ADD COLUMN `freight_payer` varchar(100) NULL AFTER `declared_value`');
        $this->addColumn($pdo, 'rma_records', 'customs_notes', 'ALTER TABLE `rma_records` ADD COLUMN `customs_notes` text NULL AFTER `freight_payer`');

        // Normalize lifecycle to the spec states only.
        $pdo->exec("UPDATE `rma_records` SET `status` = 'issued' WHERE `status` IN ('awaiting_shipment')");
        $pdo->exec("UPDATE `rma_records` SET `status` = 'completed' WHERE `status` IN ('under_evaluation','replacement_approved','credit_approved','returned_repaired','closed')");
        $pdo->exec("UPDATE `rma_records` SET `status` = 'received' WHERE `status` = 'received'");
        $pdo->exec("UPDATE `rma_records` SET `status` = 'issued' WHERE `status` IS NULL OR `status` = ''");

        // Initialize an atomic sequence table with the current max numeric RMA.
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `rma_number_sequence` (
                `id` tinyint unsigned NOT NULL,
                `last_number` int unsigned NOT NULL DEFAULT 1000,
                `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $pdo->exec(
            "INSERT INTO `rma_number_sequence` (`id`, `last_number`)
             VALUES (1, COALESCE((SELECT MAX(CAST(`rma_number` AS UNSIGNED)) FROM `rma_records` WHERE `rma_number` REGEXP '^[0-9]+$'), 1000))
             ON DUPLICATE KEY UPDATE `last_number` = GREATEST(`last_number`, VALUES(`last_number`))"
        );
    }

    public function down(PDO $pdo): void
    {
        if ($this->tableExists($pdo, 'rma_records')) {
            $this->dropColumn($pdo, 'rma_records', 'customs_notes');
            $this->dropColumn($pdo, 'rma_records', 'freight_payer');
            $this->dropColumn($pdo, 'rma_records', 'declared_value');
            $this->dropColumn($pdo, 'rma_records', 'return_address_override_reason');
            $this->dropColumn($pdo, 'rma_records', 'return_address_override_json');
        }
        if ($this->tableExists($pdo, 'rma_number_sequence')) {
            $pdo->exec('DROP TABLE `rma_number_sequence`');
        }
    }

    private function tableExists(PDO $pdo, string $table): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t'
        );
        $stmt->execute(['t' => $table]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c'
        );
        $stmt->execute(['t' => $table, 'c' => $column]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function addColumn(PDO $pdo, string $table, string $column, string $sql): void
    {
        if ($this->tableExists($pdo, $table) && !$this->columnExists($pdo, $table, $column)) {
            $pdo->exec($sql);
        }
    }

    private function dropColumn(PDO $pdo, string $table, string $column): void
    {
        if ($this->tableExists($pdo, $table) && $this->columnExists($pdo, $table, $column)) {
            $pdo->exec('ALTER TABLE `' . $table . '` DROP COLUMN `' . $column . '`');
        }
    }
};
