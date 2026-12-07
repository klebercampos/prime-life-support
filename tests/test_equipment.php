<?php

declare(strict_types=1);

/**
 * Equipamento: código público, lookup, revogação, duplicidade, etiquetas e migração.
 *
 * Usage: php tests/test_equipment.php
 */

$root = dirname(__DIR__);
require_once $root . '/src/bootstrap.php';
require_once $root . '/config/database.php';

use App\Core\Format;
use App\Core\Kernel;
use App\Core\Settings;
use App\Modules\Equipment\Controllers\OpenController;
use App\Modules\Equipment\Repositories\EquipmentRepository;
use App\Modules\Equipment\Services\EquipmentDuplicates;
use App\Modules\Equipment\Services\EquipmentHistory;
use App\Modules\Equipment\Services\EquipmentImporter;
use App\Modules\Equipment\Services\EquipmentPublic;
use App\Modules\Equipment\Services\EquipmentRegistry;
use App\Modules\Equipment\Services\LabelSheet;
use App\Modules\Equipment\Services\PublicCode;
use App\Modules\Equipment\Services\Qr\QrCode;
use App\Modules\Equipment\Services\QrPrefill;
use App\Modules\Rma\Repositories\Rma;
use App\Modules\Tickets\Services\TicketEquipmentQuery;

$passed = 0;
$failed = 0;
$errors = [];

function assertTrue(bool $condition, string $label): void
{
    global $passed, $failed, $errors;
    if ($condition) {
        echo "[PASS] {$label}\n";
        $passed++;
        return;
    }
    echo "[FAIL] {$label}\n";
    $failed++;
    $errors[] = $label;
}

function section(string $title): void
{
    echo "\n=== {$title} ===\n";
}

function capture_open(OpenController $open): string
{
    ob_start();
    try {
        $open->show();
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }

    return (string) ob_get_clean();
}

ob_start();
$_COOKIE['pls_lang'] = 'pt-BR';
Format::$localeOverride = 'pt-BR';
Format::$timezoneOverride = new DateTimeZone('America/Sao_Paulo');

$pdo = db();
$kernel = Kernel::boot($root);
$config = $kernel->container->get('config');

section('Código público e QR local');

$generate = new ReflectionMethod(PublicCode::class, 'generate');
assertTrue($generate->getNumberOfParameters() === 0, 'PublicCode::generate não recebe a série');
$publicLines = file($generate->getFileName());
$publicBody = implode('', array_slice($publicLines, $generate->getStartLine() - 1, $generate->getEndLine() - $generate->getStartLine() + 1));
assertTrue(!str_contains(strtolower($publicBody), 'serial'), 'O corpo de generate não usa a série');

$codes = [];
for ($i = 0; $i < 8; $i++) {
    $codes[] = PublicCode::generate();
}
assertTrue(count(array_unique($codes)) === 8, 'Códigos gerados são distintos');
$charsetOk = true;
foreach ($codes as $code) {
    if (strlen($code) < 12 || !PublicCode::isWellFormed($code)) {
        $charsetOk = false;
    }
}
assertTrue($charsetOk, 'Código tem pelo menos 12 caracteres URL-safe');

$words = QrCode::dataCodewords('A');
assertTrue(
    array_slice($words, 0, 5) === [0x40, 0x14, 0x10, 0xEC, 0x11] && count($words) === 16,
    'Codewords de "A" seguem o modo byte, versão 1'
);
$modules = QrCode::modules('A');
assertTrue(count($modules) === 21 && $modules[0][0] === true && $modules[1][1] === false, 'Finder da versão 1 está no canto');
assertTrue(QrCode::consistent('A') && QrCode::eccIsValid('A'), 'Leitura e correção de "A" fecham');
$sampleUrl = 'http://prime-support.test/abrir?e=AbCdEfGhIjKlMnOp';
assertTrue(QrCode::consistent($sampleUrl) && QrCode::eccIsValid($sampleUrl), 'QR de uma URL local fecha');
assertTrue(str_starts_with(QrCode::png('A'), "\x89PNG\r\n\x1a\n"), 'PNG local começa com a assinatura PNG');

