<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\PlaylistId;

/**
 * The playlist holds an entry that is no track of its source (a local file, an episode, a track Spotify removed), so
 * the index's positions are not the source's and Flowkey does not change it (409 playlist_holds_other_entries;
 * Playlist::holdsOtherEntries).
 */
final class PlaylistHoldsOtherEntries extends \DomainException
{
    public function __construct(PlaylistId $playlist)
    {
        parent::__construct(\sprintf('Playlist %s holds an entry that is no track of its source; Flowkey does not change it.', $playlist->toString()));
    }
}
