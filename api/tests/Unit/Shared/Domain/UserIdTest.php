<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\InvalidValue;
use App\Shared\Domain\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UserIdTest extends TestCase
{
    private const string UUID = '019ab0c0-1111-7000-8000-000000000001';

    #[Test]
    public function a_user_id_holds_a_uuid_also_as_string(): void
    {
        $id = UserId::fromString(self::UUID);

        self::assertSame(self::UUID, $id->toString());
        self::assertSame(self::UUID, (string) $id);
    }

    #[Test]
    public function a_user_id_rejects_anything_else(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessage('A user id is a lowercase UUID, got "seeded".');

        UserId::fromString('seeded');
    }
}
