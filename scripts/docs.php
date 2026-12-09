<?php

declare(strict_types=1);

/**
 * Regenerates generated documentation from module manifests, routes and schema.
 *
 * Usage:
 *   php scripts/docs.php
 *
 * Writes (idempotent — re-running without code changes produces no diff):
 *   docs/ARQUITETURA.md
 *   docs/MODELO_DE_DADOS.md
 */

$root = dirname(__DIR__);
$modulesDir = $root . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Modules';
$docsDir = $root . DIRECTORY_SEPARATOR . 'docs';
$snapshotPath = $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.snapshot.sql';
$coreMigrationsDir = $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';

if (!is_dir($modulesDir)) {
    fwrite(STDERR, "ERRO: pasta de módulos não encontrada: {$modulesDir}\n");
    exit(1);
}

/** @var array<string, list<string>> */
$emittedByModule = [
    'Access' => [
        'ticket.verification_requested',
        'ticket.verified',
        'participant.verified',
        'access.link_requested',
    ],
    'Portal' => [
        'ticket.created',
    ],
    'Tickets' => [
        'ticket.created',
        'ticket.status_changed',
        'ticket.assigned',
        'ticket.merged',
        'message.created',
        'attachment.added',
    ],
    'Participants' => [
        'participant.invited',
    ],
    'Rma' => [
        'rma.issued',
        'rma.status_changed',
    ],
];

$modules = loadModules($modulesDir, $emittedByModule);
ksort($modules, SORT_STRING);

$architecture = renderArchitecture($modules);
$modelo = renderDataModel($snapshotPath, $coreMigrationsDir, $modulesDir, $modules);

writeIfChanged($docsDir . DIRECTORY_SEPARATOR . 'ARQUITETURA.md', $architecture);
writeIfChanged($docsDir . DIRECTORY_SEPARATOR . 'MODELO_DE_DADOS.md', $modelo);

echo "Documentação gerada:\n";
echo "  - docs/ARQUITETURA.md\n";
echo "  - docs/MODELO_DE_DADOS.md\n";
exit(0);

/**
 * @param array<string, list<string>> $emittedByModule
 * @return array<string, array<string, mixed>>
 */
function loadModules(string $modulesDir, array $emittedByModule): array
{
    $modules = [];
    $dirs = scandir($modulesDir);
    if ($dirs === false) {
        return [];
    }

    foreach ($dirs as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $modulePath = $modulesDir . DIRECTORY_SEPARATOR . $name;
        $manifestPath = $modulePath . DIRECTORY_SEPARATOR . 'module.php';
        if (!is_dir($modulePath) || !is_file($manifestPath)) {
            continue;
        }

        /** @var mixed $manifest */
        $manifest = require $manifestPath;
        if (!is_array($manifest)) {
            fwrite(STDERR, "AVISO: manifesto inválido em {$manifestPath}\n");
            continue;
        }

        $routesFile = isset($manifest['routes']) && is_string($manifest['routes'])
            ? $manifest['routes']
            : ($modulePath . DIRECTORY_SEPARATOR . 'routes.php');

        $migrationsDir = isset($manifest['migrations']) && is_string($manifest['migrations'])
            ? $manifest['migrations']
            : ($modulePath . DIRECTORY_SEPARATOR . 'migrations');

        $listened = [];
        if (isset($manifest['events']) && is_array($manifest['events'])) {
            foreach (array_keys($manifest['events']) as $eventName) {
                $listened[] = (string) $eventName;
            }
            sort($listened, SORT_STRING);
        }

        $moduleName = (string) ($manifest['name'] ?? $name);
        $emitted = $emittedByModule[$moduleName] ?? [];
        sort($emitted, SORT_STRING);

        $modules[$moduleName] = [
            'name' => $moduleName,
            'version' => (string) ($manifest['version'] ?? '0.0.0'),
            'depends' => array_values(array_map('strval', $manifest['depends'] ?? [])),
            'permissions' => normalizePermissions($manifest['permissions'] ?? []),
            'menu' => normalizeMenu($manifest['menu'] ?? []),
            'flag' => (string) ($manifest['flag'] ?? ''),
            'events_listened' => $listened,
            'events_emitted' => $emitted,
            'routes' => parseRoutes($routesFile),
            'migrations' => listMigrations($migrationsDir),
        ];
    }

    return $modules;
}

/**
 * @param mixed $permissions
 * @return array<string, list<string>>
 */
