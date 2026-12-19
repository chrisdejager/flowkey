<?php

declare(strict_types=1);

namespace App\Playback\Application\Command;

/**
 * Play a track from a position (POST /api/commands/play); with a context (source and id of a playlist that holds the
 * track) it plays in that playlist.
 */
final readonly class Play
{
    public function __construct(public string $source, public string $reference, public int $positionMs,
        public ?string $contextSource = null, public ?string $contextReference = null)
    {
    }
}
