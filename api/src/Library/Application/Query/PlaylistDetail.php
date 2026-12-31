<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** GET /api/playlists/{id}: one playlist with every item, for the source playlist (and mode Playlists, slice 7). */
final readonly class PlaylistDetail
{
    /**
     * @param bool                 $editable          Flowkey may insert, remove and move its tracks (PlaylistSummary::$editable)
     * @param bool                 $holdsOtherEntries the DJ could change it, but it holds an entry that is no track of
     * its
     *                                                source (a local file, an episode, a track Spotify removed): why
     *                                                it is not editable; false for a followed playlist, read-only anyway
     * @param bool                 $itemsKnown        false when the source keeps the tracks of a playlist the DJ
     * follows
     *                                                closed: no items then, which does not mean that it is empty
     * @param list<PlaylistItemView> $items           in position order
     * @param list<OtherEntryView>   $otherEntries    in position order, shown between the items at their positions in the
     *                                                source; none while it holds only tracks
     */
    public function __construct(public string $id, public string $name, public string $snapshotId, public bool $editable,
        public bool $holdsOtherEntries, public bool $itemsKnown, public array $items, public array $otherEntries)
    {
    }
}
