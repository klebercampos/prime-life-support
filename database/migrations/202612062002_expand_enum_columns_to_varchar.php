<?php

declare(strict_types=1);

use App\Core\Migration;

/**
 * Expand: alarga colunas ENUM para VARCHAR(64), no mesmo nome.
 *
 * Não apaga colunas nem linhas. O código antigo continua lendo e gravando
 * os mesmos campos; a lista de valores passa a ser validada na aplicação
 * (App\Core\ValueSet). down() estreita de volta para ENUM somente se todos
 * os valores gravados ainda pertencem à lista original.
 */
return new class extends Migration {
    private const LENGTH = 64;

    /**
     * @var list<array{
     *   table: string,
     *   column: string,
     *   nullable: bool,
     *   has_default: bool,
     *   default: ?string,
     *   values: list<string>
     * }>
     */
    private const COLUMNS = [
        [
            'table' => 'access_tokens',
            'column' => 'purpose',
            'nullable' => false,
            'has_default' => true,
            'default' => 'ticket_access',
            'values' => ['ticket_access', 'file_download', 'invite'],
        ],
        [
            'table' => 'access_tokens',
            'column' => 'viewer_role',
            'nullable' => false,
            'has_default' => true,
            'default' => 'end_customer',
            'values' => ['end_customer', 'distributor', 'prime'],
        ],
        [
            'table' => 'notification_attempts',
            'column' => 'status',
            'nullable' => false,
            'has_default' => false,
            'default' => null,
            'values' => ['sent', 'failed'],
        ],
        [
            'table' => 'notification_outbox',
            'column' => 'status',
            'nullable' => false,
            'has_default' => true,
            'default' => 'pending',
            'values' => ['pending', 'processing', 'sent', 'failed', 'cancelled'],
        ],
        [
            'table' => 'organizations',
            'column' => 'type',
            'nullable' => false,
            'has_default' => false,
            'default' => null,
            'values' => ['prime', 'distributor', 'end_customer'],
        ],
        [
            'table' => 'rma_items',
            'column' => 'action_required',
            'nullable' => false,
            'has_default' => true,
            'default' => 'Repair',
            'values' => ['Credit', 'Replace', 'Repair'],
        ],
        [
            'table' => 'rma_records',
            'column' => 'action_required',
            'nullable' => true,
            'has_default' => true,
            'default' => 'Repair',
            'values' => ['Credit', 'Replace', 'Repair'],
        ],
        [
            'table' => 'rma_records',
            'column' => 'item_returned',
            'nullable' => true,
            'has_default' => true,
            'default' => 'No',
            'values' => ['Yes', 'No'],
        ],
        [
            'table' => 'rma_records',
            'column' => 'credit_issued',
            'nullable' => true,
            'has_default' => true,
            'default' => 'No',
            'values' => ['Yes', 'No'],
        ],
        [
            'table' => 'ticket_attachments',
            'column' => 'visibility',
            'nullable' => false,
            'has_default' => true,
            'default' => 'ALL_PARTICIPANTS',
            'values' => ['PRIVATE_INTERNAL', 'DISTRIBUTOR', 'END_CUSTOMER', 'ALL_PARTICIPANTS'],
        ],
        [
            'table' => 'ticket_events',
            'column' => 'visibility',
            'nullable' => false,
            'has_default' => true,
            'default' => 'ALL_PARTICIPANTS',
            'values' => ['PRIVATE_INTERNAL', 'DISTRIBUTOR', 'END_CUSTOMER', 'ALL_PARTICIPANTS'],
        ],
        [
            'table' => 'ticket_messages',
            'column' => 'sender_type',
            'nullable' => false,
            'has_default' => false,
            'default' => null,
            'values' => ['CLIENT', 'AGENT'],
        ],
        [
            'table' => 'ticket_messages',
            'column' => 'visibility',
            'nullable' => false,
            'has_default' => true,
            'default' => 'ALL_PARTICIPANTS',
            'values' => ['PRIVATE_INTERNAL', 'DISTRIBUTOR', 'END_CUSTOMER', 'ALL_PARTICIPANTS'],
        ],
        [
            'table' => 'ticket_participants',
            'column' => 'participant_role',
            'nullable' => false,
            'has_default' => false,
            'default' => null,
            'values' => ['requester', 'distributor', 'end_customer', 'prime_agent', 'observer'],
        ],
        [
            'table' => 'tickets',
            'column' => 'status',
            'nullable' => false,
            'has_default' => true,
            'default' => 'Aberto',
            'values' => ['Aberto', 'Em Análise', 'Aguardando Informações', 'Aguardando Envio RMA', 'Concluído', 'Cancelado'],
        ],
        [
            'table' => 'tickets',
            'column' => 'sales_channel',
            'nullable' => false,
            'has_default' => true,
            'default' => 'unknown',
            'values' => ['direct_prime', 'distributor', 'unknown'],
        ],
        [
            'table' => 'tickets',
            'column' => 'opened_by_channel',
            'nullable' => false,
            'has_default' => true,
            'default' => 'end_customer',
            'values' => ['end_customer', 'distributor', 'prime'],
        ],
        [
            'table' => 'users',
            'column' => 'role',
            'nullable' => false,
            'has_default' => true,
            'default' => 'agent',
            'values' => ['admin', 'agent', 'distributor'],
        ],
    ];

    public function statements(PDO $pdo, string $direction): array
    {
        if ($direction === 'down') {
            return $this->downStatements($pdo);
        }

        $sql = [];
        foreach (self::COLUMNS as $column) {
            $type = $this->dataType($pdo, $column['table'], $column['column']);
            if ($type === 'varchar') {
                continue;
            }
            $sql[] = $this->modifySql($column, 'varchar');
        }

        return $sql;
    }

    /**
     * @return list<string>
     */
    private function downStatements(PDO $pdo): array
    {
        $pending = [];
        foreach (self::COLUMNS as $column) {
            $type = $this->dataType($pdo, $column['table'], $column['column']);
            if ($type === null || $type === 'enum') {
                continue;
            }
            $this->assertNarrowable($pdo, $column);
            $pending[] = $column;
        }

        $sql = [];
        foreach ($pending as $column) {
            $sql[] = $this->modifySql($column, 'enum');
        }

        return $sql;
    }

    /**
     * @param array{table: string, column: string, nullable: bool, has_default: bool, default: ?string, values: list<string>} $column
     */
    private function assertNarrowable(PDO $pdo, array $column): void
    {
        $placeholders = implode(',', array_fill(0, count($column['values']), '?'));
        $sql = 'SELECT COUNT(*) FROM `' . $column['table'] . '`'
            . ' WHERE `' . $column['column'] . '` IS NOT NULL'
            . ' AND `' . $column['column'] . '` NOT IN (' . $placeholders . ')';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($column['values']);
        $invalid = (int) $stmt->fetchColumn();
        if ($invalid > 0) {
            throw new RuntimeException(
                'Não é possível reverter ' . $column['table'] . '.' . $column['column']
                . ' para ENUM: ' . $invalid . ' valor(es) fora da lista original. Nenhum dado foi apagado.'
            );
        }
    }

    /**
     * @param array{table: string, column: string, nullable: bool, has_default: bool, default: ?string, values: list<string>} $column
     */
    private function modifySql(array $column, string $kind): string
    {
        $this->assertIdentifier($column['table']);
        $this->assertIdentifier($column['column']);

        $nullSql = $column['nullable'] ? 'NULL' : 'NOT NULL';
        $defaultSql = '';
        if ($column['has_default']) {
            if ($column['default'] === null) {
                $defaultSql = ' DEFAULT NULL';
            } else {
                $defaultSql = " DEFAULT '" . str_replace("'", "''", $column['default']) . "'";
            }
        }

        if ($kind === 'varchar') {
            $typeSql = 'VARCHAR(' . self::LENGTH . ') COLLATE utf8mb4_unicode_ci';
        } else {
            $values = [];
            foreach ($column['values'] as $value) {
                if (strlen($value) > self::LENGTH) {
                    throw new RuntimeException('Valor de ENUM maior que VARCHAR(' . self::LENGTH . ')');
                }
                $values[] = "'" . str_replace("'", "''", $value) . "'";
            }
            $typeSql = 'ENUM(' . implode(',', $values) . ') COLLATE utf8mb4_unicode_ci';
        }

        return 'ALTER TABLE `' . $column['table'] . '` MODIFY `' . $column['column'] . '` '
            . $typeSql . ' ' . $nullSql . $defaultSql;
    }

    private function dataType(PDO $pdo, string $table, string $column): ?string
    {
        $stmt = $pdo->prepare(
            'SELECT DATA_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name'
        );
        $stmt->execute([
            'table_name' => $table,
            'column_name' => $column,
        ]);
        $type = $stmt->fetchColumn();
        if ($type === false || $type === null) {
            return null;
        }

        return strtolower((string) $type);
    }

    private function assertIdentifier(string $name): void
    {
        if (!preg_match('/^[a-z_]+$/', $name)) {
            throw new RuntimeException('Identificador SQL inválido');
        }
    }
};
