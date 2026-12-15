<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ConsumedByWorkerStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * The worker container in a test: handles the library reads queued on the in-memory transport (.env.test) the way
 * `messenger:consume library_reads` handles them from the database, in the same process.
 */
final class Worker
{
    /** @return int how many messages it handled */
    public static function run(ContainerInterface $container): int
    {
        $transport = $container->get('messenger.transport.library_reads');
        $bus = $container->get('command.bus');
        \assert($transport instanceof InMemoryTransport && $bus instanceof MessageBusInterface);

        $handled = 0;
        while ([] !== ($envelopes = [...$transport->get()])) {
            foreach ($envelopes as $envelope) {
                try {
                    $bus->dispatch($envelope->with(new ReceivedStamp('library_reads'), new ConsumedByWorkerStamp()));
                } catch (HandlerFailedException $failed) {
                    $transport->reject($envelope);

                    throw $failed->getPrevious() ?? $failed;
                }
                $transport->ack($envelope);
                ++$handled;
            }
        }

        return $handled;
    }

    /** @return int how many messages wait for the worker */
    public static function queued(ContainerInterface $container): int
    {
        $transport = $container->get('messenger.transport.library_reads');
        \assert($transport instanceof InMemoryTransport);

        return \count($transport->getSent()) - \count($transport->getAcknowledged()) - \count($transport->getRejected());
    }
}
