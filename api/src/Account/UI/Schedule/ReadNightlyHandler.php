<?php

declare(strict_types=1);

namespace App\Account\UI\Schedule;

use App\Account\Domain\SourceAccountRepository;
use App\Library\Application\Command\QueueLibraryRead;
use App\Shared\Application\CommandBus;

/**
 * The schedule's ReadNightly, in the worker (services.yaml registers it for the command bus, so CommandLoggingMiddleware
 * logs it): queues a read of the library of every DJ with an account at this instance's source, as their "Refresh"
 * would. QueueLibraryRead skips a DJ whose read is on its way; the key/BPM lookup follows each read by itself.
 */
final readonly class ReadNightlyHandler
{
    /** @param string $source FLOWKEY_SOURCE */
    public function __construct(private SourceAccountRepository $accounts, private CommandBus $bus, private string $source)
    {
    }

    public function __invoke(ReadNightly $message): void
    {
        foreach ($this->accounts->usersOf($this->source) as $user) {
            $this->bus->dispatch(new QueueLibraryRead($user->toString(), 'nightly'));
        }
    }
}
