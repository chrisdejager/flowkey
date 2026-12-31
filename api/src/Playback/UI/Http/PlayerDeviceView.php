<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Playback\Domain\Device;

/**
 * The device the DJ's player plays on, as the player bar shows it: its kind and name, and its volume (`volumePercent`
 * null and `takesVolume` false when the device sets its own volume).
 */
final readonly class PlayerDeviceView
{
    private function __construct(
        public string $id,
        public string $name,
        public string $kind,
        public bool $takesVolume,
        public ?int $volumePercent,
    ) {
    }

    public static function of(Device $device): self
    {
        return new self($device->id, $device->name, $device->kind->value, null !== $device->volume, $device->volume?->value);
    }
}
