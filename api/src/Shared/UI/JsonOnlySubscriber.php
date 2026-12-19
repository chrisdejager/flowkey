<?php

declare(strict_types=1);

namespace App\Shared\UI;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The CSRF leg of logging in (config/packages/security.yaml): every POST under /api/ (the commands and the logout)
 * must say its body is JSON. A cross-site form or a plain fetch without a preflight can only send form, multipart or
 * text bodies, so they are refused with 415 unsupported_media_type before anything acts on them.
 */
final readonly class JsonOnlySubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        // After the router (32) and the request id (256), before the firewall (8), which handles the logout.
        return [KernelEvents::REQUEST => ['onRequest', 16]];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if ('POST' === $request->getMethod() && str_starts_with($request->getPathInfo(), '/api/') && 'json' !== $request->getContentTypeFormat()) {
            throw new UnsupportedMediaType(\sprintf('A POST to the API takes application/json, got "%s".', $request->headers->get('Content-Type', '')));
        }
    }
}
