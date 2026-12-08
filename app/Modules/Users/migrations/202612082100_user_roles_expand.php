<?php

declare(strict_types=1);

use App\Core\Migration;

/**
 * Expand: combinable staff roles in user_roles, backfilled from users.role.
 * Keeps users.role as the legacy primary column (contract later).
 */
return new class extends Migration {
    public function up(PDO $pdo): void
    {
        if (!$this->tableExists($pdo, 'users')) {
            return;
        }

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `user_roles` (
                `user_id` int NOT NULL,
                `role` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
                `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`user_id`, `role`),
                KEY `idx_user_roles_role` (`role`),
                CONSTRAINT `fk_user_roles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        // Backfill once from the current single role column.
        $pdo->exec(
            "INSERT IGNORE INTO `user_roles` (`user_id`, `role`)
             SELECT `id`, `role` FROM `users`
             WHERE `role` IS NOT NULL AND `role` <> ''"
        );
    }

    public function down(PDO $pdo): void
    {
        // Expand/contract: drop only the new table; never touch users.role or rows.
        if ($this->tableExists($pdo, 'user_roles')) {
            $pdo->exec('DROP TABLE `user_roles`');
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
};
