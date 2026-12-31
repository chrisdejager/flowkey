<?php

declare(strict_types=1);

namespace App\Account\Application\Port;

use App\Shared\Domain\UserId;

/** Where a logout is recorded, so every session and remember-me cookie of the DJ's from before it stops working. */
interface UserSessions
{
    public function loggedOut(UserId $user, \DateTimeImmutable $at): void;
}
