<?php

declare(strict_types=1);

namespace App\Account\Domain;

/** What a source accepts on a call for her; plain here, encrypted at rest by the infrastructure. */
final readonly class AccessToken
{
    public function __construct(public string $value)
    {
    }
}
