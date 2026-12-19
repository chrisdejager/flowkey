<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure;

use App\Shared\Application\CommandBus;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The CommandBus on Symfony Messenger (config/packages/messenger.yaml: synchronous but for ReadLibrary, which goes to
 * the worker's transport; with the logging middleware).
 */
final readonly class MessengerCommandBus implements CommandBus
{
    public function __construct(private MessageBusInterface $commandBus)
    {
    }

    public function dispatch(object $command): void
    {
        try {
            $this->commandBus->dispatch($command);
        } catch (HandlerFailedException $exception) {
            // Messenger wraps whatever the handler throws; callers (and the error map) want the original.
            throw $exception->getPrevious() ?? $exception;
        }
    }
}
