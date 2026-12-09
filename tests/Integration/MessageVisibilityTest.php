<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Helpers\Visibility;
use Tests\Support\IntegrationTestCase;

final class MessageVisibilityTest extends IntegrationTestCase
{
    public function testVisibilityFilterForRecipients(): void
    {
        $prime = Visibility::allowedForViewer('prime');
        $customer = Visibility::allowedForViewer('end_customer');
        $this->assertContains(Visibility::INTERNAL, $prime);
        $this->assertContains(Visibility::EVERYONE, $prime);
        $this->assertNotContains(Visibility::INTERNAL, $customer);
        $this->assertContains(Visibility::EVERYONE, $customer);

        $variants = Visibility::expandStored([Visibility::INTERNAL]);
        $this->assertContains('internal', $variants);
        $this->assertContains('PRIVATE_INTERNAL', $variants);
    }
}
