<?php

declare(strict_types=1);

namespace App\Playback\Application\Command;

/** Move what plays to one of the DJ's devices, by the source's id of it (POST /api/commands/play-on). */
final readonly class PlayOn
{
    public function __construct(public string $deviceId)
    {
    }
}
