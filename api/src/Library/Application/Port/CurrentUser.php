<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Shared\Application\NotLoggedIn;
use App\Shared\Domain\UserId;

/** Whose library a request or a library read works on (ActingCurrentUser). */
interface CurrentUser
{
    /** @throws NotLoggedIn */
    public function id(): UserId;
}
