<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Infrastructure\CallPacer;
use App\Tests\Support\SleepingClock;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The pacer waits on its clock: SleepingClock moves on instead of sleeping, and keeps every wait. */
final class CallPacerTest extends TestCase
{
    #[Test]
    public function the_first_call_goes_at_once(): void
    {
        $clock = new SleepingClock('2026-12-19T10:00:00+00:00');

        self::assertFalse(new CallPacer($clock, 1000)->pace(), 'it did not wait');

        self::assertSame([], $clock->slept);
    }

    #[Test]
    public function a_next_call_waits_for_the_rest_of_the_interval_after_the_last_one(): void
    {
        $clock = new SleepingClock('2026-12-19T10:00:00+00:00');
        $pacer = new CallPacer($clock, 1000);
        $pacer->pace();
        $clock->sleep(0.3); // the call itself
        $clock->slept = [];

        self::assertTrue($pacer->pace(), 'it waited');

        self::assertEqualsWithDelta([0.7], $clock->slept, 0.000001);
        self::assertSame('2026-12-19 10:00:01.000000', $clock->now()->format('Y-m-d H:i:s.u'));

        $pacer->pace();
        self::assertEqualsWithDelta([0.7, 1.0], $clock->slept, 0.000001, 'counted from when the last call went');
    }

    #[Test]
    public function a_call_after_the_interval_goes_at_once(): void
    {
        $clock = new SleepingClock('2026-12-19T10:00:00+00:00');
        $pacer = new CallPacer($clock, 1000);
        $pacer->pace();
        $clock->sleep(1.0);
        $clock->slept = [];

        self::assertFalse($pacer->pace(), 'exactly the interval later');
        $clock->sleep(1.5);
        self::assertFalse($pacer->pace());

        self::assertSame([1.5], $clock->slept, 'only the call itself');
    }

    #[Test]
    public function without_an_interval_no_call_waits(): void
    {
        $clock = new SleepingClock('2026-12-19T10:00:00+00:00');
        $pacer = new CallPacer($clock, 0);

        $pacer->pace();
        $pacer->pace();

        self::assertSame([], $clock->slept);
    }
}
