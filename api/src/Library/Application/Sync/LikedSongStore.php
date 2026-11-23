<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

use App\Library\Application\Port\SourceTrack;
use App\Library\Domain\UserId;

interface LikedSongStore
{
    /**
     * Her Liked songs become exactly these; their references must be known already. v1 has one music source, so these
     * are all of them.
     *
     * @param list<SourceTrack> $likedSongs
     */
    public function replace(UserId $user, array $likedSongs): void;
}
