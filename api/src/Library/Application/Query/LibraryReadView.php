<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/**
 * Where her latest library read is (GET /api/sync); the reading screen and "Refresh" follow it. A read that has
 * stalled shows as failed with error stalled, though its row still says queued or running: the screens then offer
 * "Try again", and that request takes it over (QueueLibraryRead).
 */
final readonly class LibraryReadView
{
    /**
     * @param 'queued'|'running'|'done'|'failed' $state
     * @param int|null                           $playlistsTotal null until the first step listed her playlists
     * @param bool                               $likedSongs     whether her Liked songs are read
     * @param string|null                        $finishedAt     ISO 8601, once done or failed
     * @param string|null                        $error          a code once failed: source_error, source_busy, stalled
     */
    public function __construct(
        public string $state,
        public int $playlistsDone,
        public ?int $playlistsTotal,
        public bool $likedSongs,
        public ?string $finishedAt,
        public ?string $error,
    ) {
    }
}
