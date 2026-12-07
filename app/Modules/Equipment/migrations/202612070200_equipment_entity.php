<?php

declare(strict_types=1);

use App\Core\Migration;
use App\Modules\Equipment\Services\EquipmentImporter;

/**
 * Expand: equipment becomes its own table. products, tickets and RMAs keep their columns.
 * Existing products are copied. Repeated or missing serials are kept and listed.
 */
return new class extends Migration {
    public function up(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `equipment` (
              `id` int NOT NULL AUTO_INCREMENT,
              `serial_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
              `model` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'\',
              `item_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
              `product_name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'\',
              `brand` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT \'\',
              `purchase_date` date DEFAULT NULL,
              `purchase_origin` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
              `organization_id` int DEFAULT NULL,
              `public_code` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
              `public_code_revoked_at` datetime DEFAULT NULL,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_equipment_public_code` (`public_code`),
              KEY `idx_equipment_serial` (`serial_number`),
              KEY `idx_equipment_organization` (`organization_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `equipment_import_conflicts` (
              `id` bigint unsigned NOT NULL AUTO_INCREMENT,
              `conflict_type` varchar(32) COLLATE utf8mb4_unicode_ci NOT NULL,
              `serial_number` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
              `product_id` int DEFAULT NULL,
              `equipment_id` int DEFAULT NULL,
              `detail` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_equipment_conflicts_type` (`conflict_type`),
              KEY `idx_equipment_conflicts_serial` (`serial_number`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $this->addColumn($pdo, 'products', 'equipment_id',
            'ALTER TABLE `products` ADD COLUMN `equipment_id` int NULL'
        );
        $this->addColumn($pdo, 'tickets', 'equipment_id',
            'ALTER TABLE `tickets` ADD COLUMN `equipment_id` int NULL'
        );
        $this->addColumn($pdo, 'rma_records', 'equipment_id',
            'ALTER TABLE `rma_records` ADD COLUMN `equipment_id` int NULL'
        );
        $this->addIndex($pdo, 'products', 'idx_products_equipment',
            'ALTER TABLE `products` ADD KEY `idx_products_equipment` (`equipment_id`)'
        );
        $this->addIndex($pdo, 'tickets', 'idx_tickets_equipment',
            'ALTER TABLE `tickets` ADD KEY `idx_tickets_equipment` (`equipment_id`)'
        );
        $this->addIndex($pdo, 'rma_records', 'idx_rma_equipment',
            'ALTER TABLE `rma_records` ADD KEY `idx_rma_equipment` (`equipment_id`)'
        );

        if ($this->tableExists($pdo, 'products')) {
            (new EquipmentImporter($pdo))->import();
        }

        $this->addForeignKey($pdo, 'equipment', 'fk_equipment_organization',
            'ALTER TABLE `equipment` ADD CONSTRAINT `fk_equipment_organization` FOREIGN KEY (`organization_id`) REFERENCES `organizations` (`id`) ON DELETE SET NULL'
        );
        $this->addForeignKey($pdo, 'products', 'fk_products_equipment',
            'ALTER TABLE `products` ADD CONSTRAINT `fk_products_equipment` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`) ON DELETE SET NULL'
        );
        $this->addForeignKey($pdo, 'tickets', 'fk_tickets_equipment',
            'ALTER TABLE `tickets` ADD CONSTRAINT `fk_tickets_equipment` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`) ON DELETE SET NULL'
        );
        $this->addForeignKey($pdo, 'rma_records', 'fk_rma_equipment',
            'ALTER TABLE `rma_records` ADD CONSTRAINT `fk_rma_equipment` FOREIGN KEY (`equipment_id`) REFERENCES `equipment` (`id`) ON DELETE SET NULL'
        );

        $env = strtolower((string) (getenv('APP_ENV') ?: 'local'));
        $qr = in_array($env, ['production', 'prod'], true) ? '0' : '1';
        $settings = [
            'feature.qr_prefill' => $qr,
            'equipment.label_width_mm' => '70',
            'equipment.label_height_mm' => '40',
            'equipment.lookup_max_per_hour' => '30',
        ];
        $insert = $pdo->prepare(
            'INSERT INTO settings (`key`, `value`) VALUES (:k, :v)
             ON DUPLICATE KEY UPDATE `key` = `key`'
        );
        foreach ($settings as $key => $value) {
            $insert->execute(['k' => $key, 'v' => $value]);
        }
    }

    public function down(PDO $pdo): void
    {
        $this->dropForeignKey($pdo, 'rma_records', 'fk_rma_equipment');
        $this->dropForeignKey($pdo, 'tickets', 'fk_tickets_equipment');
        $this->dropForeignKey($pdo, 'products', 'fk_products_equipment');
        $this->dropForeignKey($pdo, 'equipment', 'fk_equipment_organization');

        $this->dropIndex($pdo, 'rma_records', 'idx_rma_equipment');
        $this->dropIndex($pdo, 'tickets', 'idx_tickets_equipment');
        $this->dropIndex($pdo, 'products', 'idx_products_equipment');

        $this->dropColumn($pdo, 'rma_records', 'equipment_id');
        $this->dropColumn($pdo, 'tickets', 'equipment_id');
        $this->dropColumn($pdo, 'products', 'equipment_id');

        $pdo->exec('DROP TABLE IF EXISTS `equipment_import_conflicts`');
        $pdo->exec('DROP TABLE IF EXISTS `equipment`');

        foreach ([
            'feature.qr_prefill',
            'equipment.label_width_mm',
            'equipment.label_height_mm',
            'equipment.lookup_max_per_hour',
        ] as $key) {
            $stmt = $pdo->prepare('DELETE FROM settings WHERE `key` = :k');
            $stmt->execute(['k' => $key]);
        }
    }

    public function upSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS equipment (id, serial_number, model, item_number, product_name, brand, purchase_date, purchase_origin, organization_id, public_code, public_code_revoked_at)',
            'CREATE TABLE IF NOT EXISTS equipment_import_conflicts (...)',
            'ALTER TABLE products ADD equipment_id',
            'ALTER TABLE tickets ADD equipment_id',
            'ALTER TABLE rma_records ADD equipment_id',
            'Copy products into equipment, keep duplicate and missing serials, link tickets and RMAs, leave organization_id null',
            'INSERT feature.qr_prefill and equipment label settings if missing',
        ];
    }

    public function downSql(): array
    {
        return [
            'ALTER TABLE rma_records DROP equipment_id',
            'ALTER TABLE tickets DROP equipment_id',
            'ALTER TABLE products DROP equipment_id',
            'DROP TABLE equipment_import_conflicts',
            'DROP TABLE equipment',
            'DELETE feature.qr_prefill and equipment label settings',
        ];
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

    private function addIndex(PDO $pdo, string $table, string $index, string $sql): void
    {
        if ($this->tableExists($pdo, $table) && !$this->indexExists($pdo, $table, $index)) {
            $pdo->exec($sql);
        }
    }

    private function dropIndex(PDO $pdo, string $table, string $index): void
    {
        if ($this->tableExists($pdo, $table) && $this->indexExists($pdo, $table, $index)) {
            $pdo->exec('ALTER TABLE `' . $table . '` DROP INDEX `' . $index . '`');
        }
    }

    private function addForeignKey(PDO $pdo, string $table, string $name, string $sql): void
    {
        if ($this->tableExists($pdo, $table) && !$this->foreignKeyExists($pdo, $table, $name)) {
            $pdo->exec($sql);
        }
    }

    private function dropForeignKey(PDO $pdo, string $table, string $name): void
    {
        if ($this->tableExists($pdo, $table) && $this->foreignKeyExists($pdo, $table, $name)) {
            $pdo->exec('ALTER TABLE `' . $table . '` DROP FOREIGN KEY `' . $name . '`');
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

    private function indexExists(PDO $pdo, string $table, string $index): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i'
        );
        $stmt->execute(['t' => $table, 'i' => $index]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function foreignKeyExists(PDO $pdo, string $table, string $name): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :t
               AND CONSTRAINT_NAME = :n AND CONSTRAINT_TYPE = \'FOREIGN KEY\''
        );
        $stmt->execute(['t' => $table, 'n' => $name]);

        return (int) $stmt->fetchColumn() > 0;
    }
};
