<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure;

use App\Library\Infrastructure\ActingCurrentUser;
use App\Shared\Application\ActingUser;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ActingCurrentUserTest extends TestCase
{
    #[Test]
    public function the_current_user_is_the_acting_one(): void
    {
        $acting = new ActingUser();
        $acting->actAs(UserId::fromString('019ab0c0-1111-7000-8000-000000000001'));

        self::assertSame('019ab0c0-1111-7000-8000-000000000001', new ActingCurrentUser($acting)->id()->toString());
    }
}
