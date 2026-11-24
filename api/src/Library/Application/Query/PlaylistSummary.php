<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** One line of the playlist picker (GET /api/playlists). */
final readonly class PlaylistSummary
{
    public function __construct(public string $id, public string $name, public int $trackCount, public bool $editable)
    {
    }
}
