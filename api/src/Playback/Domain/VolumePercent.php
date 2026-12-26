<?php

declare(strict_types=1);

namespace App\Playback\Domain;

/** A device's volume, from 0 (silent) to 100. */
final readonly class VolumePercent
{
    public function __construct(public int $value)
    {
        if ($value < 0 || $value > 100) {
            throw new InvalidValue(\sprintf('A volume is 0 to 100, got %d.', $value));
        }
    }
}
