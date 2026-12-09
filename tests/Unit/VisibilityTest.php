<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Helpers\Visibility;
use PHPUnit\Framework\TestCase;

final class VisibilityTest extends TestCase
{
    public function testOnlyInternalAndAllAreCanonical(): void
    {
        $this->assertSame(Visibility::INTERNAL, Visibility::normalize('internal'));
        $this->assertSame(Visibility::EVERYONE, Visibility::normalize('all'));
        $this->assertSame(Visibility::EVERYONE, Visibility::normalize('DISTRIBUTOR'));
        $this->assertSame(Visibility::INTERNAL, Visibility::normalize('PRIVATE_INTERNAL'));
    }

    public function testPrimeSeesInternalAndAll(): void
    {
        $allowed = Visibility::allowedForViewer('prime');
        $this->assertContains(Visibility::INTERNAL, $allowed);
        $this->assertContains(Visibility::EVERYONE, $allowed);
    }

    public function testExternalViewersDoNotSeeInternal(): void
    {
        foreach (['distributor', 'end_customer'] as $viewer) {
            $allowed = Visibility::allowedForViewer($viewer);
            $this->assertNotContains(Visibility::INTERNAL, $allowed);
            $this->assertContains(Visibility::EVERYONE, $allowed);
        }
    }
}
