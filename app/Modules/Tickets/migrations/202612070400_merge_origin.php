<?php

declare(strict_types=1);

use App\Core\Migration;

/**
 * Expand: items moved by a merge keep the ticket they came from.
 * Nothing is dropped from tickets, messages, attachments or participants.
 */
return new class extends Migration {
    public function up(PDO $pdo): void
    {
        $this->addColumn($pdo, 'ticket_messages', 'origin_ticket_id',
            'ALTER TABLE `ticket_messages` ADD COLUMN `origin_ticket_id` int NULL'
        );
        $this->addColumn($pdo, 'ticket_attachments', 'origin_ticket_id',
            'ALTER TABLE `ticket_attachments` ADD COLUMN `origin_ticket_id` int NULL'
        );
        $this->addColumn($pdo, 'ticket_participants', 'origin_ticket_id',
            'ALTER TABLE `ticket_participants` ADD COLUMN `origin_ticket_id` int NULL'
        );
        $this->addIndex($pdo, 'ticket_messages', 'idx_messages_origin',
            'ALTER TABLE `ticket_messages` ADD KEY `idx_messages_origin` (`origin_ticket_id`)'
        );
        $this->addIndex($pdo, 'ticket_attachments', 'idx_attachments_origin',
            'ALTER TABLE `ticket_attachments` ADD KEY `idx_attachments_origin` (`origin_ticket_id`)'
        );
        $this->addIndex($pdo, 'ticket_participants', 'idx_participants_origin',
            'ALTER TABLE `ticket_participants` ADD KEY `idx_participants_origin` (`origin_ticket_id`)'
        );
        $this->addIndex($pdo, 'tickets', 'idx_tickets_merged_into',
            'ALTER TABLE `tickets` ADD KEY `idx_tickets_merged_into` (`merged_into_ticket_id`)'
        );
    }

    public function down(PDO $pdo): void
    {
        $this->dropIndex($pdo, 'tickets', 'idx_tickets_merged_into');
        $this->dropIndex($pdo, 'ticket_participants', 'idx_participants_origin');
        $this->dropIndex($pdo, 'ticket_attachments', 'idx_attachments_origin');
        $this->dropIndex($pdo, 'ticket_messages', 'idx_messages_origin');
        $this->dropColumn($pdo, 'ticket_participants', 'origin_ticket_id');
        $this->dropColumn($pdo, 'ticket_attachments', 'origin_ticket_id');
        $this->dropColumn($pdo, 'ticket_messages', 'origin_ticket_id');
    }

    public function upSql(): array
    {
        return [
            'ALTER TABLE ticket_messages ADD origin_ticket_id',
            'ALTER TABLE ticket_attachments ADD origin_ticket_id',
            'ALTER TABLE ticket_participants ADD origin_ticket_id',
            'ADD KEY idx_messages_origin, idx_attachments_origin, idx_participants_origin, idx_tickets_merged_into',
        ];
    }

    public function downSql(): array
    {
        return [
            'DROP KEY idx_tickets_merged_into',
            'DROP KEY idx_participants_origin, idx_attachments_origin, idx_messages_origin',
            'ALTER TABLE ticket_participants DROP origin_ticket_id',
            'ALTER TABLE ticket_attachments DROP origin_ticket_id',
            'ALTER TABLE ticket_messages DROP origin_ticket_id',
        ];
    }

    private function addColumn(PDO $pdo, string $table, string $column, string $sql): void
    {
        if ($this->columnExists($pdo, $table, $column)) {
            return;
        }
        $pdo->exec($sql);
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
