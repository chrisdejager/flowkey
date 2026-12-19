<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Infrastructure\MessengerCommandBus;
use App\Tests\Unit\Shared\SampleCommand;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

final class MessengerCommandBusTest extends TestCase
{
    #[Test]
    public function dispatches_the_command_to_the_bus(): void
    {
        $handled = [];
        $bus = new MessengerCommandBus(self::busRunning(static function (Envelope $envelope) use (&$handled): void {
            $handled[] = $envelope->getMessage();
        }));
        $command = new SampleCommand('p-1', 3);

        $bus->dispatch($command);

        self::assertSame([$command], $handled);
    }

    #[Test]
    public function the_exception_the_handler_threw_comes_through_unwrapped(): void
    {
        $failure = new \DomainException('stale snapshot');
        $bus = new MessengerCommandBus(self::busRunning(static fn (Envelope $envelope) => throw new HandlerFailedException($envelope, [$failure])));

        try {
            $bus->dispatch(new SampleCommand('p-1', 3));
            self::fail('The exception should have come through.');
        } catch (\DomainException $caught) {
            self::assertSame($failure, $caught);
        }
    }

    #[Test]
    public function other_exceptions_come_through_as_they_are(): void
    {
        $failure = new \LogicException('no handler');
        $bus = new MessengerCommandBus(self::busRunning(static fn () => throw $failure));

        $this->expectExceptionObject($failure);
        $bus->dispatch(new SampleCommand('p-1', 3));
    }

    #[Test]
    public function a_command_dispatched_after_some_seconds_carries_that_delay_for_its_transport(): void
    {
        $sent = [];
        $bus = new MessengerCommandBus(self::busRunning(static function (Envelope $envelope) use (&$sent): void {
            $sent[] = $envelope;
        }));
        $command = new SampleCommand('p-1', 3);

        $bus->dispatchAfter($command, 3600);

        self::assertCount(1, $sent);
        self::assertSame($command, $sent[0]->getMessage());
        self::assertSame(3_600_000, $sent[0]->last(DelayStamp::class)?->getDelay());
    }

    #[Test]
    public function a_delay_already_past_is_none(): void
    {
        $sent = [];
        $bus = new MessengerCommandBus(self::busRunning(static function (Envelope $envelope) use (&$sent): void {
            $sent[] = $envelope;
        }));

        $bus->dispatchAfter(new SampleCommand('p-1', 3), -5);

        self::assertSame(0, $sent[0]->last(DelayStamp::class)?->getDelay());
    }

    #[Test]
    public function a_delayed_command_s_failure_comes_through_unwrapped_too(): void
    {
        $failure = new \DomainException('no transport');
        $bus = new MessengerCommandBus(self::busRunning(static fn (Envelope $envelope) => throw new HandlerFailedException($envelope, [$failure])));

        $this->expectExceptionObject($failure);
        $bus->dispatchAfter(new SampleCommand('p-1', 3), 60);
    }

    private static function busRunning(callable $handler): MessageBus
    {
        return new MessageBus([new class($handler) implements MiddlewareInterface {
            /** @param callable $handler */
            public function __construct(private $handler)
            {
            }

            public function handle(Envelope $envelope, StackInterface $stack): Envelope
            {
                ($this->handler)($envelope);

                return $envelope;
            }
        }]);
    }
}
