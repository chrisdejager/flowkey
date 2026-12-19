<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Shared\Domain\UserId;

interface LibraryReadQuery
{
    /** Her latest library read, or null before the first. */
    public function latest(UserId $user): ?LibraryReadView;

    /** Whether her library has been read once: before that she waits on the reading screen. */
    public function hasFinishedOnce(UserId $user): bool;
}
