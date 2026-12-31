<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** One playlist of the sidebar and of a label's link choice (GET /api/playlists). */
final readonly class PlaylistSummary
{
    /** @param bool $editable Flowkey may insert, remove and move its tracks: the DJ owns it or collaborates on it, and it holds only tracks */
    public function __construct(public string $id, public string $name, public int $trackCount, public bool $editable)
    {
    }
}
