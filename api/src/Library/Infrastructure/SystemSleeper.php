<?php

declare(strict_types=1);

namespace App\Library\Infrastructure;

use App\Library\Application\Port\Sleeper;

/** Waits for real: the worker's library read waiting out a busy source. */
final readonly class SystemSleeper implements Sleeper
{
    public function sleep(int $seconds): void
    {
        sleep($seconds);
    }
}