function normalizePermissions($permissions): array
{
    if (!is_array($permissions)) {
        return [];
    }
    $out = [];
    foreach ($permissions as $key => $roles) {
        $roleList = is_array($roles) ? array_map('strval', $roles) : [(string) $roles];
        sort($roleList, SORT_STRING);
        $out[(string) $key] = $roleList;
    }
    ksort($out, SORT_STRING);

    return $out;
}

/**
 * @param mixed $menu
 * @return list<array<string, mixed>>
 */
function normalizeMenu($menu): array
{
    if (!is_array($menu)) {
        return [];
    }
    $items = [];
    foreach ($menu as $item) {
        if (!is_array($item)) {
            continue;
        }
        $items[] = [
            'label_key' => (string) ($item['label_key'] ?? ''),
            'label' => (string) ($item['label'] ?? ''),
            'href' => (string) ($item['href'] ?? ''),
            'permission' => (string) ($item['permission'] ?? ''),
            'order' => (int) ($item['order'] ?? 0),
        ];
    }
    usort($items, static function (array $a, array $b): int {
        return $a['order'] <=> $b['order'] ?: strcmp($a['href'], $b['href']);
    });

    return $items;
}

/**
 * @return list<array{method:string,route:string}>
 */
function parseRoutes(string $routesFile): array
{
    if (!is_file($routesFile)) {
        return [];
    }
    $source = file_get_contents($routesFile);
    if ($source === false) {
        return [];
    }

    $routes = [];
    if (preg_match_all(
        '/\$router->map\(\s*[\'"](GET|POST|PUT|PATCH|DELETE)[\'"]\s*,\s*[\'"]([^\'"]*)[\'"]/i',
        $source,
        $matches,
        PREG_SET_ORDER
    )) {
        foreach ($matches as $match) {
            $routes[] = [
                'method' => strtoupper($match[1]),
                'route' => $match[2],
            ];
        }
    }

    // Expand foreach ($post as $route => $method) patterns with nearby array literals.
    if (preg_match_all(
        '/\$post\s*=\s*\[(.*?)\];\s*.*?foreach\s*\(\s*\$post\s+as\s+\$route\s*=>/s',
        $source,
        $blocks,
        PREG_SET_ORDER
    )) {
        foreach ($blocks as $block) {
            if (preg_match_all('/[\'"]([^\'"]+)[\'"]\s*=>/', $block[1], $keys)) {
                foreach ($keys[1] as $route) {
                    $routes[] = ['method' => 'POST', 'route' => $route];
                    $routes[] = ['method' => 'GET', 'route' => $route];
                }
            }
        }
    }

    $unique = [];
    foreach ($routes as $route) {
        $key = $route['method'] . ' ' . $route['route'];
        $unique[$key] = $route;
    }
    ksort($unique, SORT_STRING);

    return array_values($unique);
}

/**
 * @return list<string>
 */
function listMigrations(string $dir): array
{
    if (!is_dir($dir)) {
        return [];
    }
    $files = [];
    foreach (scandir($dir) ?: [] as $file) {
        if (preg_match('/^\d{12}_.+\.php$/', $file)) {
            $files[] = $file;
        }
    }
    sort($files, SORT_STRING);

    return $files;
}

/**
 * @param array<string, array<string, mixed>> $modules
 */
