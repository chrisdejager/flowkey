<?php

declare(strict_types=1);

namespace App\Playback\Application\Command;

/** Set the volume of the device it plays on, 0 to 100 (POST /api/commands/set-volume); the bar's slider, on release. */
final readonly class SetVolume
{
    public function __construct(public int $percent)
    {
    }
}
