<?php

declare(strict_types=1);

use App\Core\Migration;

/**
 * Indexes for the staff ticket list and a table of personal filter views.
 * Adds indexes and one new table. Does not drop or rewrite existing columns.
 */
return new class extends Migration {
    public function up(PDO $pdo): void
    {
        $this->addIndex($pdo, 'tickets', 'idx_tickets_status_updated',
            'ALTER TABLE `tickets` ADD KEY `idx_tickets_status_updated` (`status_code`, `updated_at`, `id`)'
        );
        $this->addIndex($pdo, 'tickets', 'idx_tickets_updated',
            'ALTER TABLE `tickets` ADD KEY `idx_tickets_updated` (`updated_at`, `id`)'
        );
        $this->addIndex($pdo, 'tickets', 'idx_tickets_notified_status',
            'ALTER TABLE `tickets` ADD KEY `idx_tickets_notified_status` (`is_notified`, `status_code`, `updated_at`)'
        );
        $this->addIndex($pdo, 'tickets', 'idx_tickets_assigned_name',
            'ALTER TABLE `tickets` ADD KEY `idx_tickets_assigned_name` (`assigned_to`)'
        );
        $this->addIndex($pdo, 'tickets', 'idx_tickets_distributor',
            'ALTER TABLE `tickets` ADD KEY `idx_tickets_distributor` (`distributor_organization_id`)'
        );
        $this->addIndex($pdo, 'tickets', 'idx_tickets_end_customer',
            'ALTER TABLE `tickets` ADD KEY `idx_tickets_end_customer` (`end_customer_organization_id`)'
        );
        if ($this->columnExists($pdo, 'tickets', 'urgency')) {
            $this->addIndex($pdo, 'tickets', 'idx_tickets_urgency',
                'ALTER TABLE `tickets` ADD KEY `idx_tickets_urgency` (`urgency`)'
            );
        }
        if ($this->columnExists($pdo, 'tickets', 'possible_duplicate_of')) {
            $this->addIndex($pdo, 'tickets', 'idx_tickets_duplicate',
                'ALTER TABLE `tickets` ADD KEY `idx_tickets_duplicate` (`possible_duplicate_of`)'
            );
        }
        $this->addIndex($pdo, 'rma_records', 'idx_rma_status_ticket',
            'ALTER TABLE `rma_records` ADD KEY `idx_rma_status_ticket` (`status`, `ticket_id`)'
        );
        $this->addIndex($pdo, 'customers', 'idx_customers_email',
            'ALTER TABLE `customers` ADD KEY `idx_customers_email` (`email`)'
        );
        $this->addIndex($pdo, 'products', 'idx_products_serial',
            'ALTER TABLE `products` ADD KEY `idx_products_serial` (`serial_number`)'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `dashboard_views` (
              `id` int unsigned NOT NULL AUTO_INCREMENT,
              `user_id` int NOT NULL,
              `name` varchar(80) COLLATE utf8mb4_unicode_ci NOT NULL,
              `filters_json` text COLLATE utf8mb4_unicode_ci NOT NULL,
              `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_dashboard_views_user` (`user_id`),
              CONSTRAINT `fk_dashboard_views_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    public function down(PDO $pdo): void
    {
        if ($this->tableExists($pdo, 'dashboard_views')) {
            $pdo->exec('DROP TABLE `dashboard_views`');
        }
        foreach ([
            'tickets' => [
                'idx_tickets_status_updated',
                'idx_tickets_updated',
                'idx_tickets_notified_status',
                'idx_tickets_assigned_name',
                'idx_tickets_distributor',
                'idx_tickets_end_customer',
                'idx_tickets_urgency',
                'idx_tickets_duplicate',
            ],
            'rma_records' => ['idx_rma_status_ticket'],
            'customers' => ['idx_customers_email'],
            'products' => ['idx_products_serial'],
        ] as $table => $indexes) {
            foreach ($indexes as $index) {
                $this->dropIndex($pdo, $table, $index);
            }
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
};
