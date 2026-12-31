<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

use App\Library\Domain\Playlist\UnknownPlaylist;
use App\Library\Domain\PlaylistId;
use App\Shared\Domain\UserId;

interface LibrarySearchQuery
{
    /** How many tracks an answer holds at most. */
    public const int LIMIT = 50;

    /**
     * The tracks of the DJ's library (the pool of the suggestions, whatever the key and BPM) that $for can hold and
     * whose title and artists hold every word of $search (SearchWords), whatever the case and accents; '' finds them
     * all. Newest found first.
     *
     * @throws UnknownPlaylist when $for is not the DJ's
     */
    public function find(UserId $user, PlaylistId $for, string $search): FoundTracksView;
}
