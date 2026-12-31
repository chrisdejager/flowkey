<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Messenger;

use App\Shared\Application\NotLogged;
use App\Shared\Infrastructure\Messenger\CommandLoggingMiddleware;
use App\Tests\Unit\HandlerStack;
use App\Tests\Unit\Shared\SampleCommand;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Middleware\StackMiddleware;
use Symfony\Component\Messenger\Stamp\SentStamp;

final class CommandLoggingMiddlewareTest extends TestCase
{
    private TestHandler $log;
    private CommandLoggingMiddleware $middleware;

    protected function setUp(): void
    {
        $this->log = new TestHandler();
        $this->middleware = new CommandLoggingMiddleware(new Logger('test', [$this->log]));
    }

    #[Test]
    public function a_handled_command_is_logged_with_name_payload_outcome_and_duration(): void
    {
        $handled = new Envelope(new SampleCommand('p-1', 3));

        $result = $this->middleware->handle($handled, HandlerStack::running(static fn () => null));

        self::assertSame($handled, $result);
        self::assertCount(1, $this->log->getRecords());
        $record = $this->log->getRecords()[0];
        self::assertSame(Level::Info, $record->level);
        self::assertSame('command handled', $record->message);
        self::assertSame('SampleCommand', $record->context['command']);
        self::assertSame(['playlistId' => 'p-1', 'position' => 3], $record->context['payload']);
        self::assertSame('handled', $record->context['outcome']);
        self::assertIsFloat($record->context['duration_ms']);
    }

    #[Test]
    public function what_is_marked_not_logged_stays_out_whether_the_command_is_handled_or_fails(): void
    {
        $command = new class('p-1', 'Friday 9.1.2027') {
            public function __construct(public readonly string $playlistId, #[NotLogged] public readonly string $name)
            {
            }
        };

        $this->middleware->handle(new Envelope($command), HandlerStack::running(static fn () => null));
        try {
            $this->middleware->handle(new Envelope($command), HandlerStack::running(static fn () => throw new \DomainException()));
            self::fail('The exception should have been rethrown.');
        } catch (\DomainException) {
        }

        self::assertSame(
            [['playlistId' => 'p-1', 'name' => '(not logged)'], ['playlistId' => 'p-1', 'name' => '(not logged)']],
            array_map(static fn ($record): mixed => $record->context['payload'], $this->log->getRecords()),
        );
        self::assertSame('Friday 9.1.2027', $command->name, 'the command itself keeps it');
    }

    #[Test]
    public function a_command_sent_to_a_transport_is_logged_as_queued(): void
    {
        $sent = new StackMiddleware(new class implements MiddlewareInterface {
            public function handle(Envelope $envelope, StackInterface $stack): Envelope
            {
                return $envelope->with(new SentStamp('Doctrine', 'library_reads'));
            }
        });

        $this->middleware->handle(new Envelope(new SampleCommand('p-1', 3)), $sent);

        $record = $this->log->getRecords()[0];
        self::assertSame('command queued', $record->message);
        self::assertSame('queued', $record->context['outcome']);
    }

    #[Test]
    public function the_duration_is_measured_in_milliseconds(): void
    {
        $this->middleware->handle(new Envelope(new SampleCommand('p-1', 3)), HandlerStack::running(static fn () => usleep(20_000)));

        $duration = $this->log->getRecords()[0]->context['duration_ms'];
        self::assertIsFloat($duration);
        self::assertGreaterThanOrEqual(20.0, $duration);
        self::assertLessThan(2000.0, $duration);
    }

    #[Test]
    public function the_duration_is_in_tenths_of_a_millisecond(): void
    {
        for ($command = 0; $command < 20; ++$command) {
            $this->middleware->handle(new Envelope(new SampleCommand('p-1', 3)), HandlerStack::running(static fn () => usleep(100 + 70 * $command)));
        }

        $durations = array_map(static fn ($record): mixed => $record->context['duration_ms'], $this->log->getRecords());
        self::assertSame($durations, array_map(static fn (mixed $duration): float => \is_float($duration) ? round($duration, 1) : 0.0, $durations), 'no more precise');
        self::assertNotSame($durations, array_map(static fn (mixed $duration): float => \is_float($duration) ? round($duration) : 0.0, $durations), 'not only whole milliseconds');
    }

    #[Test]
    public function a_failing_command_is_logged_and_the_exception_rethrown_unchanged(): void
    {
        $failure = new \DomainException('stale snapshot');

        try {
            $this->middleware->handle(new Envelope(new SampleCommand('p-1', 3)), HandlerStack::running(static fn () => throw $failure));
            self::fail('The exception should have been rethrown.');
        } catch (\DomainException $caught) {
            self::assertSame($failure, $caught);
        }

        self::assertCount(1, $this->log->getRecords());
        $record = $this->log->getRecords()[0];
        self::assertSame(Level::Info, $record->level);
        self::assertSame('command failed', $record->message);
        self::assertSame('SampleCommand', $record->context['command']);
        self::assertSame(['playlistId' => 'p-1', 'position' => 3], $record->context['payload']);
        self::assertSame('failed', $record->context['outcome']);
        self::assertSame(\DomainException::class, $record->context['exception']);
        self::assertIsFloat($record->context['duration_ms']);
    }

    #[Test]
    public function the_exception_the_handler_threw_is_logged_not_messengers_wrapper(): void
    {
        $envelope = new Envelope(new SampleCommand('p-1', 3));

        try {
            $this->middleware->handle(
                $envelope,
                HandlerStack::running(static fn () => throw new HandlerFailedException($envelope, [new \DomainException()])),
            );
            self::fail('The wrapper should have been rethrown.');
        } catch (HandlerFailedException) {
            // rethrown as-is; MessengerCommandBus unwraps it for the caller
        }

        self::assertSame(\DomainException::class, $this->log->getRecords()[0]->context['exception']);
    }
}
