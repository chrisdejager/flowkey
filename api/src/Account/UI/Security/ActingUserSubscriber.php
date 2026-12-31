<?php

declare(strict_types=1);

namespace App\Account\UI\Security;

use App\Shared\Application\ActingUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/** Every request acts for the user of its session, or for nobody: the ports read the DJ from ActingUser. */
final readonly class ActingUserSubscriber implements EventSubscriberInterface
{
    public function __construct(private Security $security, private ActingUser $acting)
    {
    }

    public static function getSubscribedEvents(): array
    {
        // After the firewall (8), which loads the user from the session or the remember-me cookie.
        return [KernelEvents::REQUEST => ['onRequest', 7]];
    }

    /** A sub-request (an error page) sees the main request's token, so it acts for the same user. */
    public function onRequest(): void
    {
        $user = $this->security->getUser();
        if ($user instanceof SecurityUser) {
            $this->acting->actAs($user->id());
        } else {
            $this->acting->forget();
        }
    }
}
