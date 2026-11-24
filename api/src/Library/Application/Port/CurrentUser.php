<?php

declare(strict_types=1);

namespace App\Library\Application\Port;

use App\Library\Domain\UserId;

/** Who is using Flowkey. Phase 1: the one seeded user; phase 2: the Spotify login. */
interface CurrentUser
{
    public function id(): UserId;
}
