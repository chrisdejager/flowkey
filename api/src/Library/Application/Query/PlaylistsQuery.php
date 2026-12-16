<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\PlaylistReference;
use App\Shared\Domain\UserId;

interface PlaylistsQuery
{
    /** @return list<PlaylistSummary> the user's indexed playlists, by name (case-insensitive) */
    public function forUser(UserId $user): array;

    /**
     * How the source knows one of her playlists: what playing in that playlist needs (PlayController).
     *
     * @throws UnknownPlaylist when it is not hers
     */
    public function reference(UserId $user, PlaylistId $id): PlaylistReference;
}
