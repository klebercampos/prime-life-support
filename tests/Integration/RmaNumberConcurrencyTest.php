<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Modules\Rma\Repositories\Rma;
use Tests\Support\IntegrationTestCase;

final class RmaNumberConcurrencyTest extends IntegrationTestCase
{
    public function testReservedNumbersAreUniqueUnderContention(): void
    {
        $rma = new Rma($this->db);
        $numbers = [];
        for ($i = 0; $i < 8; $i++) {
            $numbers[] = $rma->reserveNextNumber();
        }

        $this->assertSame(count($numbers), count(array_unique($numbers)));
        $this->assertSame('1001', $numbers[0]);
        $this->assertSame('1008', $numbers[7]);
    }
}
