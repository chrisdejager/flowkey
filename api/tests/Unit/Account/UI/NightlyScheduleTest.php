<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\UI;

use App\Account\UI\Schedule\NightlySchedule;
use App\Account\UI\Schedule\ReadNightly;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Scheduler\Generator\MessageGenerator;

final class NightlyScheduleTest extends TestCase
{
    #[Test]
    public function it_is_empty_where_the_nightly_read_is_off(): void
    {
        self::assertSame([], new NightlySchedule(false, '03:00', new ArrayAdapter())->getSchedule()->getRecurringMessages());
    }

    #[Test]
    public function it_reads_every_night_at_its_time_and_catches_up_once(): void
    {
        $state = new ArrayAdapter();
        $sent = static fn (string $at): array => iterator_to_array(
            new MessageGenerator(new NightlySchedule(true, '03:30', $state), 'nightly', new MockClock(new \DateTimeImmutable($at)))->getMessages(), false);

        self::assertSame([], $sent('2027-01-01T20:00:00+00:00'), 'the first start: nothing due yet');
        self::assertSame([], $sent('2027-01-02T01:29:00+00:00'));
        self::assertEquals([new ReadNightly()], $sent('2027-01-02T01:30:00+00:00'), '03:30 in Helsinki');
        self::assertEquals([new ReadNightly()], $sent('2027-01-05T12:00:00+00:00'), 'down for three nights: one read');
        self::assertSame([], $sent('2027-01-05T13:00:00+00:00'));
    }

    #[Test]
    public function a_time_it_cannot_read_stops_the_worker_at_its_start(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new NightlySchedule(true, '3 am', new ArrayAdapter())->getSchedule();
    }
}
