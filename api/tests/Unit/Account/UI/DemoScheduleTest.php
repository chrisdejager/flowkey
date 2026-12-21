<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\UI;

use App\Account\UI\Schedule\DemoSchedule;
use App\Account\UI\Schedule\ResetDemo;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Generator\MessageGenerator;

/**
 * The schedule `demo`, which the worker consumes (scheduler_demo): on the demo (FLOWKEY_DEMO=true) the reset every
 * night at 04:00 Finnish time; on main, the previews and a local stack nothing.
 */
final class DemoScheduleTest extends TestCase
{
    #[Test]
    public function it_is_empty_off_the_demo(): void
    {
        self::assertSame([], new DemoSchedule(false, new ArrayAdapter())->getSchedule()->getRecurringMessages());
    }

    #[Test]
    public function on_the_demo_it_resets_every_night_at_four_finnish_time(): void
    {
        $schedule = new DemoSchedule(true, new ArrayAdapter())->getSchedule();

        $messages = $schedule->getRecurringMessages();
        self::assertCount(1, $messages);
        $trigger = $messages[0]->getTrigger();
        self::assertSame('every day at 04:00 Europe/Helsinki', (string) $trigger);
        self::assertSame('2026-12-22T04:00:00+02:00', $trigger->getNextRunDate(new \DateTimeImmutable('2026-12-21T12:00:00+00:00'))?->format(\DATE_ATOM));
        $now = new \DateTimeImmutable('2026-12-22T02:00:00+00:00');
        $context = new MessageContext('demo', $messages[0]->getId(), $trigger, $now);
        self::assertEquals([new ResetDemo()], [...$messages[0]->getMessages($context)]);
    }

    /**
     * The worker remembers the last run in the schedule's state (a cache pool), so a restart does not reset again, and a
     * reset missed while the worker was down runs when it starts again, once however many nights it missed. Each start is
     * a new generator, as each messenger:consume is; they share the pool.
     */
    #[Test]
    public function it_remembers_its_last_run_and_catches_up_once(): void
    {
        $state = new ArrayAdapter();
        $resets = static function (string $at) use ($state): int {
            $generator = new MessageGenerator(new DemoSchedule(true, $state), 'demo', new MockClock(new \DateTimeImmutable($at)));

            return iterator_count($generator->getMessages());
        };

        self::assertSame(0, $resets('2026-12-21T10:00:00+00:00'), 'the first start: nothing due yet');
        self::assertSame(0, $resets('2026-12-22T01:59:00+00:00'));
        self::assertSame(1, $resets('2026-12-22T02:00:00+00:00'), '04:00 in Helsinki');
        self::assertSame(0, $resets('2026-12-22T02:00:30+00:00'), 'a restart just after does not reset again');
        self::assertSame(1, $resets('2026-12-25T12:00:00+00:00'), 'down for three nights: one reset when it starts');
        self::assertSame(0, $resets('2026-12-25T13:00:00+00:00'));
        self::assertSame(1, $resets('2027-03-27T02:00:00+00:00'));
        self::assertSame(0, $resets('2027-03-28T00:59:00+00:00'));
        self::assertSame(1, $resets('2027-03-28T01:00:00+00:00'), 'the night summer time starts: 04:00 is 01:00 UTC');
    }
}
