<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** One line of mode Playlists: another playlist that holds the selected track, where it first is and how long the playlist is. */
final readonly class PlaylistOfTrackView
{
    /**
     * @param int $position       where the track first is, as an index position (PlaylistItemView::$position): to find it in the playlist
     * @param int $sourcePosition the same place in the source, other entries counted: the "#n" the DJ sees, minus one
     * @param int $trackCount     every entry in the source, other entries too
     */
    public function __construct(public string $id, public string $name, public int $position, public int $sourcePosition, public int $trackCount)
    {
    }
}
