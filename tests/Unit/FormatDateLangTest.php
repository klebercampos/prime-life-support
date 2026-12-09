<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Format;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class FormatDateLangTest extends TestCase
{
    protected function tearDown(): void
    {
        Format::$localeOverride = null;
        Format::$timezoneOverride = null;
        Format::$now = null;
        parent::tearDown();
    }

    public function testPtBrDatetimeUsesDayMonthYear24h(): void
    {
        Format::$localeOverride = 'pt-BR';
        Format::$timezoneOverride = new DateTimeZone('UTC');
        $this->assertSame('08/12/2026 15:30', Format::date('2026-12-08 15:30:00', 'datetime'));
        $this->assertSame('08/12/2026', Format::date('2026-12-08', 'date'));
    }

    public function testEnUsDatetimeUsesMonthDayYear12h(): void
    {
        Format::$localeOverride = 'en-US';
        Format::$timezoneOverride = new DateTimeZone('UTC');
        $this->assertSame('12/08/2026 03:30 PM', Format::date('2026-12-08 15:30:00', 'datetime'));
        $this->assertSame('12/08/2026', Format::date('2026-12-08', 'date'));
    }

    public function testTimezoneConversionFromUtc(): void
    {
        Format::$localeOverride = 'pt-BR';
        Format::$timezoneOverride = new DateTimeZone('America/Sao_Paulo');
        // 15:30 UTC → 12:30 in São Paulo (UTC-3, no DST in Dec 2026).
        $this->assertSame('08/12/2026 12:30', Format::date('2026-12-08 15:30:00', 'datetime'));
    }
}
