<?php

namespace Tests\Unit;

use App\Support\DatePresentation;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DatePresentationTest extends TestCase
{
    #[Test]
    public function it_formats_valid_iso_dates_without_reinterpreting_day_and_month(): void
    {
        $this->assertSame('30/10/2026', DatePresentation::fromIsoString('2026-10-30'));
        $this->assertSame('30/10/2026', DatePresentation::fromIsoString('2026/10/30'));
        $this->assertSame('29/02/2028', DatePresentation::fromIsoString('2028-02-29'));
        $this->assertSame('30/10/2026 14:35', DatePresentation::fromIsoString('2026-10-30 14:35:00'));
    }

    #[Test]
    public function it_refuses_invalid_calendar_dates(): void
    {
        $this->assertNull(DatePresentation::fromIsoString('2026-02-29'));
        $this->assertNull(DatePresentation::fromIsoString('30/10/2026'));
    }
}
