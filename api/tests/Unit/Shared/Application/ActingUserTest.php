<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Application;

use App\Shared\Application\ActingUser;
use App\Shared\Application\NotLoggedIn;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ActingUserTest extends TestCase
{
    private const string USER = '019ab0c0-1111-7000-8000-000000000001';

    #[Test]
    public function it_is_the_user_it_acts_as(): void
    {
        $acting = new ActingUser();
        $acting->actAs(UserId::fromString(self::USER));

        self::assertSame(self::USER, $acting->id()->toString());
    }

    #[Test]
    public function without_a_user_nobody_is_logged_in(): void
    {
        $this->expectException(NotLoggedIn::class);

        new ActingUser()->id();
    }

    #[Test]
    public function after_forget_nobody_is_logged_in(): void
    {
        $acting = new ActingUser();
        $acting->actAs(UserId::fromString(self::USER));
        $acting->forget();

        $this->expectException(NotLoggedIn::class);
        $acting->id();
    }
}
