<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\RequestId;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Uuid;

/**
 * Gives every request an id: the client's X-Request-Id when it is well-formed (nginx sets one on every request it
 * passes, docker/nginx/default.conf), otherwise a new UUIDv7. It is returned in the X-Request-Id response header,
 * put in every error body (ApiExceptionSubscriber) and in every log line (RequestIdProcessor).
 */
final class RequestIdSubscriber implements EventSubscriberInterface
{
    public const string HEADER = 'X-Request-Id';
    public const string ATTRIBUTE = '_request_id';

    // Letters, digits and dashes only: safe to log and to echo back in a header. Same rule as nginx's map.
    private const string VALID_ID = '/^[A-Za-z0-9-]{1,64}$/D';

    public static function getSubscribedEvents(): array
    {
        return [
            // High priority: before the router (32) and anything else that might log.
            KernelEvents::REQUEST => ['onRequest', 256],
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $id = $request->headers->get(self::HEADER);

        if (null === $id || 1 !== preg_match(self::VALID_ID, $id)) {
            $id = Uuid::v7()->toRfc4122();
        }

        $request->attributes->set(self::ATTRIBUTE, $id);
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $id = $event->getRequest()->attributes->get(self::ATTRIBUTE);

        if (\is_string($id)) {
            $event->getResponse()->headers->set(self::HEADER, $id);
        }
    }
}
