<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** GET /api/playlists/{id}/library-tracks. */
final readonly class FoundTracksView
{
    /**
     * @param list<FoundTrackView> $tracks the first LibrarySearchQuery::LIMIT, newest found first
     * @param int                  $total  how many the search finds in all
     */
    public function __construct(public array $tracks, public int $total)
    {
    }
}