function renderArchitecture(array $modules): string
{
    $lines = [];
    $lines[] = '# Arquitetura de módulos';
    $lines[] = '';
    $lines[] = '> Gerado por `php scripts/docs.php` a partir dos manifestos `app/Modules/*/module.php` e das rotas referenciadas.';
    $lines[] = '> Não edite manualmente — altere o manifesto/rotas e regenere.';
    $lines[] = '';
    $lines[] = 'Eventos **escutados** vêm da chave `events` do manifesto. Eventos **emitidos** não estão no manifesto; a coluna abaixo segue `docs/ESPECIFICACAO.md` §8.3 e o mapa estável em `scripts/docs.php`.';
    $lines[] = '';
    $lines[] = '## Visão geral';
    $lines[] = '';
    $lines[] = '| Módulo | Versão | Depende de | Flag | Migrations |';
    $lines[] = '|---|---|---|---|---|';
    foreach ($modules as $module) {
        $depends = $module['depends'] === [] ? '—' : implode(', ', $module['depends']);
        $migrations = $module['migrations'] === [] ? '—' : (string) count($module['migrations']);
        $flag = $module['flag'] !== '' ? '`' . $module['flag'] . '`' : '—';
        $lines[] = sprintf(
            '| %s | %s | %s | %s | %s |',
            $module['name'],
            $module['version'],
            $depends,
            $flag,
            $migrations
        );
    }
    $lines[] = '';

    foreach ($modules as $module) {
        $lines[] = '## ' . $module['name'];
        $lines[] = '';
        $lines[] = '- **Versão:** ' . $module['version'];
        $lines[] = '- **Depende de:** ' . ($module['depends'] === [] ? 'nenhum' : implode(', ', $module['depends']));
        $lines[] = '- **Flag:** ' . ($module['flag'] !== '' ? '`' . $module['flag'] . '`' : '—');
        $lines[] = '';

        $lines[] = '### Permissões';
        $lines[] = '';
        if ($module['permissions'] === []) {
            $lines[] = '_Nenhuma declarada._';
        } else {
            $lines[] = '| Chave | Papéis |';
            $lines[] = '|---|---|';
            foreach ($module['permissions'] as $key => $roles) {
                $lines[] = '| `' . $key . '` | ' . implode(', ', $roles) . ' |';
            }
        }
        $lines[] = '';

        $lines[] = '### Rotas';
        $lines[] = '';
        if ($module['routes'] === []) {
            $lines[] = '_Nenhuma rota registrada._';
        } else {
            $lines[] = '| Método | Rota (`/?route=`) |';
            $lines[] = '|---|---|';
            foreach ($module['routes'] as $route) {
                $path = $route['route'] === '' ? '_(home)_' : '`' . $route['route'] . '`';
                $lines[] = '| ' . $route['method'] . ' | ' . $path . ' |';
            }
        }
        $lines[] = '';

        $lines[] = '### Menu';
        $lines[] = '';
        if ($module['menu'] === []) {
            $lines[] = '_Sem itens de menu._';
        } else {
            $lines[] = '| Ordem | Rótulo | Chave i18n | Href | Permissão |';
            $lines[] = '|---:|---|---|---|---|';
            foreach ($module['menu'] as $item) {
                $lines[] = sprintf(
                    '| %d | %s | `%s` | `%s` | %s |',
                    $item['order'],
                    $item['label'] !== '' ? $item['label'] : '—',
                    $item['label_key'],
                    $item['href'],
                    $item['permission'] !== '' ? $item['permission'] : '—'
                );
            }
        }
        $lines[] = '';

        $lines[] = '### Eventos emitidos';
        $lines[] = '';
        if ($module['events_emitted'] === []) {
            $lines[] = '_Nenhum (mapa da especificação)._';
        } else {
            foreach ($module['events_emitted'] as $event) {
                $lines[] = '- `' . $event . '`';
            }
        }
        $lines[] = '';

        $lines[] = '### Eventos escutados';
        $lines[] = '';
        if ($module['events_listened'] === []) {
            $lines[] = '_Nenhum._';
        } else {
            foreach ($module['events_listened'] as $event) {
                $lines[] = '- `' . $event . '`';
            }
        }
        $lines[] = '';

        $lines[] = '### Migrations';
        $lines[] = '';
        if ($module['migrations'] === []) {
            $lines[] = '_Nenhuma neste módulo (histórico pode estar em `database/migrations`)._';
        } else {
            foreach ($module['migrations'] as $file) {
                $lines[] = '- `' . $file . '`';
            }
        }
        $lines[] = '';
    }

    $lines[] = '## Core (`database/migrations`)';
    $lines[] = '';
    $coreDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';
    $coreMigrations = listMigrations($coreDir);
    if ($coreMigrations === []) {
        $lines[] = '_Nenhuma._';
    } else {
        foreach ($coreMigrations as $file) {
            $lines[] = '- `' . $file . '`';
        }
    }
    $lines[] = '';

    return implode("\n", $lines) . "\n";
}

/**
 * @param array<string, array<string, mixed>> $modules
 */
