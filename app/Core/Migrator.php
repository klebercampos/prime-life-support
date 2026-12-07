<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;
use Throwable;

/**
 * Applies and rolls back versioned MySQL migrations.
 *
 * Core migrations live in database/migrations/.
 * Each module may ship app/Modules/<Module>/migrations/.
 */
final class Migrator
{
    /** @var list<string> */
    private array $lines = [];

    public function __construct(
        private readonly PDO $pdo,
        private readonly string $root,
    ) {
    }

    /**
     * @return list<string>
     */
    public function lines(): array
    {
        return $this->lines;
    }

    /**
     * @return list<array{module: string, migration: string, batch: int, action: string}>
     */
    public function up(bool $pretend = false): array
    {
        if (!$pretend) {
            $this->ensureBookkeeping();
        }

        $pending = $this->pending();
        if ($pending === []) {
            $this->line('Nada pendente.');
            return [];
        }

        $applied = [];
        $batch = $this->nextBatch();
        foreach ($this->batchGroups($pending) as $group) {
            foreach ($group as $item) {
                $action = $this->applyUp($item, $batch, $pretend);
                $applied[] = [
                    'module' => $item['module'],
                    'migration' => $item['name'],
                    'batch' => $batch,
                    'action' => $action,
                ];
            }
            $batch++;
        }

        return $applied;
    }

    /**
     * Rolls back one batch. Defaults to the latest batch.
     * The baseline batch is never dropped.
     *
     * @return list<array{module: string, migration: string, batch: int, action: string}>
     */
    public function down(?int $batch = null, bool $pretend = false): array
    {
        if (!$this->bookkeepingExists()) {
            $this->line('Nada para reverter.');
            return [];
        }

        $latest = $this->latestBatch();
        if ($latest === null) {
            $this->line('Nada para reverter.');
            return [];
        }

        $target = $batch ?? $latest;
        if ($target !== $latest) {
            throw new RuntimeException(
                'Só é possível reverter o lote mais recente (' . $latest . '). Lote pedido: ' . $target . '.'
            );
        }

        $rows = $this->rowsInBatch($target);
        $discovered = $this->indexDiscovered();
        $result = [];

        foreach ($rows as $row) {
            $key = $row['module'] . "\0" . $row['migration'];
            if (!isset($discovered[$key])) {
                throw new RuntimeException(
                    'Arquivo da migration ausente: ' . $row['module'] . '/' . $row['migration']
                );
            }

            $item = $discovered[$key];
            $migration = $item['migration'];
            if (!$migration->reversible()) {
                $this->line(
                    '-- ' . $row['module'] . '/' . $row['migration']
                    . ' não é reversível. Tabelas e dados da baseline foram preservados.'
                );
                $result[] = [
                    'module' => $row['module'],
                    'migration' => $row['migration'],
                    'batch' => $target,
                    'action' => 'skipped-irreversible',
                ];
                continue;
            }

            $this->line('-- ' . $row['module'] . '/' . $row['migration'] . ' (down)');
            if ($pretend) {
                foreach ($migration->statements($this->pdo, 'down') as $sql) {
                    $this->line(rtrim($sql, "; \t\r\n") . ';');
                }
            } else {
                try {
                    $migration->down($this->pdo);
                } catch (Throwable $e) {
                    throw new RuntimeException(
                        'Falha ao reverter ' . $row['module'] . '/' . $row['migration'] . ': ' . $e->getMessage(),
                        0,
                        $e
                    );
                }
                $delete = $this->pdo->prepare(
                    'DELETE FROM schema_migrations WHERE module = :module AND migration = :migration'
                );
                $delete->execute([
                    'module' => $row['module'],
                    'migration' => $row['migration'],
                ]);
                $this->line('revertida: ' . $row['module'] . '/' . $row['migration']);
            }

            $result[] = [
                'module' => $row['module'],
                'migration' => $row['migration'],
                'batch' => $target,
                'action' => $pretend ? 'pretend' : 'reverted',
            ];
        }

        if ($result === []) {
            $this->line('Nada para reverter.');
        }

        return $result;
    }

