<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Equipment\Repositories\EquipmentRepository;
use App\Modules\Equipment\Services\EquipmentPublic;
use App\Modules\Equipment\Services\EquipmentRegistry;
use App\Modules\Equipment\Services\LabelSheet;
use App\Modules\Equipment\Services\PublicCode;
use Tests\Support\IntegrationTestCase;

final class EquipmentQrTest extends IntegrationTestCase
{
    public function testLookupDoesNotLeakHistoryAndHonoursRevocation(): void
    {
        $repo = new EquipmentRepository($this->db);
        $id = $repo->insert([
            'product_name' => 'QA Scope',
            'brand' => 'Prime',
            'model' => 'QR-1',
            'item_number' => 'IT-1',
            'serial_number' => 'QR-SN-ABCDEF',
        ]);
        $row = $repo->find($id);
        $this->assertNotNull($row);
        $code = (string) $row['public_code'];

        $public = new EquipmentPublic($this->db);
        $hit = $public->lookup($code);
        $this->assertTrue($hit['ok']);
        $this->assertSame(
            ['ok', 'product_name', 'brand', 'model', 'item_number', 'serial_number'],
            array_keys($hit)
        );
        $this->assertArrayNotHasKey('organization_id', $hit);
        $this->assertArrayNotHasKey('history', $hit);
        $this->assertArrayNotHasKey('ticket_id', $hit);

        (new EquipmentRegistry($this->db))->revoke($id, null, 'qa.admin@example.test', '127.0.0.1');
        $miss = $public->lookup($code);
        $this->assertFalse($miss['ok']);

        $partial = $repo->searchSerial('SN-ABC', 8);
        $this->assertNotSame([], $partial);
        $this->assertStringContainsString('ABCDEF', (string) ($partial[0]['serial_number'] ?? ''));
    }

    public function testLabelSheetProducesPdf(): void
    {
        $config = require $this->root . '/config/config.php';
        $pdf = (new LabelSheet($config))->render([
            [
                'product_name' => 'QA Label Device',
                'model' => 'L-1',
                'public_code' => PublicCode::generate(),
            ],
        ]);
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThan(100, strlen($pdf));
    }
}
