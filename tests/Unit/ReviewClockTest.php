<?php

namespace Tests\Unit;

use App\ReviewClock;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class ReviewClockTest extends TestCase
{
    public function test_alert_starts_at_exactly_one_day(): void
    {
        $clock = new ReviewClock;
        $now = CarbonImmutable::parse('2026-01-02 12:00 UTC');
        $this->assertFalse($clock->describe($now->subMinutes(1439), $now)['late']);
        $this->assertTrue($clock->describe($now->subDay(), $now)['late']);
        $this->assertSame('0 мин', $clock->describe($now->addMinute(), $now)['age']);
    }
}
