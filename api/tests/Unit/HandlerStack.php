<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Middleware\StackMiddleware;

/**
 * For unit tests of a command bus middleware: a Messenger stack whose next middleware stands in for the handler.
 */
final class HandlerStack
{
    public static function running(callable $handler): StackInterface
    {
        return new StackMiddleware(new class($handler) implements MiddlewareInterface {
            /** @param callable $handler */
            public function __construct(private $handler)
            {
            }

            public function handle(Envelope $envelope, StackInterface $stack): Envelope
            {
                ($this->handler)();

                return $envelope;
            }
        });
    }
}