function renderDataModel(
    string $snapshotPath,
    string $coreMigrationsDir,
    string $modulesDir,
    array $modules
): string {
    $tables = [];
    if (is_file($snapshotPath)) {
        $tables = parseCreateTables(file_get_contents($snapshotPath) ?: '');
    }

    // Supplement CREATE TABLE statements found in migrations (e.g. tables not yet in snapshot).
    $migrationSql = collectMigrationSql($coreMigrationsDir, $modulesDir);
    foreach (parseCreateTables($migrationSql) as $name => $ddl) {
        if (!isset($tables[$name])) {
            $tables[$name] = $ddl;
        }
    }

    ksort($tables, SORT_STRING);

    $lines = [];
    $lines[] = '# Modelo de dados';
    $lines[] = '';
    $lines[] = '> Gerado por `php scripts/docs.php` a partir de `database/schema.snapshot.sql` e de `CREATE TABLE` nas migrations.';
    $lines[] = '> Sem senhas, tokens em claro, IPs reais ou dados pessoais. Defaults nominais são substituídos por placeholders.';
    $lines[] = '> Fonte de verdade do schema: migrations (`database/migrations/` e `app/Modules/*/migrations/`).';
    $lines[] = '';
    $lines[] = '## Tabelas';
    $lines[] = '';
    $lines[] = '| Tabela | Colunas | PK | Índices | FKs |';
    $lines[] = '|---|---:|---|---|---|';

    $detailBlocks = [];
    foreach ($tables as $table => $ddl) {
        $parsed = parseTableDdl($table, $ddl);
        $lines[] = sprintf(
            '| `%s` | %d | %s | %s | %s |',
            $table,
            count($parsed['columns']),
            $parsed['pk'] === [] ? '—' : '`' . implode('`, `', $parsed['pk']) . '`',
            $parsed['indexes'] === [] ? '—' : (string) count($parsed['indexes']),
            $parsed['fks'] === [] ? '—' : (string) count($parsed['fks'])
        );

        $block = [];
        $block[] = '### `' . $table . '`';
        $block[] = '';
        $block[] = '| Coluna | Tipo | Nulo | Default | Extra |';
        $block[] = '|---|---|---|---|---|';
        foreach ($parsed['columns'] as $col) {
            $block[] = sprintf(
                '| `%s` | %s | %s | %s | %s |',
                $col['name'],
                $col['type'],
                $col['nullable'] ? 'SIM' : 'NÃO',
                $col['default'] ?? '—',
                $col['extra'] !== '' ? $col['extra'] : '—'
            );
        }
        $block[] = '';
        if ($parsed['indexes'] !== []) {
            $block[] = '**Índices**';
            $block[] = '';
            foreach ($parsed['indexes'] as $index) {
                $block[] = '- `' . $index['name'] . '` (' . $index['type'] . '): `' . implode('`, `', $index['columns']) . '`';
            }
            $block[] = '';
        }
        if ($parsed['fks'] !== []) {
            $block[] = '**Relações (FK)**';
            $block[] = '';
            foreach ($parsed['fks'] as $fk) {
                $block[] = sprintf(
                    '- `%s` → `%s` (`%s`) %s',
                    implode('`, `', $fk['columns']),
                    $fk['ref_table'],
                    implode('`, `', $fk['ref_columns']),
                    $fk['on_delete'] !== '' ? '[' . $fk['on_delete'] . ']' : ''
                );
            }
            $block[] = '';
        }
        $detailBlocks[] = implode("\n", $block);
    }
    $lines[] = '';
    $lines[] = '## Detalhe por tabela';
    $lines[] = '';
    $lines[] = implode("\n", $detailBlocks);

    $lines[] = '## Migrations por origem';
    $lines[] = '';
    $lines[] = '### Core';
    $lines[] = '';
    foreach (listMigrations($coreMigrationsDir) as $file) {
        $lines[] = '- `database/migrations/' . $file . '`';
    }
    $lines[] = '';
    foreach ($modules as $module) {
        if ($module['migrations'] === []) {
            continue;
        }
        $lines[] = '### ' . $module['name'];
        $lines[] = '';
        foreach ($module['migrations'] as $file) {
            $lines[] = '- `app/Modules/' . $module['name'] . '/migrations/' . $file . '`';
        }
        $lines[] = '';
    }

    return implode("\n", $lines) . "\n";
}

function collectMigrationSql(string $coreMigrationsDir, string $modulesDir): string
{
    $chunks = [];
    foreach (listMigrations($coreMigrationsDir) as $file) {
        $chunks[] = file_get_contents($coreMigrationsDir . DIRECTORY_SEPARATOR . $file) ?: '';
    }
    foreach (scandir($modulesDir) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $dir = $modulesDir . DIRECTORY_SEPARATOR . $name . DIRECTORY_SEPARATOR . 'migrations';
        foreach (listMigrations($dir) as $file) {
            $chunks[] = file_get_contents($dir . DIRECTORY_SEPARATOR . $file) ?: '';
        }
    }

    return implode("\n", $chunks);
}

