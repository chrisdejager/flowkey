<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Library\Application\Query\PlaylistSummary;

/** The playlist of the DJ's that their player plays from: what the player bar's "from <playlist>" link shows and opens. */
final readonly class PlayerPlaylistView
{
    private function __construct(public string $id, public string $name)
    {
    }

    public static function of(PlaylistSummary $playlist): self
    {
        return new self($playlist->id, $playlist->name);
    }
}
