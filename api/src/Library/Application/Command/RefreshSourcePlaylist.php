<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/** Sync 2 for one playlist: the source playlist is reloaded from the source only when its snapshot id changed. */
final readonly class RefreshSourcePlaylist
{
    public function __construct(public string $playlistId)
    {
    }
}
