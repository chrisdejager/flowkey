<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Scheduler;

use Symfony\Component\Scheduler\Trigger\TriggerInterface;

/**
 * When a scheduled task runs (symfony/scheduler): every day at one time of day on a zone's clock, through daylight
 * saving time, as `0 4 * * *` in Europe/Helsinki would (01:00 UTC in summer, 02:00 in winter). Not Symfony's own
 * RecurringMessage::every('1 day'), which counts seconds and would move an hour at each change of the clock, nor
 * RecurringMessage::cron(), which needs dragonmantank/cron-expression, a package Flowkey does without.
 */
final readonly class DailyAt implements TriggerInterface
{
    private int $hour;
    private int $minute;

    /** @param string $time HH:MM, 00:00 to 23:59 */
    public function __construct(string $time, private \DateTimeZone $zone)
    {
        if (1 !== preg_match('/^(?<hour>[01]\d|2[0-3]):(?<minute>[0-5]\d)$/', $time, $parts)) {
            throw new \InvalidArgumentException(\sprintf('A time of day is HH:MM, from 00:00 to 23:59, not "%s".', $time));
        }
        $this->hour = (int) $parts['hour'];
        $this->minute = (int) $parts['minute'];
    }

    public function __toString(): string
    {
        return \sprintf('every day at %02d:%02d %s', $this->hour, $this->minute, $this->zone->getName());
    }

    /** Strictly after $run, as TriggerInterface asks. */
    public function getNextRunDate(\DateTimeImmutable $run): \DateTimeImmutable
    {
        $local = $run->setTimezone($this->zone);
        $today = $local->setTime($this->hour, $this->minute);

        return $today > $local ? $today : $local->modify('+1 day')->setTime($this->hour, $this->minute);
    }
}
