<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\UI;

use App\Account\UI\Http\LogoutSubscriber;
use App\Account\UI\Security\ActingUserSubscriber;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * The order the two listeners need around Symfony's own; what they do is pinned through the kernel in
 * tests/Api/Account (LoginTest, MeTest, UserSeparationTest).
 */
final class SubscribersTest extends TestCase
{
    #[Test]
    public function the_acting_user_is_set_right_after_the_firewall_loaded_the_dj(): void
    {
        self::assertSame([KernelEvents::REQUEST => ['onRequest', 7]], ActingUserSubscriber::getSubscribedEvents());
    }

    #[Test]
    public function logout_answers_before_symfony_would_redirect(): void
    {
        self::assertSame([LogoutEvent::class => ['onLogout', 65]], LogoutSubscriber::getSubscribedEvents());
    }
}
