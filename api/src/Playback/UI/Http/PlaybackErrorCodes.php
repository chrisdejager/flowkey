<?php

declare(strict_types=1);

namespace App\Playback\UI\Http;

use App\Playback\Application\Port\NoActiveDevice;
use App\Playback\Application\Port\UnknownDevice;
use App\Playback\Application\Port\VolumeNotAllowed;
use App\Shared\UI\ErrorCodeMap;

/** Playback's refusals as the API answers them. */
final class PlaybackErrorCodes implements ErrorCodeMap
{
    public function map(): array
    {
        return [
            NoActiveDevice::class => [409, 'no_active_device'],
            UnknownDevice::class => [404, 'unknown_device'],
            VolumeNotAllowed::class => [409, 'volume_not_allowed'],
        ];
    }
}
