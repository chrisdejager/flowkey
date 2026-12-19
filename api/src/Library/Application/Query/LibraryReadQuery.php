<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Shared\Domain\UserId;

interface LibraryReadQuery
{
    /** Her latest library read, or null before the first. */
    public function latest(UserId $user): ?LibraryReadView;
}
