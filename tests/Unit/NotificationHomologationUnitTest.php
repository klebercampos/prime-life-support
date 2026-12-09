<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Notifications\Services\NotificationService;
use PHPUnit\Framework\TestCase;

final class NotificationHomologationUnitTest extends TestCase
{
    public function testMaskEmailHidesLocalPart(): void
    {
        $masked = NotificationService::maskEmail('qa.tester@example.test');
        $this->assertStringContainsString('@example.test', $masked);
        $this->assertStringContainsString('*', $masked);
        $this->assertStringStartsWith('qa', $masked);
        $this->assertStringNotContainsString('tester', $masked);
    }
}