/**
 * @return array<string, string> table => CREATE TABLE body (without trailing ;)
 */
function parseCreateTables(string $sql): array
{
    $tables = [];
    // Strip PHP string escaping so CREATE TABLE inside migration PHP sources still parse.
    $sql = str_replace(["\\'", '\\"'], ["'", '"'], $sql);

    if (!preg_match_all(
        '/CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?([a-zA-Z0-9_]+)`?\s*\((.*?)\)\s*ENGINE/is',
        $sql,
        $matches,
        PREG_SET_ORDER
    )) {
        // also plain CREATE TABLE
    }
    if (preg_match_all(
        '/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([a-zA-Z0-9_]+)`?\s*\((.*?)\)\s*ENGINE/is',
        $sql,
        $matches,
        PREG_SET_ORDER
    )) {
        foreach ($matches as $match) {
            $tables[$match[1]] = $match[2];
        }
    }

    return $tables;
}

/**
 * @return array{
 *   columns: list<array{name:string,type:string,nullable:bool,default:?string,extra:string}>,
 *   pk: list<string>,
 *   indexes: list<array{name:string,type:string,columns:list<string>}>,
 *   fks: list<array{name:string,columns:list<string>,ref_table:string,ref_columns:list<string>,on_delete:string}>
 * }
 */
function parseTableDdl(string $table, string $body): array
{
    $columns = [];
    $pk = [];
    $indexes = [];
    $fks = [];

    $parts = splitDdlParts($body);
    foreach ($parts as $part) {
        $part = trim($part);
        if ($part === '') {
            continue;
        }

        if (preg_match('/^PRIMARY\s+KEY\s*\((.+)\)/i', $part, $m)) {
            $pk = parseColumnList($m[1]);
            continue;
        }
        if (preg_match('/^(?:CONSTRAINT\s+`?([a-zA-Z0-9_]+)`?\s+)?FOREIGN\s+KEY\s*\((.+)\)\s+REFERENCES\s+`?([a-zA-Z0-9_]+)`?\s*\((.+)\)(.*)$/i', $part, $m)) {
            $onDelete = '';
            if (preg_match('/ON\s+DELETE\s+(CASCADE|SET\s+NULL|RESTRICT|NO\s+ACTION)/i', $m[5], $od)) {
                $onDelete = strtoupper(preg_replace('/\s+/', ' ', $od[1]));
            }
            $fks[] = [
                'name' => $m[1] !== '' ? $m[1] : 'fk_' . $table,
                'columns' => parseColumnList($m[2]),
                'ref_table' => $m[3],
                'ref_columns' => parseColumnList($m[4]),
                'on_delete' => $onDelete,
            ];
            continue;
        }
        if (preg_match('/^(UNIQUE\s+KEY|UNIQUE\s+INDEX|KEY|INDEX)\s+`?([a-zA-Z0-9_]+)`?\s*\((.+)\)/i', $part, $m)) {
            $type = stripos($m[1], 'UNIQUE') === 0 ? 'UNIQUE' : 'INDEX';
            $indexes[] = [
                'name' => $m[2],
                'type' => $type,
                'columns' => parseColumnList($m[3]),
            ];
            continue;
        }
        if (preg_match('/^`?([a-zA-Z0-9_]+)`?\s+(.+)$/s', $part, $m)) {
            $name = $m[1];
            $rest = $m[2];
            // Skip leftover constraint keywords mis-detected
            if (preg_match('/^(CONSTRAINT|PRIMARY|FOREIGN|UNIQUE|KEY|INDEX)\b/i', $name)) {
                continue;
            }
            $nullable = !preg_match('/\bNOT\s+NULL\b/i', $rest);
            $extra = '';
            if (preg_match('/\bAUTO_INCREMENT\b/i', $rest)) {
                $extra = 'AUTO_INCREMENT';
            }
            if (preg_match('/\bON\s+UPDATE\s+CURRENT_TIMESTAMP\b/i', $rest)) {
                $extra = trim($extra . ' ON UPDATE CURRENT_TIMESTAMP');
            }
            $default = null;
            if (preg_match('/\bDEFAULT\s+((?:\'(?:\\\\\'|[^\'])*\')|(?:"(?:\\\\"|[^"])*")|(?:NULL)|(?:CURRENT_TIMESTAMP(?:\(\d*\))?)|(?:-?\d+(?:\.\d+)?))/i', $rest, $dm)) {
                $default = sanitizeDefault($dm[1]);
            }
            $type = $rest;
            $type = preg_replace('/\s+CHARACTER\s+SET\s+\w+/i', '', $type) ?? $type;
            $type = preg_replace('/\s+COLLATE\s+\w+/i', '', $type) ?? $type;
            $type = preg_replace('/\s+DEFAULT\s+((?:\'(?:\\\\\'|[^\'])*\')|(?:"(?:\\\\"|[^"])*")|(?:NULL)|(?:CURRENT_TIMESTAMP(?:\(\d*\))?)|(?:-?\d+(?:\.\d+)?))/i', '', $type) ?? $type;
            $type = preg_replace('/\s+NOT\s+NULL/i', '', $type) ?? $type;
            $type = preg_replace('/\s+NULL\b/i', '', $type) ?? $type;
            $type = preg_replace('/\s+AUTO_INCREMENT/i', '', $type) ?? $type;
            $type = preg_replace('/\s+ON\s+UPDATE\s+CURRENT_TIMESTAMP/i', '', $type) ?? $type;
            $type = trim(preg_replace('/\s+/', ' ', $type) ?? $type);

            $columns[] = [
                'name' => $name,
                'type' => $type,
                'nullable' => $nullable,
                'default' => $default,
                'extra' => $extra,
            ];
        }
    }

    if ($pk === []) {
        foreach ($columns as $col) {
            if (stripos($col['extra'], 'AUTO_INCREMENT') !== false) {
                $pk[] = $col['name'];
                break;
            }
        }
    }

    return [
        'columns' => $columns,
        'pk' => $pk,
        'indexes' => $indexes,
        'fks' => $fks,
    ];
}

