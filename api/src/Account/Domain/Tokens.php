<?php

declare(strict_types=1);

namespace App\Account\Domain;

/** What a source hands out at login: an access token until it expires, and the token to get the next one. */
final readonly class Tokens
{
    public function __construct(public AccessToken $access, public RefreshToken $refresh, public \DateTimeImmutable $expiresAt)
    {
    }
}