$external = false;
$scanner = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/app/Modules/Equipment'));
foreach ($scanner as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $text = strtolower((string) file_get_contents($file->getPathname()));
    if (str_contains($text, 'qrserver') || str_contains($text, 'chart.googleapis') || str_contains($text, 'api.qr') || str_contains($text, 'goqr.me')) {
        $external = true;
    }
}
assertTrue(!$external, 'O módulo não chama gerador de QR externo');

$flag = new QrPrefill($config);
$env = strtolower((string) ($config['app']['env'] ?? 'local'));
$expectedDefault = !in_array($env, ['production', 'prod'], true);
assertTrue($flag->defaultOn() === $expectedDefault, 'feature.qr_prefill liga por padrão fora de produção');

section('Dados');

$token = 'ZXQ7K9';
$serial = 'BY-' . $token . '123456';
$protocol = 'EQP-' . $token . '-OPEN';
$productName = 'Sensor ' . $token;
$email = 'equip-fixture@example.test';
$issue = 'Relato interno ' . $token;

$table = $pdo->query("SHOW TABLES LIKE 'equipment'")->fetchColumn();
if ($table === false) {
    assertTrue(false, 'Tabela equipment existe (rode php scripts/migrate.php up)');
} else {
    $pdo->beginTransaction();
    try {
        $repo = new EquipmentRepository($pdo);
        $public = new EquipmentPublic($pdo);
        $registry = new EquipmentRegistry($pdo);
        $duplicates = new EquipmentDuplicates($pdo);
        $tickets = new TicketEquipmentQuery($pdo);

        $equipmentId = $repo->insert([
            'serial_number' => $serial,
            'model' => 'M-' . $token,
            'item_number' => 'IT-' . $token,
            'product_name' => $productName,
            'brand' => 'Prime',
            'purchase_origin' => 'direct',
        ]);
        $row = $repo->find($equipmentId);
        $code = (string) ($row['public_code'] ?? '');
        assertTrue(
            $row !== null && (int) ($row['organization_id'] ?? 0) === 0 && $code !== $serial && PublicCode::isWellFormed($code),
            'Novo equipamento nasce sem organização e com código que não é a série'
        );

        $lookup = $public->lookup($code);
        assertTrue(
            array_keys($lookup) === ['ok', 'product_name', 'brand', 'model', 'item_number', 'serial_number']
            && $lookup['ok'] === true
            && $lookup['product_name'] === $productName
            && $lookup['serial_number'] === $serial,
            'Lookup público devolve só os campos do equipamento'
        );
        $encodedLookup = json_encode($lookup, JSON_UNESCAPED_UNICODE);
        assertTrue(
            is_string($encodedLookup)
            && !str_contains($encodedLookup, 'organization')
            && !str_contains($encodedLookup, 'protocol')
            && !str_contains($encodedLookup, 'history'),
            'Lookup não carrega organização, protocolo nem histórico'
        );

        $pdo->prepare(
            'INSERT INTO customers (company_name, contact_person, email, phone, address, city, state, zip_code)
             VALUES (:company, :contact, :email, :phone, :address, :city, :state, :zip)'
        )->execute([
            'company' => 'Fixture ' . $token,
            'contact' => 'Contato Fixture',
            'email' => $email,
            'phone' => '5550100',
            'address' => 'Rua Fixture 1',
            'city' => 'Cidade',
            'state' => 'ST',
            'zip' => '00000',
        ]);
        $customerId = (int) $pdo->lastInsertId();
        $pdo->prepare(
            'INSERT INTO products (customer_id, product_name, brand, model, serial_number, purchase_origin, equipment_id)
             VALUES (:customer, :product, :brand, :model, :serial, :origin, :equipment)'
        )->execute([
            'customer' => $customerId,
            'product' => $productName,
            'brand' => 'Prime',
            'model' => 'M-' . $token,
            'serial' => $serial,
            'origin' => 'direct',
            'equipment' => $equipmentId,
        ]);
        $productId = (int) $pdo->lastInsertId();

        $insertTicket = $pdo->prepare(
            'INSERT INTO tickets (protocol, customer_id, product_id, issue_description, status, status_code, equipment_id, created_at)
             VALUES (:protocol, :customer, :product, :issue, :status, :code, :equipment, :created)'
        );
        $insertTicket->execute([
            'protocol' => $protocol,
            'customer' => $customerId,
            'product' => $productId,
            'issue' => $issue,
            'status' => 'Aberto',
            'code' => 'open',
            'equipment' => $equipmentId,
            'created' => '2026-03-15 15:04:00',
        ]);
        $openTicketId = (int) $pdo->lastInsertId();
        $insertTicket->execute([
            'protocol' => 'EQP-' . $token . '-CLOSED',
            'customer' => $customerId,
            'product' => $productId,
            'issue' => $issue,
            'status' => 'Concluído',
            'code' => 'closed',
            'equipment' => $equipmentId,
            'created' => '2026-03-15 15:05:00',
        ]);
        $insertTicket->execute([
            'protocol' => 'EQP-' . $token . '-UNVER',
            'customer' => $customerId,
            'product' => $productId,
            'issue' => $issue,
            'status' => 'Aberto',
            'code' => 'unverified',
            'equipment' => $equipmentId,
            'created' => '2026-03-15 15:06:00',
        ]);

        $open = $duplicates->hasOpenTicket($equipmentId);
        $openJson = json_encode($open);
        assertTrue(
            array_keys($open) === ['exists', 'count']
            && $open['exists'] === true
            && $open['count'] === 1
            && is_string($openJson)
            && !str_contains($openJson, $protocol)
            && !str_contains($openJson, $email),
            'Duplicidade informa só existência e quantidade'
        );

        $insertTicket->execute([
            'protocol' => 'EQP-' . $token . '-NEXT',
            'customer' => $customerId,
            'product' => $productId,
            'issue' => $issue,
            'status' => 'Aberto',
            'code' => 'open',
            'equipment' => $equipmentId,
            'created' => '2026-03-16 15:04:00',
        ]);
        $nextTicketId = (int) $pdo->lastInsertId();
        $tickets->markDuplicate($nextTicketId, $equipmentId);
        $marked = $pdo->prepare('SELECT possible_duplicate_of FROM tickets WHERE id = :id');
        $marked->execute(['id' => $nextTicketId]);
        $again = $duplicates->hasOpenTicket($equipmentId);
        assertTrue(
            (int) $marked->fetchColumn() === $openTicketId && $again['count'] === 2,
            'Novo chamado aponta o aberto mais antigo e ignora encerrado e não verificado'
        );

        $found = $repo->searchSerial($token);
        $foundSerials = array_map(static fn (array $item): string => (string) $item['serial_number'], $found);
        assertTrue(in_array($serial, $foundSerials, true), 'Busca parcial encontra a série completa');
        $suggestKeys = $found === [] ? [] : array_keys($found[0]);
        sort($suggestKeys);
        assertTrue(
            $suggestKeys === ['brand', 'id', 'item_number', 'model', 'product_name', 'serial_number'],
            'Sugestão não traz protocolo nem solicitante'
        );

        $rmaId = (new Rma($pdo))->create([
            'rma_number' => 'R' . $token,
            'ticket_id' => $openTicketId,
            'date_issued' => '2026-03-20',
            'reason_code' => 5,
            'action_required' => 'Replace',
            'status' => 'in_transit',
        ]);
        $copied = $pdo->prepare('SELECT equipment_id FROM rma_records WHERE id = :id');
        $copied->execute(['id' => $rmaId]);
        assertTrue((int) $copied->fetchColumn() === $equipmentId, 'RMA novo copia o equipamento do chamado');

        $history = (new EquipmentHistory($pdo))->present($equipmentId);
        $rmaItem = null;
        $ticketItem = null;
        foreach ($history['items'] ?? [] as $item) {
            if (($item['kind'] ?? '') === 'rma') {
                $rmaItem = $item;
            }
            if (($item['kind'] ?? '') === 'ticket' && ($item['protocol'] ?? '') === $protocol) {
                $ticketItem = $item;
            }
        }
        $line = $rmaItem === null ? '' : (new EquipmentHistory($pdo))->lineLabel($rmaItem);
        $state = (string) ($history['state_key'] ?? '');
        $historyJson = json_encode($history, JSON_UNESCAPED_UNICODE);
        assertTrue(
            $rmaItem !== null
            && str_contains($line, 'Substituir')
            && str_contains($line, 'Em trânsito')
            && !str_contains($line, 'Replace')
            && !str_contains($line, 'issued')
            && $state === 'equipment.state.rma.in_transit'
            && __($state) === 'RMA em trânsito'
            && $ticketItem !== null
            && format_date((string) $ticketItem['at']) === '15/03/2026 12:04'
            && is_string($historyJson)
            && !str_contains($historyJson, $email)
            && !str_contains($historyJson, $issue),
            'Histórico traduz RMA, data e estado, sem e-mail nem relato'
        );

        $sheet = new LabelSheet($config);
        $pdf = $sheet->render([
            ['product_name' => $productName, 'model' => 'M-' . $token, 'public_code' => $code],
            ['product_name' => 'Segundo ' . $token, 'model' => 'M2', 'public_code' => $codes[0]],
        ]);
        assertTrue(
            str_starts_with($pdf, '%PDF')
            && str_contains($pdf, $productName)
            && str_contains($pdf, 'Segundo ' . $token)
            && str_contains($pdf, $code)
            && str_contains($pdf, $codes[0])
            && !str_contains($pdf, $serial)
            && !str_contains($pdf, 'qrserver')
            && !str_contains($pdf, 'chart.googleapis'),
            'PDF traz nome e código curto, sem a série e sem serviço externo'
        );

        $registry->revoke($equipmentId, null, null, null);
        $revoked = $public->lookup($code);
        $unknown = $public->lookup('ZZZZZZZZZZZZ');
        assertTrue($revoked === ['ok' => false] && $revoked === $unknown, 'Código revogado responde como código desconhecido');
        $registry->regenerate($equipmentId, null, null, null);
        $fresh = $repo->find($equipmentId);
        $newCode = (string) ($fresh['public_code'] ?? '');
        assertTrue(
            $public->lookup($code) === ['ok' => false]
            && $public->lookup($newCode)['ok'] === true
            && $newCode !== $code,
            'Código regenerado deixa de funcionar na hora e o novo resolve'
        );
        $audit = $pdo->prepare(
            'SELECT action, before_summary, after_summary
             FROM audit_log
             WHERE entity_type = :type AND entity_id = :id
             ORDER BY id ASC'
        );
        $audit->execute(['type' => 'equipment', 'id' => (string) $equipmentId]);
        $actions = [];
        $summaries = '';
        foreach ($audit->fetchAll() as $entry) {
            $actions[] = (string) $entry['action'];
            $summaries .= (string) $entry['before_summary'] . (string) $entry['after_summary'];
        }
        assertTrue(
            in_array('equipment.public_code_revoked', $actions, true)
            && in_array('equipment.public_code_regenerated', $actions, true)
            && !str_contains($summaries, $code)
            && !str_contains($summaries, $newCode)
            && !str_contains($summaries, $serial),
            'Auditoria registra revogar e regenerar sem o código nem a série'
        );

        $pdo->exec("INSERT INTO organizations (name, type) VALUES ('Fixture Org {$token}', 'distributor')");
        $orgId = (int) $pdo->lastInsertId();
        assertTrue($registry->assignOrganization($equipmentId, $orgId, null, null, null), 'Equipe vincula uma organização cadastrada');
        $linked = $repo->find($equipmentId);
        assertTrue((int) ($linked['organization_id'] ?? 0) === $orgId, 'O vínculo manual grava a organização');

        $importProduct = $pdo->prepare(
            'INSERT INTO products (customer_id, product_name, brand, model, item_number, serial_number, purchase_origin)
             VALUES (:customer, :product, :brand, :model, :item, :serial, :origin)'
        );
        $sameSerial = 'SAME-' . $token;
        $splitSerial = 'SPLIT-' . $token;
        $importProduct->execute([
            'customer' => $customerId, 'product' => 'Kit ' . $token, 'brand' => 'Prime', 'model' => 'A1',
            'item' => 'I1', 'serial' => $sameSerial, 'origin' => 'direct',
        ]);
        $sameA = (int) $pdo->lastInsertId();
        $importProduct->execute([
            'customer' => $customerId, 'product' => 'Kit ' . $token, 'brand' => 'Prime', 'model' => 'A1',
            'item' => 'I1', 'serial' => $sameSerial, 'origin' => 'direct',
        ]);
        $sameB = (int) $pdo->lastInsertId();
        $importProduct->execute([
            'customer' => $customerId, 'product' => 'Kit ' . $token, 'brand' => 'Prime', 'model' => 'A1',
            'item' => 'I1', 'serial' => $splitSerial, 'origin' => 'direct',
        ]);
        $splitA = (int) $pdo->lastInsertId();
        $importProduct->execute([
            'customer' => $customerId, 'product' => 'Kit ' . $token, 'brand' => 'Prime', 'model' => 'B2',
            'item' => 'I1', 'serial' => $splitSerial, 'origin' => 'direct',
        ]);
        $splitB = (int) $pdo->lastInsertId();
        $importProduct->execute([
            'customer' => $customerId, 'product' => 'Sem serie ' . $token, 'brand' => 'Prime', 'model' => 'C3',
            'item' => 'I9', 'serial' => '', 'origin' => 'direct',
        ]);
        $missingId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO tickets (protocol, customer_id, product_id, issue_description, status, status_code)
             VALUES (:protocol, :customer, :product, :issue, :status, :code)'
        )->execute([
            'protocol' => 'EQP-' . $token . '-IMP-A',
            'customer' => $customerId,
            'product' => $sameA,
            'issue' => 'import a',
            'status' => 'Aberto',
            'code' => 'open',
        ]);
        $importTicket = (int) $pdo->lastInsertId();
        $pdo->prepare(
            'INSERT INTO rma_records (rma_number, ticket_id, date_issued, reason_code, action_required, status)
             VALUES (:number, :ticket, :issued, 5, :action, :status)'
        )->execute([
            'number' => 'IMP' . $token,
            'ticket' => $importTicket,
            'issued' => '2026-04-01',
            'action' => 'Repair',
            'status' => 'issued',
        ]);
        $importRma = (int) $pdo->lastInsertId();

        (new EquipmentImporter($pdo))->import();

        $sameIds = $pdo->prepare('SELECT DISTINCT equipment_id FROM products WHERE id IN (:a, :b)');
        $sameIds->execute(['a' => $sameA, 'b' => $sameB]);
        $merged = $sameIds->fetchAll(PDO::FETCH_COLUMN);
        $splitIds = $pdo->query(
            'SELECT equipment_id FROM products WHERE id IN (' . $splitA . ',' . $splitB . ') ORDER BY id ASC'
        )->fetchAll(PDO::FETCH_COLUMN);
        $missingEquip = $pdo->prepare('SELECT equipment_id, serial_number FROM products WHERE id = :id');
        $missingEquip->execute(['id' => $missingId]);
        $missingRow = $missingEquip->fetch();
        $keptSerial = $pdo->prepare('SELECT serial_number FROM products WHERE id = :id');
        $keptSerial->execute(['id' => $sameA]);
        $orgs = $pdo->query(
            'SELECT organization_id FROM equipment WHERE serial_number IN (' . $pdo->quote($sameSerial) . ',' . $pdo->quote($splitSerial) . ')'
        )->fetchAll(PDO::FETCH_COLUMN);
        $codesOfImport = $pdo->query(
            'SELECT public_code, serial_number FROM equipment WHERE serial_number IN (' . $pdo->quote($sameSerial) . ',' . $pdo->quote($splitSerial) . ')'
        )->fetchAll();
        $codesDistinct = [];
        $codesSafe = true;
        foreach ($codesOfImport as $imported) {
            $publicCode = (string) $imported['public_code'];
            $codesDistinct[$publicCode] = true;
            if (!PublicCode::isWellFormed($publicCode) || $publicCode === (string) $imported['serial_number']) {
                $codesSafe = false;
            }
        }
        $conflict = $pdo->prepare(
            'SELECT detail FROM equipment_import_conflicts WHERE serial_number = :serial AND conflict_type = :type LIMIT 1'
        );
        $conflict->execute(['serial' => $splitSerial, 'type' => 'duplicate_serial']);
        $conflictDetail = (string) $conflict->fetchColumn();
        $missingConflict = $pdo->prepare(
            'SELECT COUNT(*) FROM equipment_import_conflicts WHERE product_id = :product AND conflict_type = :type'
        );
        $missingConflict->execute(['product' => $missingId, 'type' => 'missing_serial']);
        $linkedTicket = $pdo->prepare('SELECT equipment_id FROM tickets WHERE id = :id');
        $linkedTicket->execute(['id' => $importTicket]);
        $linkedRma = $pdo->prepare('SELECT equipment_id FROM rma_records WHERE id = :id');
        $linkedRma->execute(['id' => $importRma]);
        $ticketEquipment = (int) $linkedTicket->fetchColumn();
        assertTrue(
            count($merged) === 1
            && (int) $merged[0] > 0
            && count(array_unique(array_map('intval', $splitIds))) === 2
            && $conflictDetail === 'model'
            && (int) $missingConflict->fetchColumn() === 1
            && is_array($missingRow)
            && (string) $missingRow['serial_number'] === ''
            && (int) $missingRow['equipment_id'] > 0
            && (string) $keptSerial->fetchColumn() === $sameSerial
            && $orgs !== []
            && array_filter($orgs, static fn ($org): bool => $org !== null) === []
            && count($codesDistinct) === 3
            && $codesSafe
            && $ticketEquipment > 0
            && (int) $linkedRma->fetchColumn() === $ticketEquipment,
            'Importação une série idêntica, separa conflito, preserva série vazia e liga chamado e RMA'
        );

        $pdo->prepare('DELETE FROM settings WHERE `key` = :k')->execute(['k' => QrPrefill::KEY]);
        assertTrue((new QrPrefill($config))->enabled() === $expectedDefault, 'Sem valor gravado, a flag usa o padrão do ambiente');

        $_GET['e'] = $newCode;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
        $_SERVER['REQUEST_METHOD'] = 'GET';
        http_response_code(200);
        $html = capture_open(new OpenController($pdo, $config));
        assertTrue(
            str_contains($html, $productName)
            && str_contains($html, 'Já existe um chamado em aberto')
            && !str_contains($html, $protocol)
            && !str_contains($html, $email)
            && !str_contains($html, $issue),
            'Formulário público vem preenchido, sem protocolo, solicitante ou relato'
        );

        $_GET['e'] = $code;
        http_response_code(200);
        $revokedHtml = capture_open(new OpenController($pdo, $config));
        $_GET['e'] = 'ZZZZZZZZZZZZ';
        http_response_code(200);
        $unknownHtml = capture_open(new OpenController($pdo, $config));
        assertTrue(
            str_contains($revokedHtml, 'Não foi possível localizar o equipamento.')
            && str_contains($unknownHtml, 'Não foi possível localizar o equipamento.')
            && !str_contains($revokedHtml, $serial)
            && !str_contains($revokedHtml, $productName)
            && !str_contains($unknownHtml, $serial),
            'Código revogado ou inválido mostra a mesma resposta genérica'
        );

        Settings::set('equipment.lookup_max_per_hour', '1');
        $_GET['e'] = $newCode;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.11';
        http_response_code(200);
        capture_open(new OpenController($pdo, $config));
        http_response_code(200);
        $limitedHtml = capture_open(new OpenController($pdo, $config));
        assertTrue(
            http_response_code() === 429
            && str_contains($limitedHtml, 'Muitas tentativas')
            && !str_contains($limitedHtml, $serial)
            && !str_contains($limitedHtml, $productName),
            'Acima do limite a rota responde 429 sem dados do equipamento'
        );
    } catch (Throwable $e) {
        assertTrue(false, 'Exceção nos dados: ' . $e->getMessage());
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}

section('Resultado');
echo "Passed: {$passed}\n";
echo "Failed: {$failed}\n";
if ($failed > 0) {
    foreach ($errors as $err) {
        echo " - {$err}\n";
    }
    echo "\nEQUIPMENT: FALHOU\n";
    ob_end_flush();
    exit(1);
}
echo "\nEQUIPMENT: OK\n";
ob_end_flush();
exit(0);
