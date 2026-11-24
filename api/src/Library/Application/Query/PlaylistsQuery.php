<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\UserId;

interface PlaylistsQuery
{
    /** @return list<PlaylistSummary> the user's indexed playlists, by name (case-insensitive) */
    public function forUser(UserId $user): array;
}
