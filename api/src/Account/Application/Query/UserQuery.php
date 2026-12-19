<?php

declare(strict_types=1);

namespace App\Account\Application\Query;

use App\Shared\Domain\UserId;

/** The users who can log in, for the session (AccountUserProvider). */
interface UserQuery
{
    /** Null when there is no such user (any more). */
    public function user(UserId $user): ?UserView;
}
