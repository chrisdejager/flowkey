<?php

declare(strict_types=1);

namespace App\Account\Application\Query;

/** A user who can log in, as the session needs the DJ. */
final readonly class UserView
{
    /** @param string|null $loggedOutAt when the DJ last logged out, as the database writes it; null when the DJ never did */
    public function __construct(public string $displayName, public ?string $loggedOutAt)
    {
    }
}
