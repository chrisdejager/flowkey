<?php

declare(strict_types=1);

namespace App\Library\Application\Command;

/** Adds one track to the DJ's Liked songs in its source, so it is in their library from then on. */
final readonly class LikeTrack
{
    public function __construct(public string $source, public string $reference)
    {
    }
}
