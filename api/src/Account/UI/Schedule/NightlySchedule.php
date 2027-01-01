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
 * The schedule `nightly`: on an instance with FLOWKEY_NIGHTLY_READ=true a ReadNightly every night at
 * FLOWKEY_NIGHTLY_READ_AT, Finnish time; empty everywhere else. The worker consumes it (scheduler_nightly) before the
 * key/BPM lookups, as a lookup of hours would hold it up otherwise. Stateful, as the schedule `demo`: a read missed while
 * the worker was down is queued once when it starts again.
 */
#[AsSchedule('nightly')]
final readonly class NightlySchedule implements ScheduleProviderInterface
{
    /**
     * @param bool   $on FLOWKEY_NIGHTLY_READ
     * @param string $at FLOWKEY_NIGHTLY_READ_AT, HH:MM; anything else stops the worker when it starts
     */
    public function __construct(private bool $on, private string $at, private CacheInterface $state)
    {
    }

    public function getSchedule(): Schedule
    {
        $schedule = new Schedule()->stateful($this->state)->processOnlyLastMissedRun(true);
        if (!$this->on) {
            return $schedule;
        }

        return $schedule->add(RecurringMessage::trigger(new DailyAt($this->at, new \DateTimeZone('Europe/Helsinki')), new ReadNightly()));
    }
}
