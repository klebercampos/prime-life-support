<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Migrator;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestDatabase;

final class MigrationsTest extends TestCase
{
    public function testSchemaMigrationsAreApplied(): void
    {
        $pdo = TestDatabase::pdo();
        $count = (int) $pdo->query('SELECT COUNT(*) FROM schema_migrations')->fetchColumn();
        $this->assertGreaterThan(0, $count);

        foreach (['tickets', 'users', 'settings', 'rate_limits', 'audit_log'] as $table) {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?'
            );
            $stmt->execute([$table]);
            $this->assertSame(1, (int) $stmt->fetchColumn(), $table);
        }
    }

    public function testSecondUpIsIdempotent(): void
    {
        $migrator = new Migrator(TestDatabase::pdo(), TestDatabase::root());
        $again = $migrator->up();
        $this->assertSame([], $again);
    }

    public function testDownRejectsBaselineOnlyWhenLatestIsBaseline(): void
    {
        $pdo = TestDatabase::pdo();
        $latest = (int) $pdo->query('SELECT MAX(batch) FROM schema_migrations')->fetchColumn();
        $this->assertGreaterThan(1, $latest, 'Suite expects expand batches beyond baseline');

        $migrator = new Migrator($pdo, TestDatabase::root());
        // Rolling back the latest non-baseline batch must succeed (expand/contract).
        $rolled = $migrator->down($latest, true);
        $this->assertNotSame([], $rolled);
        foreach ($rolled as $row) {
            $this->assertSame('pretend', $row['action']);
        }
    }
}
