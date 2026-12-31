<?php

declare(strict_types=1);

namespace App\Library\Infrastructure;

use App\Library\Application\Port\Sleeper;

/**
 * Waits for real: the worker's library read waiting out a busy source, a change that looks at a playlist once more. The whole wait, also when a signal arrives:
 * messenger:consume handles Docker's stop signal (pcntl), and a handled signal ends sleep() early, which would ask the
 * source again before its Retry-After. time_sleep_until() goes on sleeping after an interruption; the worker then
 * stops once the message is done.
 */
final readonly class SystemSleeper implements Sleeper
{
    public function sleep(int $seconds): void
    {
        // time_sleep_until() refuses a moment already past (a warning), which "now" is by the time it runs.
        if ($seconds > 0) {
            time_sleep_until(microtime(true) + $seconds);
        }
    }
}
