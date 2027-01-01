<?php

declare(strict_types=1);

namespace App\Account\UI\Schedule;

use App\Shared\Infrastructure\Scheduler\DailyAt;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * The schedule `demo` (symfony/scheduler, the one way Flowkey runs scheduled tasks): on the demo instance
 * (FLOWKEY_DEMO=true) a ResetDemo every night at 04:00 Finnish time; empty everywhere else, so main and the previews
 * never reset. The worker consumes it next to the reads and lookups (`messenger:consume library_reads
 * scheduler_nightly audio_lookups scheduler_demo`): one worker, so a reset never runs at the same time as a read. Stateful: the last run is kept in a cache pool (services.yaml), so
 * a reset missed while the worker was down runs when it starts again, once.
 */
#[AsSchedule('demo')]
final readonly class DemoSchedule implements ScheduleProviderInterface
{
    /** @param bool $demo FLOWKEY_DEMO */
    public function __construct(private bool $demo, private CacheInterface $state)
    {
    }

    public function getSchedule(): Schedule
    {
        $schedule = new Schedule()->stateful($this->state)->processOnlyLastMissedRun(true);
        if (!$this->demo) {
            return $schedule;
        }

        return $schedule->add(RecurringMessage::trigger(new DailyAt('04:00', new \DateTimeZone('Europe/Helsinki')), new ResetDemo()));
    }
}
