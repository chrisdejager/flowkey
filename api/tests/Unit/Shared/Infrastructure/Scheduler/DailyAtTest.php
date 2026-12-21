<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Scheduler;

use App\Shared\Infrastructure\Scheduler\DailyAt;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A scheduled task's time of day on a zone's clock: 04:00 in Helsinki stays 04:00 there through daylight saving time. */
final class DailyAtTest extends TestCase
{
    #[Test]
    #[DataProvider('nextRuns')]
    public function the_next_run_is_the_next_time_of_day_on_the_zones_clock(string $after, string $next): void
    {
        $trigger = new DailyAt('04:00', new \DateTimeZone('Europe/Helsinki'));

        self::assertSame($next, $trigger->getNextRunDate(new \DateTimeImmutable($after))->format(\DATE_ATOM));
    }

    /** @return iterable<string, array{string, string}> */
    public static function nextRuns(): iterable
    {
        yield 'later the same day' => ['2026-12-21T00:30:00+00:00', '2026-12-21T04:00:00+02:00'];
        yield 'strictly after a run' => ['2026-12-21T02:00:00+00:00', '2026-12-22T04:00:00+02:00'];
        yield 'the next day' => ['2026-12-21T12:00:00+00:00', '2026-12-22T04:00:00+02:00'];
        yield 'summer time' => ['2026-07-01T12:00:00+00:00', '2026-07-02T04:00:00+03:00'];
        yield 'the night summer time starts' => ['2026-03-28T12:00:00+00:00', '2026-03-29T04:00:00+03:00'];
        yield 'the night summer time ends' => ['2026-10-24T12:00:00+00:00', '2026-10-25T04:00:00+02:00'];
        yield 'from another zone' => ['2026-12-21T05:30:00+03:00', '2026-12-22T04:00:00+02:00'];
    }

    #[Test]
    public function it_runs_at_a_minute_too(): void
    {
        $trigger = new DailyAt('23:59', new \DateTimeZone('UTC'));

        self::assertSame('2026-12-21T23:59:00+00:00', $trigger->getNextRunDate(new \DateTimeImmutable('2026-12-21T23:58:59+00:00'))->format(\DATE_ATOM));
        self::assertSame('every day at 23:59 UTC', (string) $trigger);
    }

    #[Test]
    #[DataProvider('badTimes')]
    public function a_time_that_is_not_hh_mm_is_refused(string $time): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(\sprintf('A time of day is HH:MM, from 00:00 to 23:59, not "%s".', $time)));

        new DailyAt($time, new \DateTimeZone('UTC'));
    }

    /** @return iterable<array{string}> */
    public static function badTimes(): iterable
    {
        yield ['4:00'];
        yield ['24:00'];
        yield ['04:60'];
        yield ['04:00 '];
        yield [' 04:00'];
        yield ['0400'];
    }
}
