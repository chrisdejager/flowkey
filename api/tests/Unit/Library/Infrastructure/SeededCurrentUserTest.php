<?php

declare(strict_types=1);

namespace App\Tests\Unit\Library\Infrastructure;

use App\Library\Infrastructure\SeededCurrentUser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SeededCurrentUserTest extends TestCase
{
    #[Test]
    public function the_current_user_is_always_the_seeded_one(): void
    {
        self::assertSame('019ab0c0-0000-7000-8000-000000000001', new SeededCurrentUser()->id()->toString());
    }
}
