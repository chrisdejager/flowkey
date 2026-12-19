<?php

declare(strict_types=1);

namespace App\Account\Domain;

use App\Shared\Domain\InvalidValue;

/** What a source exchanges for a new access token; plain here, encrypted at rest by the infrastructure. */
final readonly class RefreshToken
{
    public function __construct(#[\SensitiveParameter] public string $value)
    {
        if ('' === $value) {
            throw new InvalidValue('A refresh token cannot be empty.');
        }
    }
}
