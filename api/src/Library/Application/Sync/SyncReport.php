<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

/** What one sync did: with the source's playlists, how many Liked songs she has, and how many key/BPM lookups it made. */
final readonly class SyncReport
{
    public function __construct(public int $added, public int $changed, public int $unchanged, public int $likedSongs, public int $lookedUp)
    {
    }
}
