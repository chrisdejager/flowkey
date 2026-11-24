<?php

declare(strict_types=1);

namespace App\Library\Application\Query;

/** One label of GET /api/labels, with the playlists that feed it. */
final readonly class LabelView
{
    /** @param list<LabelPlaylistView> $playlists by name */
    public function __construct(public string $id, public string $name, public array $playlists)
    {
    }
}
