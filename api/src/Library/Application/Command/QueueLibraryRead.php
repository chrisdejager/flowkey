<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/**
 * Queue a read of her whole library for the worker (ReadLibrary), unless one is on its way (queued, running or
 * waiting). With trigger first_login (a login) only while her library was never read, or when her latest read stopped
 * because the source no longer accepted her login; any other login reads nothing.
 */
final readonly class QueueLibraryRead
{
    public function __construct(public string $userId, public string $trigger)
    {
    }
}
