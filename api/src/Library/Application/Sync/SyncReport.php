<?php

declare(strict_types=1);

namespace App\Library\Application\Sync;

/** What one sync did: with the source's playlists, and how many Liked songs the DJ has. */
final readonly class SyncReport
{
    public function __construct(public int $added, public int $changed, public int $unchanged, public int $likedSongs)
    {
    }
}
