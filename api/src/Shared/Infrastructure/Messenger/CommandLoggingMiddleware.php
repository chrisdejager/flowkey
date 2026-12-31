<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Messenger;

use App\Shared\Application\NotLogged;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\SentStamp;

/**
 * Logs every command: name, payload, duration and outcome. Together with the request id, one log line is enough
 * to replay the command (curl, or a test). A command routed to a transport (ReadLibrary) is logged as queued where
 * it is sent, and as handled by the worker. A property marked #[NotLogged] (the name of the DJ's playlist) stays out.
 */
final readonly class CommandLoggingMiddleware implements MiddlewareInterface
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $command = $envelope->getMessage();
        $context = [
            'command' => new \ReflectionClass($command)->getShortName(),
            'payload' => self::payload($command),
        ];
        $start = hrtime(true);

        try {
            $envelope = $stack->next()->handle($envelope, $stack);
        } catch (\Throwable $exception) {
            // Messenger wraps what the handler threw; log the original, rethrow unchanged.
            $cause = $exception instanceof HandlerFailedException ? ($exception->getPrevious() ?? $exception) : $exception;
            // info, not error: a refused command (a stale snapshot) is normal; real errors are logged by Symfony.
            $this->logger->info('command failed', $context + ['outcome' => 'failed', 'exception' => $cause::class, 'duration_ms' => self::msSince($start)]);

            throw $exception;
        }

        $outcome = null === $envelope->last(SentStamp::class) ? 'handled' : 'queued';
        $this->logger->info('command '.$outcome, $context + ['outcome' => $outcome, 'duration_ms' => self::msSince($start)]);

        return $envelope;
    }

    /** @return array<mixed> by property name */
    private static function payload(object $command): array
    {
        $payload = get_object_vars($command); // public properties only, seen from here
        foreach (array_keys($payload) as $name) {
            if ([] !== new \ReflectionProperty($command, $name)->getAttributes(NotLogged::class)) {
                $payload[$name] = '(not logged)';
            }
        }

        return $payload;
    }

    private static function msSince(int|float $start): float
    {
        return round((hrtime(true) - $start) / 1e6, 1);
    }
}
