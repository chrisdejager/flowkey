<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/** Stop feeding one of the DJ's labels with a playlist (POST /api/commands/unlink-label-playlist); a playlist not linked is a no-op. */
final readonly class UnlinkLabelPlaylist
{
    public function __construct(public string $labelId, public string $playlistId)
    {
    }
}
