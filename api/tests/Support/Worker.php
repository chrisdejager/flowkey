<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Container\ContainerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ConsumedByWorkerStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * The worker container in a test: handles what is queued on the in-memory transports (.env.test) the way
 * `messenger:consume library_reads audio_lookups` handles it from the database, in the same process: the library
 * reads first, then a step of the key/BPM lookup, until both are empty.
 */
final class Worker
{
    private const array QUEUES = ['library_reads', 'audio_lookups'];

    /** @return int how many steps of library reads it handled (the lookup's steps are not counted) */
    public static function run(ContainerInterface $container): int
    {
        $bus = $container->get('command.bus');
        \assert($bus instanceof MessageBusInterface);

        $handled = 0;
        while (null !== ($next = self::next($container))) {
            [$queue, $transport, $envelope] = $next;
            try {
                $bus->dispatch($envelope->with(new ReceivedStamp($queue), new ConsumedByWorkerStamp()));
            } catch (HandlerFailedException $failed) {
                $transport->reject($envelope);

                throw $failed->getPrevious() ?? $failed;
            }
            $transport->ack($envelope);
            if ('library_reads' === $queue) {
                ++$handled;
            }
        }

        return $handled;
    }

    /** @return int how many messages wait for the worker on the queue (by default the library reads') */
    public static function queued(ContainerInterface $container, string $queue = 'library_reads'): int
    {
        $transport = self::transport($container, $queue);

        return \count($transport->getSent()) - \count($transport->getAcknowledged()) - \count($transport->getRejected());
    }

    /** @return array{string, InMemoryTransport, Envelope}|null the next message, by the queues' order */
    private static function next(ContainerInterface $container): ?array
    {
        foreach (self::QUEUES as $queue) {
            $transport = self::transport($container, $queue);
            foreach ($transport->get() as $envelope) {
                return [$queue, $transport, $envelope];
            }
        }

        return null;
    }

    private static function transport(ContainerInterface $container, string $queue): InMemoryTransport
    {
        $transport = $container->get('messenger.transport.'.$queue);
        \assert($transport instanceof InMemoryTransport);

        return $transport;
    }
}
