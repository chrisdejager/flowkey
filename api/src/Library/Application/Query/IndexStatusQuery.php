<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\UserId;

interface IndexStatusQuery
{
    /** The recordings in the user's playlists and Liked songs, each counted once. */
    public function forUser(UserId $user): IndexStatusView;
}
