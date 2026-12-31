<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Playback\Domain\Device;

/**
 * One row of the device menu (GET /api/player/devices): as the bar shows a device, plus whether the DJ's player plays
 * on it (`active`, checked) and whether it takes commands (greyed when not).
 */
final readonly class DeviceView
{
    private function __construct(
        public string $id,
        public string $name,
        public string $kind,
        public bool $active,
        public bool $takesCommands,
        public bool $takesVolume,
        public ?int $volumePercent,
    ) {
    }

    public static function of(Device $device): self
    {
        return new self($device->id, $device->name, $device->kind->value, $device->active, $device->takesCommands, null !== $device->volume,
            $device->volume?->value);
    }
}
