<?php

declare(strict_types=1);

namespace App\Library\Domain\Playlist;

use App\Library\Domain\PlaylistId;

/** No playlist with this id in the DJ's index (404 unknown_playlist). */
final class UnknownPlaylist extends \DomainException
{
    public function __construct(PlaylistId $id)
    {
        parent::__construct(\sprintf('No playlist %s in the index.', $id->toString()));
    }
}
