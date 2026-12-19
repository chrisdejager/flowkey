<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\UI;

use App\Shared\Application\SourceBusy;
use App\Shared\Infrastructure\RequestId\RequestIdSubscriber;
use App\Shared\UI\ApiExceptionSubscriber;
use App\Shared\UI\ErrorCodeMap;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class ApiExceptionSubscriberTest extends TestCase
{
    private TestHandler $log;
    private ApiExceptionSubscriber $subscriber;

    protected function setUp(): void
    {
        $empty = new class implements ErrorCodeMap {
            public function map(): array
            {
                return [];
            }
        };
        $library = new class implements ErrorCodeMap {
            public function map(): array
            {
                return [\DomainException::class => [409, 'playlist_changed'], SourceBusy::class => [503, 'source_unavailable']];
            }
        };
        $this->log = new TestHandler();
        $this->subscriber = new ApiExceptionSubscriber([$empty, $library], new Logger('test', [$this->log]));
    }

    #[Test]
    public function it_answers_refusals_before_symfony_logs_and_other_errors_after(): void
    {
        self::assertSame(
            [KernelEvents::EXCEPTION => [['onRefusal', 10], ['onError', -64]]],
            ApiExceptionSubscriber::getSubscribedEvents(),
        );
    }

    #[Test]
    public function a_mapped_exception_becomes_its_status_and_code_and_symfony_does_not_log_it(): void
    {
        $event = $this->event('/api/commands/insert-track', new \DomainException());

        $this->subscriber->onRefusal($event);

        self::assertSame(409, $event->getResponse()?->getStatusCode());
        self::assertSame('{"error":"playlist_changed","requestId":"abc-123"}', $event->getResponse()->getContent());
        self::assertTrue($event->isPropagationStopped());
        self::assertTrue($this->log->hasRecordThatPasses(
            static fn ($record) => 'request refused' === $record->message
                && ['status' => 409, 'error' => 'playlist_changed', 'exception' => \DomainException::class] === $record->context,
            Level::Info,
        ));
    }

    #[Test]
    public function an_unexpected_exception_is_left_to_symfony_first_and_then_becomes_a_500(): void
    {
        $event = $this->event('/api/playlists', new \RuntimeException('database is down'));

        $this->subscriber->onRefusal($event);
        self::assertNull($event->getResponse());
        self::assertFalse($event->isPropagationStopped());

        $this->subscriber->onError($event);
        self::assertSame(500, $event->getResponse()?->getStatusCode());
        self::assertSame('{"error":"internal_error","requestId":"abc-123"}', $event->getResponse()->getContent());
    }

    #[Test]
    public function http_exceptions_keep_their_status_with_a_code(): void
    {
        foreach ([
            [new NotFoundHttpException(), 404, 'not_found'],
            [new MethodNotAllowedHttpException(['GET']), 405, 'method_not_allowed'],
            [new HttpException(403), 403, 'http_error'],
        ] as [$exception, $status, $code]) {
            $event = $this->event('/api/playlists', $exception);

            $this->subscriber->onError($event);

            self::assertSame($status, $event->getResponse()?->getStatusCode());
            self::assertSame(\sprintf('{"error":"%s","requestId":"abc-123"}', $code), $event->getResponse()->getContent());
        }
    }

    #[Test]
    public function a_busy_source_that_named_its_moment_says_it_in_utc_on_the_next_whole_second(): void
    {
        $event = $this->event('/api/commands/insert-track', new SourceBusy(3600, retryAt: new \DateTimeImmutable('2026-12-19T14:30:00.750000+01:00')));

        $this->subscriber->onRefusal($event);

        self::assertSame(503, $event->getResponse()?->getStatusCode());
        // Rounded up to the whole second, so a retry at the moment named is never early.
        self::assertSame('{"error":"source_unavailable","requestId":"abc-123","retryAt":"2026-12-19T13:30:01+00:00"}', $event->getResponse()->getContent());
    }

    #[Test]
    public function a_moment_on_a_whole_second_stays_that_second(): void
    {
        $event = $this->event('/api/commands/insert-track', new SourceBusy(3600, retryAt: new \DateTimeImmutable('2026-12-19T14:30:00+01:00')));

        $this->subscriber->onRefusal($event);

        self::assertSame('{"error":"source_unavailable","requestId":"abc-123","retryAt":"2026-12-19T13:30:00+00:00"}', $event->getResponse()?->getContent());
    }

    #[Test]
    public function a_busy_source_that_named_no_moment_answers_without_one(): void
    {
        $event = $this->event('/api/commands/insert-track', new SourceBusy(1));

        $this->subscriber->onRefusal($event);

        self::assertSame('{"error":"source_unavailable","requestId":"abc-123"}', $event->getResponse()?->getContent());
    }

    #[Test]
    public function paths_outside_the_api_are_left_alone(): void
    {
        $event = $this->event('/apis', new \DomainException());

        $this->subscriber->onRefusal($event);
        $this->subscriber->onError($event);

        self::assertNull($event->getResponse());
        self::assertFalse($event->isPropagationStopped());
    }

    private function event(string $path, \Throwable $exception): ExceptionEvent
    {
        $request = Request::create($path);
        $request->attributes->set(RequestIdSubscriber::ATTRIBUTE, 'abc-123');

        return new ExceptionEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $exception);
    }
}
