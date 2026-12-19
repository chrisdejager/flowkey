<?php

declare(strict_types=1);

namespace App\Tests\Unit\Account\Domain;

use App\Account\Domain\AccessToken;
use App\Account\Domain\RefreshToken;
use App\Shared\Domain\InvalidValue;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class TokensTest extends TestCase
{
    #[Test]
    public function an_empty_access_token_is_refused(): void
    {
        $this->expectException(InvalidValue::class);

        new AccessToken('');
    }

    #[Test]
    public function an_empty_refresh_token_is_refused(): void
    {
        $this->expectException(InvalidValue::class);

        new RefreshToken('');
    }
}
