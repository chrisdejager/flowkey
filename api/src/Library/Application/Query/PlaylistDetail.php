<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** GET /api/playlists/{id}: one playlist with every item, for the source playlist (and mode Playlists, slice 7). */
final readonly class PlaylistDetail
{
    /**
     * @param bool                 $editable          Flowkey may insert and remove (PlaylistSummary::$editable)
     * @param bool                 $holdsOtherEntries it holds a local file or an episode, why it is not editable
     * @param list<PlaylistItemView> $items           in position order
     */
    public function __construct(public string $id, public string $name, public string $snapshotId, public bool $editable,
        public bool $holdsOtherEntries, public array $items)
    {
    }
}
