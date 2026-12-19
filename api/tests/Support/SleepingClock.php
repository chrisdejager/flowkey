<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Clock\MockClock;

/**
 * A MockClock that keeps every wait it was asked for: sleep() moves the clock on at once, after $duringSleep (what
 * another process does meanwhile), when given.
 */
final class SleepingClock implements ClockInterface
{
    /** @var list<float|int> */
    public array $slept = [];
    private MockClock $clock;

    public function __construct(string $now, private readonly ?\Closure $duringSleep = null)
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
        if (null !== $this->duringSleep) {
            ($this->duringSleep)();
        }
        $this->clock->sleep($seconds);
    }

    public function withTimeZone(\DateTimeZone|string $timezone): static
    {
        throw new \LogicException('Not in these tests.');
    }
}
