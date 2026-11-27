<?php

declare(strict_types=1);

namespace App\Playback\Application\Command;

/** Continue the current track from a position (POST /api/commands/seek); the player bar's click, drag and ±10 s. */
final readonly class Seek
{
    public function __construct(public int $positionMs)
    {
    }
}
