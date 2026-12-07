<?php

declare(strict_types=1);

use App\Core\Migration;

/**
 * Security hardening: rate_limits, audit_log, must_change_password,
 * password_reset purpose support, and legacy attachment migration.
 */
return new class extends Migration {
    private const DEFAULT_PASSWORD = 'Prime123';

    public function up(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `rate_limits` (
              `id` bigint unsigned NOT NULL AUTO_INCREMENT,
              `rate_key` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
              `hits` int unsigned NOT NULL DEFAULT 0,
              `window_start` datetime NOT NULL,
              `window_seconds` int unsigned NOT NULL,
              `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_rate_limits_key_window` (`rate_key`, `window_seconds`, `window_start`),
              KEY `idx_rate_limits_key` (`rate_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `audit_log` (
              `id` bigint unsigned NOT NULL AUTO_INCREMENT,
              `actor_user_id` int DEFAULT NULL,
              `actor_email` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
              `action` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
              `entity_type` varchar(64) COLLATE utf8mb4_unicode_ci NOT NULL,
              `entity_id` varchar(64) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
              `before_summary` text COLLATE utf8mb4_unicode_ci,
              `after_summary` text COLLATE utf8mb4_unicode_ci,
              `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
              `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_audit_action_time` (`action`, `created_at`),
              KEY `idx_audit_entity` (`entity_type`, `entity_id`),
              KEY `idx_audit_actor` (`actor_user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        if (!$this->columnExists($pdo, 'users', 'must_change_password')) {
            $pdo->exec(
                'ALTER TABLE `users`
                 ADD COLUMN `must_change_password` tinyint(1) NOT NULL DEFAULT 0
                 AFTER `is_active`'
            );
        }

        $this->flagDefaultPasswordUsers($pdo);
        $this->migrateLegacyAttachments($pdo);
    }

    public function down(PDO $pdo): void
    {
        if ($this->columnExists($pdo, 'users', 'must_change_password')) {
            $pdo->exec('ALTER TABLE `users` DROP COLUMN `must_change_password`');
        }
        $pdo->exec('DROP TABLE IF EXISTS `audit_log`');
        $pdo->exec('DROP TABLE IF EXISTS `rate_limits`');
    }

    /**
     * @return list<string>
     */
    public function upSql(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS rate_limits (...)',
            'CREATE TABLE IF NOT EXISTS audit_log (...)',
            'ALTER TABLE users ADD must_change_password ...',
            'UPDATE users SET must_change_password=1 WHERE password matches Prime123',
            'Migrate public/uploads attachments into storage/private/attachments',
        ];
    }

    /**
     * @return list<string>
     */
    public function downSql(): array
    {
        return [
            'ALTER TABLE users DROP COLUMN must_change_password',
            'DROP TABLE IF EXISTS audit_log',
            'DROP TABLE IF EXISTS rate_limits',
        ];
    }

    private function flagDefaultPasswordUsers(PDO $pdo): void
    {
        $stmt = $pdo->query('SELECT id, password_hash FROM users');
        if ($stmt === false) {
            return;
        }
        $update = $pdo->prepare('UPDATE users SET must_change_password = 1 WHERE id = :id');
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $hash = (string) ($row['password_hash'] ?? '');
            if ($hash !== '' && password_verify(self::DEFAULT_PASSWORD, $hash)) {
                $update->execute(['id' => (int) $row['id']]);
            }
        }
    }

    private function migrateLegacyAttachments(PDO $pdo): void
    {
        $root = dirname(__DIR__, 2);
        $publicUploads = $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads';
        $privateRoot = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'private'
            . DIRECTORY_SEPARATOR . 'attachments';

        if (!is_dir($privateRoot)) {
            mkdir($privateRoot, 0770, true);
        }

        $rows = $pdo->query(
            'SELECT id, ticket_id, file_path, storage_key FROM ticket_attachments'
        );
        if ($rows === false) {
            return;
        }

        $update = $pdo->prepare(
            'UPDATE ticket_attachments
             SET storage_key = :storage_key, file_path = :file_path
             WHERE id = :id'
        );

        while ($row = $rows->fetch(PDO::FETCH_ASSOC)) {
            $id = (int) $row['id'];
            $ticketId = (int) $row['ticket_id'];
            $storageKey = trim((string) ($row['storage_key'] ?? ''));
            $filePath = trim((string) ($row['file_path'] ?? ''));

            $privateAbs = $storageKey !== ''
                ? $privateRoot . DIRECTORY_SEPARATOR . str_replace(['\\', '..'], ['/', ''], $storageKey)
                : null;
            if ($privateAbs !== null && is_file($privateAbs)) {
                $update->execute([
                    'id' => $id,
                    'storage_key' => $storageKey,
                    'file_path' => 'private/' . $storageKey,
                ]);
                continue;
            }

            $legacyRel = '';
            if ($filePath !== '' && str_starts_with(str_replace('\\', '/', $filePath), 'uploads/')) {
                $legacyRel = ltrim(str_replace(['\\', '..'], ['/', ''], $filePath), '/');
            } elseif ($storageKey === '' && $filePath !== '') {
                $legacyRel = 'uploads/' . ltrim(str_replace(['\\', '..'], ['/', ''], $filePath), '/');
            }

            $legacyAbs = $legacyRel !== ''
                ? $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $legacyRel)
                : null;

            // Also try public/uploads/ticket_{id}/basename from file_path
            if (($legacyAbs === null || !is_file($legacyAbs)) && $filePath !== '') {
                $base = basename(str_replace('\\', '/', $filePath));
                $candidate = $publicUploads . DIRECTORY_SEPARATOR . 'ticket_' . $ticketId . DIRECTORY_SEPARATOR . $base;
                if (is_file($candidate)) {
                    $legacyAbs = $candidate;
                }
            }

            if ($legacyAbs === null || !is_file($legacyAbs)) {
                continue;
            }

            $ext = strtolower(pathinfo($legacyAbs, PATHINFO_EXTENSION));
            $storedName = sprintf('%s_%s.%s', date('YmdHis'), bin2hex(random_bytes(4)), $ext !== '' ? $ext : 'bin');
            $destDir = $privateRoot . DIRECTORY_SEPARATOR . 'ticket_' . $ticketId;
            if (!is_dir($destDir)) {
                mkdir($destDir, 0770, true);
            }
            $destAbs = $destDir . DIRECTORY_SEPARATOR . $storedName;
            if (!@rename($legacyAbs, $destAbs) && !@copy($legacyAbs, $destAbs)) {
                continue;
            }
            if (is_file($legacyAbs) && is_file($destAbs)) {
                @unlink($legacyAbs);
            }

            $newKey = 'ticket_' . $ticketId . '/' . $storedName;
            $update->execute([
                'id' => $id,
                'storage_key' => $newKey,
                'file_path' => 'private/' . $newKey,
            ]);
        }

        // Move any leftover files under public/uploads/ticket_* not referenced
        if (is_dir($publicUploads)) {
            foreach (glob($publicUploads . DIRECTORY_SEPARATOR . 'ticket_*') ?: [] as $ticketDir) {
                if (!is_dir($ticketDir)) {
                    continue;
                }
                $ticketId = (int) preg_replace('/\D+/', '', basename($ticketDir));
                if ($ticketId <= 0) {
                    continue;
                }
                foreach (glob($ticketDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                    if (!is_file($file)) {
                        continue;
                    }
                    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                    $storedName = sprintf('%s_%s.%s', date('YmdHis'), bin2hex(random_bytes(4)), $ext !== '' ? $ext : 'bin');
                    $destDir = $privateRoot . DIRECTORY_SEPARATOR . 'ticket_' . $ticketId;
                    if (!is_dir($destDir)) {
                        mkdir($destDir, 0770, true);
                    }
                    $destAbs = $destDir . DIRECTORY_SEPARATOR . $storedName;
                    if (@rename($file, $destAbs) || @copy($file, $destAbs)) {
                        if (is_file($file) && is_file($destAbs)) {
                            @unlink($file);
                        }
                    }
                }
            }
        }
    }

    private function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c'
        );
        $stmt->execute(['t' => $table, 'c' => $column]);
        return (int) $stmt->fetchColumn() > 0;
    }
};
