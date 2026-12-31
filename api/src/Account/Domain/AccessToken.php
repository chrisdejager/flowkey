<?php

declare(strict_types=1);

namespace App\Account\Domain;

use App\Shared\Domain\InvalidValue;

/** What a source accepts on a call for the DJ; plain here, encrypted at rest by the infrastructure. */
final readonly class AccessToken
{
    public function __construct(#[\SensitiveParameter] public string $value)
    {
        if ('' === $value) {
            throw new InvalidValue('An access token cannot be empty.');
        }
    }
}
