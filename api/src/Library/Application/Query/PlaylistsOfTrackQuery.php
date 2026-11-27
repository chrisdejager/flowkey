<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\Playlist\NoItemAtPosition;
use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Library\Domain\Position;
use App\Library\Domain\UserId;

interface PlaylistsOfTrackQuery
{
    /**
     * The other playlists of the user that hold the recording of the item at a position of a playlist, by name
     * (case-insensitive). The playlist itself is left out; a playlist that holds the track twice shows its first position.
     *
     * @return list<PlaylistOfTrackView>
     *
     * @throws UnknownPlaylist|NoItemAtPosition
     */
    public function at(UserId $user, PlaylistId $playlist, Position $position): array;
}
