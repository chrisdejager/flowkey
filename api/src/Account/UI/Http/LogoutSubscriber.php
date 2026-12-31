<?php

declare(strict_types=1);

namespace App\Account\UI\Http;

use App\Account\Application\Port\UserSessions;
use App\Account\UI\Security\SecurityUser;
use Psr\Clock\ClockInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * POST /api/auth/logout (the firewall's logout, config/packages/security.yaml) answers 204 instead of a redirect; the
 * session and the remember-me cookie are cleared by Symfony. The logout is recorded, so every other remember-me
 * cookie and session of the DJ's ends too (SecurityUser). The DJ's data and labels stay.
 */
final readonly class LogoutSubscriber implements EventSubscriberInterface
{
    public function __construct(private UserSessions $sessions, private ClockInterface $clock)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // Before Symfony's DefaultLogoutListener (64), which redirects when no response is set yet.
        return [LogoutEvent::class => ['onLogout', 65]];
    }

    public function onLogout(LogoutEvent $event): void
    {
        $user = $event->getToken()?->getUser();
        if ($user instanceof SecurityUser) {
            $this->sessions->loggedOut($user->id(), $this->clock->now());
        }
        $event->setResponse(new Response(status: Response::HTTP_NO_CONTENT));
    }
}
