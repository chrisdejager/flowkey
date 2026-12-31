<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/**
 * Move the one item at a position of one of the DJ's playlists so that it ends at another (POST
 * /api/commands/move-track). The snapshot is the one the client showed; the track is the one it showed at $from, so a
 * shifted playlist moves nothing.
 */
final readonly class MoveTrack
{
    public function __construct(
        public string $playlistId,
        public string $snapshotId,
        public int $from,
        public int $to,
        public string $source,
        public string $reference,
    ) {
    }
}
