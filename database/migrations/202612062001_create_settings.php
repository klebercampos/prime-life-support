<?php

declare(strict_types=1);

use App\Core\Migration;

/**
 * Configurações e feature flags (settings.key / value / updated_at).
 *
 * down() remove somente esta tabela, criada por esta migration.
 * Não altera tabelas da baseline.
 */
return new class extends Migration {
    public function upSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS settings (
                `key` VARCHAR(191) NOT NULL,
                `value` TEXT NOT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ];
    }

    public function downSql(): array
    {
        return [
            'DROP TABLE IF EXISTS settings',
        ];
    }

    public function down(PDO $pdo): void
    {
        foreach ($this->downSql() as $sql) {
            $pdo->exec($sql);
        }
    }
};
