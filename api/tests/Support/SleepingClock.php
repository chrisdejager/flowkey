<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/** A MockClock that keeps every wait it was asked for: sleep() moves the clock on at once. */
final class SleepingClock implements ClockInterface
{
    /** @var list<float|int> */
    public array $slept = [];
    private MockClock $clock;

    public function __construct(string $now)
    {
        $this->clock = new MockClock($now);
    }

    public function now(): \DateTimeImmutable
    {
        return $this->clock->now();
    }

    public function sleep(float|int $seconds): void
    {
        $this->slept[] = $seconds;
        $this->clock->sleep($seconds);
    }

    public function withTimeZone(\DateTimeZone|string $timezone): static
    {
        throw new \LogicException('Not in these tests.');
    }
}