    /**
     * @return list<array{module: string, migration: string, batch: ?int, applied_at: ?string, state: string}>
     */
    public function status(): array
    {
        $applied = $this->appliedMap();
        $rows = [];

        foreach ($this->discover() as $item) {
            $key = $item['module'] . "\0" . $item['name'];
            if (isset($applied[$key])) {
                $rows[] = [
                    'module' => $item['module'],
                    'migration' => $item['name'],
                    'batch' => (int) $applied[$key]['batch'],
                    'applied_at' => (string) $applied[$key]['applied_at'],
                    'state' => 'applied',
                ];
                continue;
            }

            $rows[] = [
                'module' => $item['module'],
                'migration' => $item['name'],
                'batch' => null,
                'applied_at' => null,
                'state' => 'pending',
            ];
        }

        if ($rows === []) {
            $this->line('Nenhuma migration encontrada.');
            return [];
        }

        $this->line(sprintf('%-12s %-52s %-8s %-20s %s', 'MODULE', 'MIGRATION', 'BATCH', 'APPLIED_AT', 'STATE'));
        foreach ($rows as $row) {
            $this->line(sprintf(
                '%-12s %-52s %-8s %-20s %s',
                $row['module'],
                $row['migration'],
                $row['batch'] === null ? '-' : (string) $row['batch'],
                $row['applied_at'] ?? '-',
                $row['state']
            ));
        }

        return $rows;
    }

    /**
     * @param array{module: string, name: string, migration: Migration} $item
     */
    private function applyUp(array $item, int $batch, bool $pretend): string
    {
        $migration = $item['migration'];
        $label = $item['module'] . '/' . $item['name'];

        if ($migration->isBaseline() && $this->legacySchemaPresent($migration->legacyTables())) {
            $this->line('-- ' . $label . ' (stamp: schema já existe, DDL não executado)');
            if (!$pretend) {
                $this->record($item['module'], $item['name'], $batch);
            }

            return $pretend ? 'pretend-stamp' : 'stamped';
        }

        $this->line('-- ' . $label . ' (up)');
        if ($pretend) {
            foreach ($migration->statements($this->pdo, 'up') as $sql) {
                $this->line(rtrim($sql, "; \t\r\n") . ';');
            }

            return 'pretend';
        }

        try {
            $migration->up($this->pdo);
        } catch (Throwable $e) {
            throw new RuntimeException('Falha em ' . $label . ': ' . $e->getMessage(), 0, $e);
        }
        $this->record($item['module'], $item['name'], $batch);
        $this->line('aplicada: ' . $label . ' (batch ' . $batch . ')');

        return 'executed';
    }

    /**
     * @param list<string> $tables
     */
    private function legacySchemaPresent(array $tables): bool
    {
        if ($tables === []) {
            return false;
        }

        foreach ($tables as $table) {
            if (!$this->tableExists($table)) {
                return false;
            }
        }

        return true;
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :name'
        );
        $stmt->execute(['name' => $table]);

