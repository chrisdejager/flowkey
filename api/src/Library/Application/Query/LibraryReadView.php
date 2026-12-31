<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/**
 * Where the DJ's latest library read is (GET /api/sync); the sidebar follows it (their first read and "Refresh"). A
 * read that has stalled shows as failed with error stalled, though its row still says queued, running or waiting: the
 * sidebar then offers "Try again", and that request takes it over (QueueLibraryRead). A waiting read says when it goes
 * on; a read that still lists the DJ's playlists says how many it has listed, and why it waits (the source, or the
 * reads' daily budget).
 */
final readonly class LibraryReadView
{
    /**
     * @param 'queued'|'running'|'waiting'|'done'|'failed' $state
     * @param int|null                           $playlistsTotal null until the listing of the DJ's playlists is whole
     * @param int                                $playlistsListed how many playlists the listing holds so far (while it lists)
     * @param bool                               $likedSongs     whether the DJ's Liked songs are read
     * @param string|null                        $finishedAt     ISO 8601, once done or failed
     * @param string|null                        $error          a code once failed: source_error, source_busy, stalled
     * @param string|null                        $resumesAt      ISO 8601 in UTC: when a waiting read goes on (Spotify's
     *                                                           Retry-After, or room in the reads' budget); null in every
     *                                                           other state
     * @param 'source_busy'|'budget'|null $waitReason         why a waiting read waits; null in every other state
     */
    public function __construct(
        public string $state,
        public int $playlistsDone,
        public ?int $playlistsTotal,
        public int $playlistsListed,
        public bool $likedSongs,
        public ?string $finishedAt,
        public ?string $error,
        public ?string $resumesAt,
        public ?string $waitReason,
    ) {
    }
}
