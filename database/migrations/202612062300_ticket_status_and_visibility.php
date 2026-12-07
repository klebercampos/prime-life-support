<?php

declare(strict_types=1);

use App\Core\Migration;

/**
 * Expand: status_code + close_reason, and the two visibility codes.
 *
 * Does not drop `tickets.status` or any other column. down() removes only the
 * columns this migration added and restores the previous visibility values.
 */
return new class extends Migration {
    public function statements(PDO $pdo, string $direction): array
    {
        if ($direction === 'down') {
            return $this->downStatements($pdo);
        }

        $sql = [];
        if (!$this->columnExists($pdo, 'tickets', 'status_code')) {
            $sql[] = 'ALTER TABLE `tickets` ADD COLUMN `status_code` VARCHAR(32) NULL AFTER `status`';
        }
        if (!$this->columnExists($pdo, 'tickets', 'close_reason')) {
            $sql[] = 'ALTER TABLE `tickets` ADD COLUMN `close_reason` VARCHAR(32) NULL AFTER `status_code`';
        }

        $sql[] = "UPDATE `tickets` SET `status_code` = CASE `status`
            WHEN 'Aberto' THEN 'open'
            WHEN 'Em Análise' THEN 'in_review'
            WHEN 'Aguardando Informações' THEN 'waiting_customer'
            WHEN 'Aguardando Envio RMA' THEN 'in_progress'
            WHEN 'Aguardando Envio (RMA)' THEN 'in_progress'
            WHEN 'Concluído' THEN 'closed'
            WHEN 'Cancelado' THEN 'closed'
            WHEN 'Resolvido' THEN 'resolved'
            ELSE `status_code`
        END
        WHERE `status_code` IS NULL OR `status_code` = ''";

        $sql[] = "UPDATE `tickets` SET `close_reason` = 'completed'
            WHERE `status` = 'Concluído' AND (`close_reason` IS NULL OR `close_reason` = '')";
        $sql[] = "UPDATE `tickets` SET `close_reason` = 'cancelled'
            WHERE `status` = 'Cancelado' AND (`close_reason` IS NULL OR `close_reason` = '')";

        foreach (['ticket_messages', 'ticket_events', 'ticket_attachments'] as $table) {
            if (!$this->columnExists($pdo, $table, 'visibility')) {
                continue;
            }
            $sql[] = 'UPDATE `' . $table . "` SET `visibility` = 'internal' WHERE `visibility` = 'PRIVATE_INTERNAL'";
            $sql[] = 'UPDATE `' . $table . "` SET `visibility` = 'all'
                WHERE `visibility` IN ('ALL_PARTICIPANTS', 'DISTRIBUTOR', 'END_CUSTOMER')";
        }

        if ($this->columnExists($pdo, 'ticket_events', 'summary')) {
            $sql = array_merge($sql, $this->eventUpdates());
        }

        return $sql;
    }

    /**
     * @return list<string>
     */
    private function downStatements(PDO $pdo): array
    {
        $sql = [];
        if ($this->columnExists($pdo, 'ticket_events', 'summary')) {
            $sql[] = "UPDATE `ticket_events`
                SET `summary` = JSON_UNQUOTE(JSON_EXTRACT(`meta_json`, '$.legacy_summary'))
                WHERE JSON_EXTRACT(`meta_json`, '$.legacy_summary') IS NOT NULL
                  AND JSON_UNQUOTE(JSON_EXTRACT(`meta_json`, '$.legacy_summary')) <> ''";
        }

        foreach (['ticket_messages', 'ticket_events', 'ticket_attachments'] as $table) {
            if (!$this->columnExists($pdo, $table, 'visibility')) {
                continue;
            }
            $sql[] = 'UPDATE `' . $table . "` SET `visibility` = 'PRIVATE_INTERNAL' WHERE `visibility` = 'internal'";
            $sql[] = 'UPDATE `' . $table . "` SET `visibility` = 'ALL_PARTICIPANTS' WHERE `visibility` = 'all'";
        }

        if ($this->columnExists($pdo, 'tickets', 'close_reason')) {
            $sql[] = 'ALTER TABLE `tickets` DROP COLUMN `close_reason`';
        }
        if ($this->columnExists($pdo, 'tickets', 'status_code')) {
            $sql[] = 'ALTER TABLE `tickets` DROP COLUMN `status_code`';
        }

        return $sql;
    }

    /**
     * @return list<string>
     */
    private function eventUpdates(): array
    {
        $guard = "AND (meta_json IS NULL OR JSON_EXTRACT(meta_json, '$.legacy_summary') IS NULL)";

        return [
            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.opened',
                    '$.channel', TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(summary, ' — ', 1), 'via ', -1))),
                 summary = 'opened'
             WHERE summary LIKE 'Ticket opened via %' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.opened_legacy'),
                 summary = 'opened_legacy'
             WHERE summary LIKE 'Ticket opened (legacy import)%' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.rma_issued',
                    '$.rma_number', TRIM(SUBSTRING(summary, 5, CHAR_LENGTH(summary) - 11))),
                 summary = 'rma_issued'
             WHERE summary LIKE 'RMA % issued'
               AND summary NOT LIKE 'RMA % revised%'
               AND summary NOT LIKE 'RMA % updated%' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.attachment',
                    '$.file_name', TRIM(SUBSTRING(summary, 22))),
                 summary = 'attachment'
             WHERE summary LIKE 'Attachment uploaded:%' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.invite_created',
                    '$.email', TRIM(SUBSTRING(summary, 26))),
                 summary = 'invite_created'
             WHERE summary LIKE 'Access invite created for %' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.invite_created_role',
                    '$.email', TRIM(SUBSTRING_INDEX(SUBSTRING(summary, 19), ' (', 1)),
                    '$.role', TRIM(TRAILING ')' FROM SUBSTRING_INDEX(summary, ' (', -1))),
                 summary = 'invite_created'
             WHERE summary LIKE 'Invite created for % (%' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.status_changed',
                    '$.from', TRIM(SUBSTRING_INDEX(SUBSTRING(summary, 9), ' → ', 1)),
                    '$.to', TRIM(SUBSTRING_INDEX(summary, ' → ', -1))),
                 summary = 'status_changed'
             WHERE summary LIKE 'Status:%→%' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.assigned',
                    '$.name', TRIM(SUBSTRING(summary, 12))),
                 summary = 'assigned'
             WHERE summary LIKE 'Assigned to %' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.claimed',
                    '$.name', TRIM(SUBSTRING(summary, 12))),
                 summary = 'claimed'
             WHERE summary LIKE 'Claimed by %' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.assignment_cleared'),
                 summary = 'assignment_cleared'
             WHERE summary = 'Assignee cleared' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.participant_added',
                    '$.role', TRIM(SUBSTRING(summary, 19))),
                 summary = 'participant_added'
             WHERE summary LIKE 'Participant added:%' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.participant_removed',
                    '$.id', TRIM(SUBSTRING(summary, 21))),
                 summary = 'participant_removed'
             WHERE summary LIKE 'Participant removed #%' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.invite_revoked',
                    '$.id', TRIM(SUBSTRING(summary, 16))),
                 summary = 'invite_revoked'
             WHERE summary LIKE 'Invite revoked #%' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.rma_revised',
                    '$.rma_number', TRIM(SUBSTRING_INDEX(SUBSTRING(summary, 5), ' revised', 1)),
                    '$.version', TRIM(SUBSTRING_INDEX(summary, ' v', -1))),
                 summary = 'rma_revised'
             WHERE summary LIKE 'RMA % revised to v%' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.rma_updated',
                    '$.rma_number', TRIM(SUBSTRING_INDEX(SUBSTRING(summary, 5), ' updated', 1))),
                 summary = 'rma_updated'
             WHERE summary LIKE 'RMA % updated (%' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.internal_note',
                    '$.name', TRIM(SUBSTRING(summary, 18))),
                 summary = 'internal_note'
             WHERE summary LIKE 'Internal note by %' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.reply',
                    '$.name', TRIM(SUBSTRING(summary, 10))),
                 summary = 'message'
             WHERE summary LIKE 'Reply by %' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.participant_message',
                    '$.viewer', TRIM(BOTH ')' FROM SUBSTRING_INDEX(summary, '(', -1))),
                 summary = 'message'
             WHERE summary LIKE 'Participant message (%' {$guard}",

            "UPDATE ticket_events
             SET meta_json = JSON_SET(COALESCE(meta_json, JSON_OBJECT()),
                    '$.legacy_summary', summary,
                    '$.key', 'tickets.event.auto_claimed',
                    '$.name', TRIM(SUBSTRING(summary, 32))),
                 summary = 'claimed'
             WHERE summary LIKE 'Auto-claimed on first reply by %' {$guard}",
        ];
    }

    private function columnExists(PDO $pdo, string $table, string $column): bool
    {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
        );
        $stmt->execute([
            'table_name' => $table,
            'column_name' => $column,
        ]);

        return (int) $stmt->fetchColumn() > 0;
    }
};
