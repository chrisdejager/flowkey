<?php

declare(strict_types=1);

namespace App\Account\Application\Query;

/** A user who can log in, as the session needs her. */
final readonly class UserView
{
    /** @param string|null $loggedOutAt when she last logged out, as the database writes it; null when she never did */
    public function __construct(public string $displayName, public ?string $loggedOutAt)
    {
    }
}
