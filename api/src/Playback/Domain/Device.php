<?php

declare(strict_types=1);

namespace App\Playback\Domain;

/**
 * One of the DJ's devices their player can play on, as the source lists it. The id is the source's opaque handle,
 * passed back unchanged to play on it and never stored. A device that takes no commands (some TVs and speakers) cannot
 * be chosen.
 */
final readonly class Device
{
    /**
     * @param bool               $active whether the DJ's player plays on it (or played last)
     * @param VolumePercent|null $volume null: the device sets its own volume (many phones)
     */
    public function __construct(
        public string $id,
        public string $name,
        public DeviceKind $kind,
        public bool $active,
        public bool $takesCommands,
        public ?VolumePercent $volume,
    ) {
    }
}
