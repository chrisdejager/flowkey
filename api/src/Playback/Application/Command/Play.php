<?php

declare(strict_types=1);

namespace App\Playback\Application\Command;

/** Play a track from a position (POST /api/commands/play). */
final readonly class Play
{
    public function __construct(public string $source, public string $reference, public int $positionMs)
    {
    }
}
