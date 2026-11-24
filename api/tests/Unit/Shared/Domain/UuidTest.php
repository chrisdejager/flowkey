<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\Uuid;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class UuidTest extends TestCase
{
    #[Test]
    public function accepts_canonical_lowercase_uuids_of_any_version(): void
    {
        self::assertTrue(Uuid::isValid('019ab2c4-7d1e-7c3a-9b2f-0e1d2c3b4a59'));
        self::assertTrue(Uuid::isValid('1b4e28ba-2fa1-41d2-883f-0016d3cca427'));
    }

    #[Test]
    public function rejects_anything_else(): void
    {
        foreach (['', 'not-a-uuid', '1B4E28BA-2FA1-41D2-883F-0016D3CCA427', '1b4e28ba2fa141d2883f0016d3cca427',
            "1b4e28ba-2fa1-41d2-883f-0016d3cca427\n", 'x1b4e28ba-2fa1-41d2-883f-0016d3cca427',
            '1b4e28ba-2fa1-41d2-883f-0016d3cca4271'] as $invalid) {
            self::assertFalse(Uuid::isValid($invalid), $invalid);
        }
    }
}
