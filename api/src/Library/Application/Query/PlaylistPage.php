<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** One page of her playlists in the sidebar (GET /api/playlists): the playlists from an offset on, and how many there are in all. */
final readonly class PlaylistPage
{
    /**
     * @param list<PlaylistSummary> $items
     * @param int                   $total all her playlists that match, not only this page's
     */
    public function __construct(public array $items, public int $total)
    {
    }
}
