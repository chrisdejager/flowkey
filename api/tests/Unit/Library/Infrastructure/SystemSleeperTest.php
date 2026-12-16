<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure;

use App\Library\Infrastructure\SystemSleeper;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SystemSleeperTest extends TestCase
{
    #[Test]
    public function it_waits_the_seconds_asked(): void
    {
        $started = hrtime(true);

        new SystemSleeper()->sleep(1);

        self::assertGreaterThanOrEqual(1.0, $this->secondsSince($started));
    }

    /**
     * The worker's messenger:consume handles SIGTERM (pcntl in the php image, async signals), and a handled signal ends
     * PHP's sleep() early. A deploy during a wait must not shorten it: the source would be asked again before its
     * Retry-After. SIGALRM stands in for Docker's stop signal.
     */
    #[Test]
    public function a_signal_during_the_wait_does_not_shorten_it(): void
    {
        $asyncSignals = pcntl_async_signals(true);
        $previousHandler = pcntl_signal_get_handler(\SIGALRM);
        $signalled = false;
        pcntl_signal(\SIGALRM, static function () use (&$signalled): void {
            $signalled = true;
        });
        $started = hrtime(true);
        pcntl_alarm(1);

        try {
            new SystemSleeper()->sleep(2);
        } finally {
            pcntl_alarm(0);
            pcntl_signal(\SIGALRM, $previousHandler);
            pcntl_async_signals($asyncSignals);
        }

        self::assertTrue($signalled);
        self::assertGreaterThanOrEqual(2.0, $this->secondsSince($started));
    }

    /**
     * time_sleep_until() for "now" warns only when the clock has moved on by the time it runs (about half the calls),
     * so one call would catch sleeping on zero only by chance; twenty miss it about once in a million runs.
     */
    #[Test]
    public function no_wait_returns_at_once_without_a_warning(): void
    {
        $warnings = [];
        set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        });
        $started = hrtime(true);

        try {
            $sleeper = new SystemSleeper();
            for ($call = 0; $call < 20; ++$call) {
                $sleeper->sleep(0);
            }
        } finally {
            restore_error_handler();
        }

        self::assertLessThan(0.5, $this->secondsSince($started));
        self::assertSame([], $warnings);
    }

    private function secondsSince(int|float $started): float
    {
        return (hrtime(true) - $started) / 1e9;
    }
}
