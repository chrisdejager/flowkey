<?php

declare(strict_types=1);

namespace App\Playback\Domain;

/** A place in a track, in milliseconds from its start. */
final readonly class PositionMs
{
    public function __construct(public int $value)
    {
        if ($value < 0) {
            throw new InvalidValue(\sprintf('A position is 0 or more, got %d.', $value));
        }
    }
}
