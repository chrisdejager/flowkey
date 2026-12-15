<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/**
 * Queue a read of her whole library for the worker (ReadLibrary), unless one is queued or running. With trigger
 * first_login only while her library was never read: a later login reads nothing.
 */
final readonly class QueueLibraryRead
{
    public function __construct(public string $userId, public string $trigger)
    {
    }
}