/**
 * @return list<string>
 */
function splitDdlParts(string $body): array
{
    $parts = [];
    $current = '';
    $depth = 0;
    $inString = false;
    $quote = '';
    $len = strlen($body);
    for ($i = 0; $i < $len; $i++) {
        $ch = $body[$i];
        if ($inString) {
            $current .= $ch;
            if ($ch === $quote && ($i === 0 || $body[$i - 1] !== '\\')) {
                $inString = false;
            }
            continue;
        }
        if ($ch === "'" || $ch === '"') {
            $inString = true;
            $quote = $ch;
            $current .= $ch;
            continue;
        }
        if ($ch === '(') {
            $depth++;
            $current .= $ch;
            continue;
        }
        if ($ch === ')') {
            $depth--;
            $current .= $ch;
            continue;
        }
        if ($ch === ',' && $depth === 0) {
            $parts[] = $current;
            $current = '';
            continue;
        }
        $current .= $ch;
    }
    if (trim($current) !== '') {
        $parts[] = $current;
    }

    return $parts;
}

/**
 * @return list<string>
 */
function parseColumnList(string $list): array
{
    $cols = [];
    foreach (explode(',', $list) as $piece) {
        $piece = trim($piece);
        if (preg_match('/`?([a-zA-Z0-9_]+)`?/', $piece, $m)) {
            $cols[] = $m[1];
        }
    }

    return $cols;
}

function sanitizeDefault(string $raw): string
{
    $trimmed = trim($raw);
    if (strcasecmp($trimmed, 'NULL') === 0) {
        return 'NULL';
    }
    if (preg_match('/^CURRENT_TIMESTAMP/i', $trimmed)) {
        return 'CURRENT_TIMESTAMP';
    }
    if (preg_match('/^-?\d+(\.\d+)?$/', $trimmed)) {
        return $trimmed;
    }
    // Quoted string: redact person names / emails / credentials.
    if (preg_match('/^[\'"](.*)[\'"]$/s', $trimmed, $m)) {
        $value = stripcslashes($m[1]);
        if ($value === '') {
            return "''";
        }
        if (preg_match('/@/', $value) || preg_match('/\s/', $value) || preg_match('/password|secret|token/i', $value)) {
            return '`<redacted>`';
        }
        // Keep short technical defaults (status codes, Yes/No, Repair, etc.)
        return '`' . $value . '`';
    }

    return '`<redacted>`';
}

function writeIfChanged(string $path, string $contents): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Não foi possível criar ' . $dir);
    }
    if (is_file($path)) {
        $current = file_get_contents($path);
        if ($current === $contents) {
            return;
        }
    }
    if (file_put_contents($path, $contents) === false) {
        throw new RuntimeException('Falha ao gravar ' . $path);
    }
}
