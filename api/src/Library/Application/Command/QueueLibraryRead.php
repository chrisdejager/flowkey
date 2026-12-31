<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/**
 * Queue a read of the DJ's whole library for the worker (ReadLibrary), unless one is on its way (queued, running or
 * waiting). With trigger first_login (a login) only while the DJ's library was never read, or when their latest read
 * stopped because the source no longer accepted the DJ's login; any other login reads nothing.
 */
final readonly class QueueLibraryRead
{
    public function __construct(public string $userId, public string $trigger)
    {
    }
}
