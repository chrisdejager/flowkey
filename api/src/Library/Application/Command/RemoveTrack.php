<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/**
 * Remove the one item at a position of one of the DJ's playlists (POST /api/commands/remove-track). The snapshot is the
 * one the client showed; the track is the one it showed at that position, so a shifted playlist removes nothing.
 */
final readonly class RemoveTrack
{
    public function __construct(
        public string $playlistId,
        public string $snapshotId,
        public int $position,
        public string $source,
        public string $reference,
    ) {
    }
}
