<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\PlaylistId;

/** The DJ neither owns the playlist nor collaborates on it, or the source does not hand out its items (409 playlist_not_editable). */
final class PlaylistNotEditable extends \DomainException
{
    public function __construct(PlaylistId $playlist)
    {
        parent::__construct(\sprintf('Playlist %s cannot be changed from Flowkey.', $playlist->toString()));
    }
}
