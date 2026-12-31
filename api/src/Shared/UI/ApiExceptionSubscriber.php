<?php

declare(strict_types=1);

namespace App\Shared\UI;

use App\Shared\Application\SourceBusy;
use App\Shared\Infrastructure\RequestId\RequestIdSubscriber;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Turns every exception under /api/ into JSON: {"error": "<code>", "requestId": "<id>"}; a SourceBusy that names the
 * moment the source can answer again adds it as "retryAt" (ISO 8601, UTC, rounded up to the second), so the DJ sees
 * until when Spotify blocks Flowkey.
 *
 * Two steps around Symfony's own ErrorListener (it logs at priority 0 and renders HTML at -128):
 * - onRefusal (10): exceptions in a context's ErrorCodeMap are normal refusals (a stale snapshot). They are answered
 *   right away and stop the event, so Symfony doesn't log them as CRITICAL; one info line is logged instead.
 * - onError (-64): everything else is logged by Symfony first, then answered with its HTTP status or 500.
 */
final readonly class ApiExceptionSubscriber implements EventSubscriberInterface
{
    /** @param iterable<ErrorCodeMap> $maps */
    public function __construct(private iterable $maps, private LoggerInterface $logger)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => [['onRefusal', 10], ['onError', -64]],
        ];
    }

    public function onRefusal(ExceptionEvent $event): void
    {
        if (!self::isApi($event)) {
            return;
        }

        $exception = $event->getThrowable();
        $refusal = $this->lookUp($exception);
        if (null === $refusal) {
            return;
        }

        [$status, $code] = $refusal;
        $this->logger->info('request refused', ['status' => $status, 'error' => $code, 'exception' => $exception::class]);
        $event->setResponse(self::json($event, $status, $code, self::details($exception))); // also stops the event
    }

    public function onError(ExceptionEvent $event): void
    {
        if (!self::isApi($event)) {
            return;
        }

        $exception = $event->getThrowable();
        [$status, $code] = $exception instanceof HttpExceptionInterface
            ? [$exception->getStatusCode(), match ($exception->getStatusCode()) {
                404 => 'not_found',
                405 => 'method_not_allowed',
                default => 'http_error',
            }]
            : [500, 'internal_error']; // details are in the log, not in the response

        $event->setResponse(self::json($event, $status, $code));
    }

    /** @return array{int, string}|null */
    private function lookUp(\Throwable $exception): ?array
    {
        foreach ($this->maps as $map) {
            foreach ($map->map() as $class => $statusAndCode) {
                if ($exception instanceof $class) {
                    return $statusAndCode;
                }
            }
        }

        return null;
    }

    private static function isApi(ExceptionEvent $event): bool
    {
        return str_starts_with($event->getRequest()->getPathInfo(), '/api/');
    }

    /** @return array<string, string> what a refusal adds to its code */
    private static function details(\Throwable $exception): array
    {
        $retryAt = $exception instanceof SourceBusy ? $exception->retryAt : null;

        if (null === $retryAt) {
            return [];
        }
        // Rounded up to the whole second: a retry at the moment named is never early.
        $whole = '000000' === $retryAt->format('u') ? $retryAt->getTimestamp() : $retryAt->getTimestamp() + 1;

        return ['retryAt' => new \DateTimeImmutable('@'.$whole)->format(\DATE_ATOM)];
    }

    /** @param array<string, string> $details */
    private static function json(ExceptionEvent $event, int $status, string $code, array $details = []): JsonResponse
    {
        return new JsonResponse(
            ['error' => $code, 'requestId' => $event->getRequest()->attributes->get(RequestIdSubscriber::ATTRIBUTE)] + $details,
            $status,
        );
    }
}
