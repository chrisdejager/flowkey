<?php

declare(strict_types=1);

namespace App\Account\UI\Schedule;

use App\Account\UI\Console\DemoReset;

/**
 * The schedule's nightly ResetDemo, in the worker (services.yaml registers it for the command bus, so
 * CommandLoggingMiddleware logs it): the demo goes back to how it was seeded (DemoReset). A failed reset goes to
 * Messenger, which logs it; the next night tries again.
 */
final readonly class ResetDemoHandler
{
    public function __construct(private DemoReset $reset)
    {
    }

    public function __invoke(ResetDemo $message): void
    {
        ($this->reset)();
    }
}
