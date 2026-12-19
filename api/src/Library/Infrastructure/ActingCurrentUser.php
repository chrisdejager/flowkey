<?php

declare(strict_types=1);

namespace App\Library\Infrastructure;

use App\Library\Application\Port\CurrentUser;
use App\Shared\Application\ActingUser;
use App\Shared\Domain\UserId;

/** The library's user is whoever the request or the library read acts for. */
final readonly class ActingCurrentUser implements CurrentUser
{
    public function __construct(private ActingUser $acting)
    {
    }

    public function id(): UserId
    {
        return $this->acting->id();
    }
}