        return (int) $stmt->fetchColumn() > 0;
    }

    private function ensureBookkeeping(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                module VARCHAR(64) NOT NULL,
                migration VARCHAR(191) NOT NULL,
                batch INT UNSIGNED NOT NULL,
                applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_schema_migrations_module_migration (module, migration)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    private function bookkeepingExists(): bool
    {
        return $this->tableExists('schema_migrations');
    }

    private function record(string $module, string $migration, int $batch): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO schema_migrations (module, migration, batch)
             VALUES (:module, :migration, :batch)'
        );
        $stmt->execute([
            'module' => $module,
            'migration' => $migration,
            'batch' => $batch,
        ]);
    }

    private function nextBatch(): int
    {
        if (!$this->bookkeepingExists()) {
            return 1;
        }

        return ((int) $this->pdo->query('SELECT COALESCE(MAX(batch), 0) FROM schema_migrations')->fetchColumn()) + 1;
    }

    private function latestBatch(): ?int
    {
        if (!$this->bookkeepingExists()) {
            return null;
        }

        $value = $this->pdo->query('SELECT MAX(batch) FROM schema_migrations')->fetchColumn();
        if ($value === null || $value === false) {
            return null;
        }

        return (int) $value;
    }

    /**
     * @return list<array{module: string, migration: string}>
     */
    private function rowsInBatch(int $batch): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT module, migration
             FROM schema_migrations
             WHERE batch = :batch
             ORDER BY id DESC'
        );
        $stmt->execute(['batch' => $batch]);
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                'module' => (string) $row['module'],
                'migration' => (string) $row['migration'],
            ];
        }

        return $rows;
    }

    /**
     * @return array<string, array{module: string, migration: string, batch: int|string, applied_at: string}>
     */
    private function appliedMap(): array
    {
        if (!$this->bookkeepingExists()) {
            return [];
        }

        $map = [];
        $rows = $this->pdo->query(
            'SELECT module, migration, batch, applied_at FROM schema_migrations ORDER BY id ASC'
        )->fetchAll();
        foreach ($rows as $row) {
            $map[$row['module'] . "\0" . $row['migration']] = $row;
        }

        return $map;
    }

    /**
     * @return list<array{module: string, name: string, migration: Migration}>
     */
    private function pending(): array
    {
        $applied = $this->appliedMap();
        $pending = [];
        foreach ($this->discover() as $item) {
            $key = $item['module'] . "\0" . $item['name'];
            if (!isset($applied[$key])) {
                $pending[] = $item;
            }
        }

        return $pending;
    }

    /**
     * Baseline migrations are their own batch. Later migrations share the next batch.
     *
     * @param list<array{module: string, name: string, migration: Migration}> $pending
     * @return list<list<array{module: string, name: string, migration: Migration}>>
     */
    private function batchGroups(array $pending): array
    {
        $groups = [];
        $current = [];
        foreach ($pending as $item) {
            if ($item['migration']->isBaseline()) {
                if ($current !== []) {
                    $groups[] = $current;
                    $current = [];
                }
                $groups[] = [$item];
                continue;
            }
            $current[] = $item;
        }
        if ($current !== []) {
            $groups[] = $current;
        }

        return $groups;
    }

    /**
     * @return array<string, array{module: string, name: string, migration: Migration}>
     */
    private function indexDiscovered(): array
    {
        $index = [];
        foreach ($this->discover() as $item) {
            $index[$item['module'] . "\0" . $item['name']] = $item;
        }

        return $index;
    }

    /**
     * @return list<array{module: string, name: string, migration: Migration}>
     */
    private function discover(): array
    {
        $items = [];
        $core = $this->root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';
        if (is_dir($core)) {
            foreach (glob($core . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
                $items[] = $this->loadFile($file, 'core');
            }
        }

        $modulesRoot = $this->root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Modules';
        if (is_dir($modulesRoot)) {
            $pattern = $modulesRoot . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . '*.php';
            foreach (glob($pattern) ?: [] as $file) {
                $module = strtolower((string) basename(dirname($file, 2)));
                $items[] = $this->loadFile($file, $module);
            }
        }

        usort(
            $items,
            static fn (array $a, array $b): int => [$a['name'], $a['module']] <=> [$b['name'], $b['module']]
        );

        return $items;
    }

    /**
     * @return array{module: string, name: string, migration: Migration}
     */
    private function loadFile(string $file, string $module): array
    {
        $name = basename($file, '.php');
        if (!preg_match('/^\d{12}_[a-z0-9_]+$/', $name)) {
            throw new RuntimeException('Nome de migration inválido: ' . basename($file));
        }
        if (!preg_match('/^[a-z0-9_]+$/', $module)) {
            throw new RuntimeException('Nome de módulo inválido: ' . $module);
        }

        $migration = require $file;
        if (!$migration instanceof Migration) {
            throw new RuntimeException('A migration deve retornar uma instância de ' . Migration::class . ': ' . basename($file));
        }

        return [
            'module' => $module,
            'name' => $name,
            'migration' => $migration,
        ];
    }

    private function line(string $text): void
    {
        $this->lines[] = $text;
        echo $text, "\n";
    }
}
