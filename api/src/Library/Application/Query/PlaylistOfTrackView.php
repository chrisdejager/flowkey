<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** One line of mode Playlists: another playlist that holds the selected track, where it first is (0-based) and how long the playlist is. */
final readonly class PlaylistOfTrackView
{
    public function __construct(public string $id, public string $name, public int $position, public int $trackCount)
    {
    }
}
