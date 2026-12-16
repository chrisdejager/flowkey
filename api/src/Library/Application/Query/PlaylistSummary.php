<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** One line of the playlist picker (GET /api/playlists). */
final readonly class PlaylistSummary
{
    /** @param bool $editable Flowkey may insert and remove: she owns it or collaborates on it, and it holds only tracks */
    public function __construct(public string $id, public string $name, public int $trackCount, public bool $editable)
    {
    }
}
