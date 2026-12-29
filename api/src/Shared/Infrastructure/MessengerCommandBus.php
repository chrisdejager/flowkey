<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure;

use App\Shared\Application\CommandBus;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * The CommandBus on Symfony Messenger (config/packages/messenger.yaml: synchronous but for ReadLibrary and
 * LookUpAudioFeatures, which go to the worker's transports; with the logging middleware). A delayed command carries a
 * DelayStamp: the Doctrine transport stores it with its available_at, so the worker is free meanwhile and a restart
 * loses nothing.
 */
final readonly class MessengerCommandBus implements CommandBus
{
    public function __construct(private MessageBusInterface $commandBus)
    {
    }

    public function dispatch(object $command): void
    {
        $this->send($command, []);
    }

    public function dispatchAfter(object $command, int $seconds): void
    {
        $this->send($command, [new DelayStamp(max(0, $seconds) * 1000)]);
    }

    /** @param list<DelayStamp> $stamps */
    private function send(object $command, array $stamps): void
    {
        try {
            $this->commandBus->dispatch($command, $stamps);
        } catch (HandlerFailedException $exception) {
            // Messenger wraps whatever the handler throws; callers (and the error map) want the original.
            throw $exception->getPrevious() ?? $exception;
        }
    }
}
