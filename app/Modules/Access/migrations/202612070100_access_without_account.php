<?php

declare(strict_types=1);

use App\Core\Migration;

/**
 * Expand-only access schema. Existing columns, invite hashes and expirations stay.
 * rate_limits is created only when missing, in the shape App\Core\RateLimiter already uses.
 */
return new class extends Migration {
    public function up(PDO $pdo): void
    {
        $this->addColumn($pdo, 'ticket_participants', 'email',
            'ALTER TABLE `ticket_participants` ADD COLUMN `email` varchar(255) NULL AFTER `user_id`'
        );
        $this->addColumn($pdo, 'ticket_participants', 'name',
            'ALTER TABLE `ticket_participants` ADD COLUMN `name` varchar(255) NULL AFTER `email`'
        );
        $this->addColumn($pdo, 'ticket_participants', 'status',
            "ALTER TABLE `ticket_participants` ADD COLUMN `status` varchar(32) NOT NULL DEFAULT 'active' AFTER `name`"
        );
        $this->addColumn($pdo, 'ticket_participants', 'verified_at',
            'ALTER TABLE `ticket_participants` ADD COLUMN `verified_at` datetime NULL AFTER `status`'
        );
        $this->addIndex($pdo, 'ticket_participants', 'idx_tp_email',
            'ALTER TABLE `ticket_participants` ADD KEY `idx_tp_email` (`email`)'
        );

        $this->addColumn($pdo, 'tickets', 'verified_at',
            'ALTER TABLE `tickets` ADD COLUMN `verified_at` datetime NULL AFTER `closed_by_name`'
        );
        $this->addColumn($pdo, 'tickets', 'urgency',
            'ALTER TABLE `tickets` ADD COLUMN `urgency` varchar(32) NULL AFTER `verified_at`'
        );
        $this->addColumn($pdo, 'tickets', 'category',
            'ALTER TABLE `tickets` ADD COLUMN `category` varchar(64) NULL AFTER `urgency`'
        );
        $this->addColumn($pdo, 'tickets', 'possible_duplicate_of',
            'ALTER TABLE `tickets` ADD COLUMN `possible_duplicate_of` int NULL AFTER `category`'
        );
        $this->addColumn($pdo, 'tickets', 'merged_into_ticket_id',
            'ALTER TABLE `tickets` ADD COLUMN `merged_into_ticket_id` int NULL AFTER `possible_duplicate_of`'
        );

        $this->addColumn($pdo, 'access_tokens', 'ip',
            'ALTER TABLE `access_tokens` ADD COLUMN `ip` varchar(45) NULL AFTER `used_at`'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `email_verifications` (
              `id` bigint unsigned NOT NULL AUTO_INCREMENT,
              `ticket_id` int DEFAULT NULL,
              `participant_id` int DEFAULT NULL,
              `token_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
              `code_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
              `attempts` int NOT NULL DEFAULT 0,
              `expires_at` datetime NOT NULL,
              `used_at` datetime DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_email_verifications_token` (`token_hash`),
              KEY `idx_email_verifications_ticket` (`ticket_id`),
              KEY `idx_email_verifications_participant` (`participant_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `participant_sessions` (
              `id` bigint unsigned NOT NULL AUTO_INCREMENT,
              `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
              `session_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
              `expires_at` datetime NOT NULL,
              `revoked_at` datetime DEFAULT NULL,
              `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uq_participant_sessions_hash` (`session_hash`),
              KEY `idx_participant_sessions_email` (`email`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );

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
            "UPDATE ticket_participants tp
             INNER JOIN contacts c ON c.id = tp.contact_id
             SET tp.email = LOWER(c.email), tp.name = COALESCE(tp.name, c.name)
             WHERE (tp.email IS NULL OR tp.email = '') AND c.email IS NOT NULL AND c.email <> ''"
        );
        $pdo->exec(
            "UPDATE ticket_participants tp
             INNER JOIN users u ON u.id = tp.user_id
             SET tp.email = LOWER(u.email), tp.name = COALESCE(tp.name, u.name)
             WHERE (tp.email IS NULL OR tp.email = '') AND u.email IS NOT NULL AND u.email <> ''"
        );
        $pdo->exec(
            "UPDATE tickets
             SET verified_at = created_at
             WHERE verified_at IS NULL
               AND (status_code IS NULL OR status_code <> 'unverified')"
        );

        $pdo->exec(
            "INSERT INTO ticket_participants
                (ticket_id, email, name, participant_role, status, verified_at, can_view, can_message)
             SELECT at.ticket_id,
                    LOWER(at.email),
                    LOWER(at.email),
                    CASE WHEN at.viewer_role = 'distributor' THEN 'distributor' ELSE 'end_customer' END,
                    'active',
                    UTC_TIMESTAMP(),
                    1,
                    1
             FROM access_tokens at
             WHERE at.purpose = 'invite'
               AND at.revoked_at IS NULL
               AND at.expires_at > NOW()
               AND at.email IS NOT NULL
               AND at.email <> ''
               AND at.ticket_id IS NOT NULL
               AND NOT EXISTS (
                    SELECT 1 FROM ticket_participants tp
                    WHERE tp.ticket_id = at.ticket_id AND tp.email = LOWER(at.email)
               )"
        );

        $settings = [
            'access.magic_ttl_seconds' => '1800',
            'access.session_ttl_seconds' => '43200',
            'access.verify_ttl_seconds' => '86400',
            'access.verify_max_attempts' => '5',
            'access.magic_max_per_hour' => '5',
            'access.resend_cooldown_seconds' => '60',
            'access.resend_max_per_hour' => '5',
            'access.reopen_days' => '14',
            'access.purge_hours' => '48',
            'access.max_participants' => '10',
            'access.invite_ttl_seconds' => '2592000',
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
        $pdo->exec('DROP TABLE IF EXISTS `participant_sessions`');
        $pdo->exec('DROP TABLE IF EXISTS `email_verifications`');

        foreach ([
            'access.magic_ttl_seconds',
            'access.session_ttl_seconds',
            'access.verify_ttl_seconds',
            'access.verify_max_attempts',
            'access.magic_max_per_hour',
            'access.resend_cooldown_seconds',
            'access.resend_max_per_hour',
            'access.reopen_days',
            'access.purge_hours',
            'access.max_participants',
            'access.invite_ttl_seconds',
        ] as $key) {
            $stmt = $pdo->prepare('DELETE FROM settings WHERE `key` = :k');
            $stmt->execute(['k' => $key]);
        }

        $this->dropIndex($pdo, 'ticket_participants', 'idx_tp_email');
        $this->dropColumn($pdo, 'access_tokens', 'ip');
        foreach (['merged_into_ticket_id', 'possible_duplicate_of', 'category', 'urgency', 'verified_at'] as $column) {
            $this->dropColumn($pdo, 'tickets', $column);
        }
        foreach (['verified_at', 'status', 'name', 'email'] as $column) {
            $this->dropColumn($pdo, 'ticket_participants', $column);
        }
    }

    public function upSql(): array
    {
        return [
            'ALTER TABLE ticket_participants ADD email, name, status, verified_at',
            'ALTER TABLE tickets ADD verified_at, urgency, category, possible_duplicate_of, merged_into_ticket_id',
            'ALTER TABLE access_tokens ADD ip',
            'CREATE TABLE IF NOT EXISTS email_verifications (...)',
            'CREATE TABLE IF NOT EXISTS participant_sessions (...)',
            'CREATE TABLE IF NOT EXISTS rate_limits (...)',
            'Backfill participant email from contacts, users and unexpired invites without changing token hashes',
            'INSERT access.* settings if missing',
        ];
    }

    public function downSql(): array
    {
        return [
            'DROP TABLE participant_sessions',
            'DROP TABLE email_verifications',
            'DELETE access.* settings',
            'ALTER TABLE access_tokens DROP ip',
            'ALTER TABLE tickets DROP verified_at, urgency, category, possible_duplicate_of, merged_into_ticket_id',
            'ALTER TABLE ticket_participants DROP email, name, status, verified_at',
        ];
    }

    private function addColumn(PDO $pdo, string $table, string $column, string $sql): void
    {
        if (!$this->columnExists($pdo, $table, $column)) {
            $pdo->exec($sql);
        }
    }

    private function dropColumn(PDO $pdo, string $table, string $column): void
    {
        if ($this->columnExists($pdo, $table, $column)) {
            $pdo->exec('ALTER TABLE `' . $table . '` DROP COLUMN `' . $column . '`');
        }
    }

    private function addIndex(PDO $pdo, string $table, string $index, string $sql): void
    {
        if (!$this->indexExists($pdo, $table, $index)) {
            $pdo->exec($sql);
        }
    }

    private function dropIndex(PDO $pdo, string $table, string $index): void
    {
        if ($this->indexExists($pdo, $table, $index)) {
            $pdo->exec('ALTER TABLE `' . $table . '` DROP INDEX `' . $index . '`');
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

    private function indexExists(PDO $pdo, string $table, string $index): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.statistics
             WHERE table_schema = DATABASE() AND table_name = :t AND index_name = :i'
        );
        $stmt->execute(['t' => $table, 'i' => $index]);

        return (int) $stmt->fetchColumn() > 0;
    }
};
