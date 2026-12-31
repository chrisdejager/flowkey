<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/**
 * Insert one track into one of the DJ's playlists (POST /api/commands/insert-track). The snapshot is the one the client
 * showed: when the index holds another, the playlist changed or the click came twice, and nothing is inserted.
 * The track comes as its source reference, the exact one the UI shows (program design, least confident decision 2).
 */
final readonly class InsertTrack
{
    /** @param int $position 0-based; above the item at p is p, below it p + 1 */
    public function __construct(
        public string $playlistId,
        public string $snapshotId,
        public int $position,
        public string $source,
        public string $reference,
    ) {
    }
}
