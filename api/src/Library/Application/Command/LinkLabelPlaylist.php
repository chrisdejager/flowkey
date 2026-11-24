<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/** Feed one of her labels with one of her playlists (POST /api/commands/link-label-playlist); linking twice is a no-op. */
final readonly class LinkLabelPlaylist
{
    public function __construct(public string $labelId, public string $playlistId)
    {
    }
}
