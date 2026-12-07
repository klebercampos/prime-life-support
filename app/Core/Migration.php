<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Contract for a reversible schema migration.
 *
 * up()/down() receive a live PDO. SQL that would run is exposed through
 * statements() so --pretend can print it without executing.
 */
abstract class Migration
{
    /**
     * Baseline migrations are stamped, not replayed, when the legacy schema is already present.
     */
    public function isBaseline(): bool
    {
        return false;
    }

    /**
     * When false, down() must not drop tables or rows. The baseline uses this.
     */
    public function reversible(): bool
    {
        return true;
    }

    /**
     * Tables that prove this migration's schema is already installed.
     *
     * @return list<string>
     */
    public function legacyTables(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function upSql(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function downSql(): array
    {
        return [];
    }

    /**
     * SQL that up()/down() will execute for the current database state.
     *
     * @return list<string>
     */
    public function statements(PDO $pdo, string $direction): array
    {
        return $direction === 'down' ? $this->downSql() : $this->upSql();
    }

    public function up(PDO $pdo): void
    {
        foreach ($this->statements($pdo, 'up') as $sql) {
            $pdo->exec($sql);
        }
    }

    public function down(PDO $pdo): void
    {
        foreach ($this->statements($pdo, 'down') as $sql) {
            $pdo->exec($sql);
        }
    }
}
